<?php

namespace HenXSocial\Services;

use MediaWiki\Config\Config;
use MediaWiki\MediaWikiServices;
use MediaWiki\Status\Status;
use MediaWiki\WikiMap\WikiMap;
use Wikimedia\FileBackend\FileBackend;
use Wikimedia\FileBackend\FSFileBackend;
use Wikimedia\LockManager\NullLockManager;

/**
 * MediaWiki FileBackend storage wrapper for HenXSocial media assets
 * (avatars & custom profile cover banners).
 *
 * Out of the box (when $wgHenXSocialFileBackend is empty), delegates directly to
 * MediaWiki's LocalRepo 'public' zone ($localRepo->getBackend() + getZonePath('public')
 * + getZoneUrl('public')), so single-server FS wikis, private img_auth.php wikis, and
 * multi-tenant Swift/S3 wiki farms (such as Miraheze) work with zero extra container ACL setup.
 * Also supports an explicit $wgHenXSocialFileBackend or custom $wgHenXSocialAvatarDir override.
 */
class SocialFileBackend {

	private string $container;
	private Config $config;
	private ?FileBackend $backend = null;
	private string $baseStorageDir = '';
	private string $basePublicUrl = '';

	/**
	 * @param string $container Logical sub-folder/container ('avatars' or 'covers')
	 * @param Config|null $config
	 */
	public function __construct( string $container, ?Config $config = null ) {
		$this->container = preg_replace( '/[^a-z0-9\-_]/', '', strtolower( $container ) ) ?: 'avatars';
		$this->config = $config ?? MediaWikiServices::getInstance()->getMainConfig();
	}

	/**
	 * Full standalone container name when using an explicit named FileBackend.
	 */
	public function getContainerName(): string {
		return 'henxsocial-' . $this->container;
	}

	/**
	 * Return the active MediaWiki FileBackend instance and ensure the storage directory is prepared.
	 */
	public function getFileBackend(): FileBackend {
		if ( $this->backend !== null ) {
			return $this->backend;
		}

		$services = MediaWikiServices::getInstance();
		$backendName = trim( (string)$this->config->get( 'HenXSocialFileBackend' ) );
		$customAvatarDir = $this->container === 'avatars'
			? trim( (string)$this->config->get( 'HenXSocialAvatarDir' ) )
			: '';

		if ( $backendName !== '' ) {
			$backend = $services->getFileBackendGroup()->get( $backendName );
			$this->baseStorageDir = $backend->getContainerStoragePath( $this->getContainerName() );

			$uploadBase = rtrim( (string)$this->config->get( 'UploadBaseUrl' ), '/' );
			$uploadPath = rtrim( (string)$this->config->get( 'UploadPath' ), '/' );
			$prefix = $uploadBase !== '' ? $uploadBase . $uploadPath : $uploadPath;
			$this->basePublicUrl = $prefix . '/' . $this->getContainerName();
		} elseif ( $customAvatarDir !== '' ) {
			$localDir = rtrim( $customAvatarDir, '/\\' );
			$backend = new FSFileBackend( [
				'name' => $this->getContainerName() . '-custom',
				'wikiId' => WikiMap::getCurrentWikiId(),
				'lockManager' => new NullLockManager( [] ),
				'containerPaths' => [
					$this->getContainerName() => $localDir,
				],
				'fileMode' => 0664,
				'directoryMode' => 0775,
				'obResetFunc' => 'wfResetOutputBuffers',
				'streamMimeFunc' => [ \StreamFile::class, 'contentTypeFromPath' ],
				'statusWrapper' => [ Status::class, 'wrap' ],
			] );
			$this->baseStorageDir = $backend->getContainerStoragePath( $this->getContainerName() );

			$uploadBase = rtrim( (string)$this->config->get( 'UploadBaseUrl' ), '/' );
			$uploadPath = rtrim( (string)$this->config->get( 'UploadPath' ), '/' );
			$prefix = $uploadBase !== '' ? $uploadBase . $uploadPath : $uploadPath;
			$this->basePublicUrl = $prefix . '/henxsocial/' . $this->container;
		} else {
			$localRepo = $services->getRepoGroup()->getLocalRepo();
			$zonePath = (string)$localRepo->getZonePath( 'public' );
			$zoneUrl = (string)$localRepo->getZoneUrl( 'public' );

			if ( $zonePath !== '' && $zoneUrl !== '' ) {
				$backend = $localRepo->getBackend();
				$this->baseStorageDir = rtrim( $zonePath, '/' ) . '/henxsocial/' . $this->container;
				$this->basePublicUrl = rtrim( $zoneUrl, '/' ) . '/henxsocial/' . $this->container;
			} else {
				$uploadDir = rtrim( (string)$this->config->get( 'UploadDirectory' ), '/\\' );
				$backend = new FSFileBackend( [
					'name' => $this->getContainerName() . '-local',
					'wikiId' => WikiMap::getCurrentWikiId(),
					'lockManager' => new NullLockManager( [] ),
					'containerPaths' => [
						$this->getContainerName() => $uploadDir . '/henxsocial/' . $this->container,
					],
					'fileMode' => 0664,
					'directoryMode' => 0775,
					'obResetFunc' => 'wfResetOutputBuffers',
					'streamMimeFunc' => [ \StreamFile::class, 'contentTypeFromPath' ],
					'statusWrapper' => [ Status::class, 'wrap' ],
				] );
				$this->baseStorageDir = $backend->getContainerStoragePath( $this->getContainerName() );
				$uploadBase = rtrim( (string)$this->config->get( 'UploadBaseUrl' ), '/' );
				$uploadPath = rtrim( (string)$this->config->get( 'UploadPath' ), '/' );
				$prefix = $uploadBase !== '' ? $uploadBase . $uploadPath : $uploadPath;
				$this->basePublicUrl = $prefix . '/henxsocial/' . $this->container;
			}
		}

		if ( !$backend->directoryExists( [ 'dir' => $this->baseStorageDir ] ) ) {
			$backend->prepare( [ 'dir' => $this->baseStorageDir ] );
		}

		$this->backend = $backend;
		return $backend;
	}

	/**
	 * Normalized storage path for a single-segment filename in this container.
	 */
	public function getStoragePath( string $filename ): string {
		$safe = basename( $filename );
		$this->getFileBackend();
		return $this->baseStorageDir . '/' . $safe;
	}

	/**
	 * Check whether a file exists in this backend container.
	 */
	public function fileExists( string $filename ): bool {
		$backend = $this->getFileBackend();
		return (bool)$backend->fileExists( [ 'src' => $this->getStoragePath( $filename ) ] );
	}

	/**
	 * Store a local temp file into the backend container.
	 */
	public function storeTempFile( string $tempSrcPath, string $destFilename ): Status {
		$backend = $this->getFileBackend();
		$status = $backend->quickStore( [
			'src' => $tempSrcPath,
			'dst' => $this->getStoragePath( $destFilename ),
		] );
		return Status::wrap( $status );
	}

	/**
	 * Store raw string contents directly into the backend container.
	 */
	public function storeContent( string $content, string $destFilename ): Status {
		$backend = $this->getFileBackend();
		$status = $backend->quickCreate( [
			'content' => $content,
			'dst' => $this->getStoragePath( $destFilename ),
			'overwriteSame' => true,
		] );
		return Status::wrap( $status );
	}

	/**
	 * Delete a file from the backend container if it exists.
	 */
	public function deleteIfExists( string $filename ): void {
		$backend = $this->getFileBackend();
		$path = $this->getStoragePath( $filename );
		if ( $backend->fileExists( [ 'src' => $path ] ) ) {
			$backend->quickDelete( [ 'src' => $path ] );
		}
	}

	/**
	 * Delete all files in this container matching a regex pattern (e.g. /^c12_\d+\./).
	 */
	public function deleteMatching( string $pattern ): void {
		$backend = $this->getFileBackend();
		$dir = $this->baseStorageDir;
		$iter = $backend->getFileList( [ 'dir' => $dir ] );
		if ( !$iter ) {
			return;
		}
		foreach ( $iter as $relFile ) {
			$name = basename( (string)$relFile );
			if ( preg_match( $pattern, $name ) ) {
				$backend->quickDelete( [ 'src' => $dir . '/' . $name ] );
			}
		}
	}

	/**
	 * Resolve public HTTP URL for a stored file in this container.
	 */
	public function getPublicUrl( string $filename ): string {
		$safe = rawurlencode( basename( $filename ) );

		if ( $this->container === 'avatars' ) {
			$customUrl = trim( (string)$this->config->get( 'HenXSocialAvatarUrlPath' ) );
			if ( $customUrl !== '' ) {
				return rtrim( $customUrl, '/' ) . '/' . $safe;
			}
		}

		$this->getFileBackend();
		return $this->basePublicUrl . '/' . $safe;
	}
}
