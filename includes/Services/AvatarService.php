<?php

namespace HenXSocial\Services;

use MediaWiki\Config\Config;
use MediaWiki\MediaWikiServices;
use MediaWiki\Status\Status;
use MediaWiki\User\User;

/**
 * Manages HD square avatars & wide custom cover banners via MediaWiki's FileBackend.
 * Processes images using PHP GD in wfTempDir() before persisting via SocialFileBackend,
 * making it 100% compatible with both single-server and distributed wiki farms (e.g. Miraheze Swift).
 */
class AvatarService {

	private Config $config;
	private SocialFileBackend $avatarBackend;
	private SocialFileBackend $coverBackend;

	public function __construct( ?Config $config = null ) {
		$this->config = $config ?? MediaWikiServices::getInstance()->getMainConfig();
		$this->avatarBackend = new SocialFileBackend( 'avatars', $this->config );
		$this->coverBackend = new SocialFileBackend( 'covers', $this->config );
	}

	/**
	 * Get configured output avatar sizes map (l, m, s).
	 *
	 * @return array<string,int>
	 */
	public function getSizes(): array {
		$sizes = (array)$this->config->get( 'HenXSocialAvatarSizes' );
		return [
			'l' => max( 128, (int)( $sizes['l'] ?? 512 ) ),
			'm' => max( 64, (int)( $sizes['m'] ?? 256 ) ),
			's' => max( 32, (int)( $sizes['s'] ?? 128 ) ),
		];
	}

	/**
	 * Normalize size aliases (including legacy SocialProfile 'ml').
	 */
	public static function normalizeSize( string $size ): string {
		switch ( strtolower( $size ) ) {
			case 'l':
			case 'ml':
			case 'large':
				return 'l';
			case 's':
			case 'small':
				return 's';
			default:
				return 'm';
		}
	}

	/**
	 * Check whether a user currently has a custom uploaded avatar.
	 */
	public function hasCustomAvatar( int $userId ): bool {
		if ( $userId <= 0 ) {
			return false;
		}
		$profile = ( new ProfileService() )->getProfile( $userId );
		return $profile['avatar_file'] !== '';
	}

	/**
	 * Return public avatar URL (or deterministic SVG initials data URI if default).
	 */
	public function getAvatarUrl( int $userId, string $size = 'm', ?string $userName = null ): string {
		$sizeKey = self::normalizeSize( $size );
		if ( $userId > 0 ) {
			$profile = ( new ProfileService() )->getProfile( $userId );
			if ( $profile['avatar_file'] !== '' ) {
				$ext = pathinfo( $profile['avatar_file'], PATHINFO_EXTENSION ) ?: 'webp';
				$filename = "u{$userId}_{$sizeKey}.{$ext}";
				$ver = $profile['avatar_updated'] !== '' ? '?v=' . rawurlencode( $profile['avatar_updated'] ) : '';
				return $this->avatarBackend->getPublicUrl( $filename ) . $ver;
			}
		}

		if ( $userName === null && $userId > 0 ) {
			$u = MediaWikiServices::getInstance()->getUserFactory()->newFromId( $userId );
			$userName = $u->getName();
		}
		return $this->buildDefaultAvatarDataUri( $userId, (string)$userName );
	}

	/**
	 * Resolve public URL for a stored custom cover value ('custom:c1_xxx.webp').
	 */
	public function getCoverUrl( string $coverPreset ): string {
		if ( !str_starts_with( $coverPreset, 'custom:' ) ) {
			return '';
		}
		$file = basename( substr( $coverPreset, 7 ) );
		if ( $file === '' || !preg_match( '/^c\d+_\d+\.(webp|png|jpg|jpeg)$/i', $file ) ) {
			return '';
		}
		return $this->coverBackend->getPublicUrl( $file );
	}

	/**
	 * Save a new uploaded avatar from raw binary image data via FileBackend.
	 */
	public function saveAvatarFromBytes( User $targetUser, string $bytes ): Status {
		$userId = $targetUser->getId();
		if ( $userId <= 0 ) {
			return Status::newFatal( 'henxsocial-user-not-found' );
		}

		$maxBytes = (int)$this->config->get( 'HenXSocialAvatarMaxBytes' );
		if ( strlen( $bytes ) === 0 ) {
			return Status::newFatal( 'henxsocial-error-image-empty' );
		}
		if ( strlen( $bytes ) > $maxBytes ) {
			$mb = round( $maxBytes / 1048576, 1 );
			return Status::newFatal( 'henxsocial-error-image-too-large', $mb );
		}
		if ( !function_exists( 'imagecreatefromstring' ) ) {
			return Status::newFatal( 'henxsocial-error-gd-missing' );
		}

		$info = @getimagesizefromstring( $bytes );
		if ( !$info || empty( $info[0] ) || empty( $info[1] ) ) {
			return Status::newFatal( 'henxsocial-error-image-invalid' );
		}

		$origW = (int)$info[0];
		$origH = (int)$info[1];
		$allowedTypes = [ IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_GIF, IMAGETYPE_WEBP ];
		if ( !in_array( $info[2], $allowedTypes, true ) ) {
			return Status::newFatal( 'henxsocial-error-image-format' );
		}
		if ( $origW > 4096 || $origH > 4096 ) {
			return Status::newFatal( 'henxsocial-error-image-dimensions', 4096 );
		}

		$srcImg = @imagecreatefromstring( $bytes );
		if ( !$srcImg ) {
			return Status::newFatal( 'henxsocial-error-image-decode' );
		}

		$this->unlinkUserAvatarFiles( $userId );

		$useWebp = $this->supportsWebp();
		$ext = $useWebp ? 'webp' : 'png';
		$sizes = $this->getSizes();

		$side = min( $origW, $origH );
		$srcX = (int)floor( ( $origW - $side ) / 2 );
		$srcY = (int)floor( ( $origH - $side ) / 2 );

		$tmpFiles = [];
		try {
			$encoded = [];
			foreach ( $sizes as $key => $targetPx ) {
				$dstPx = min( $targetPx, max( $side, 128 ) );
				$dstImg = imagecreatetruecolor( $dstPx, $dstPx );
				imagealphablending( $dstImg, false );
				imagesavealpha( $dstImg, true );
				$transparent = imagecolorallocatealpha( $dstImg, 0, 0, 0, 127 );
				imagefilledrectangle( $dstImg, 0, 0, $dstPx, $dstPx, $transparent );
				imagecopyresampled( $dstImg, $srcImg, 0, 0, $srcX, $srcY, $dstPx, $dstPx, $side, $side );

				$tmpPath = $this->makeTempPath( "hxs_av_{$userId}_{$key}", $ext );
				$tmpFiles[] = $tmpPath;
				$ok = $useWebp ? @imagewebp( $dstImg, $tmpPath, 92 ) : @imagepng( $dstImg, $tmpPath, 6 );

				if ( !$ok && $useWebp ) {
					$useWebp = false;
					$ext = 'png';
					$tmpPath = $this->makeTempPath( "hxs_av_{$userId}_{$key}", 'png' );
					$tmpFiles[] = $tmpPath;
					$ok = @imagepng( $dstImg, $tmpPath, 6 );
				}
				if ( !$ok ) {
					return Status::newFatal( 'henxsocial-error-storage-write' );
				}
				$encoded[$key] = $tmpPath;
			}

			// Re-encode any earlier webp temp files to png if fallback occurred mid-loop
			foreach ( $encoded as $key => $tmpPath ) {
				$destName = "u{$userId}_{$key}.{$ext}";
				if ( !str_ends_with( $tmpPath, '.' . $ext ) ) {
					$reImg = @imagecreatefromstring( (string)file_get_contents( $tmpPath ) );
					if ( $reImg ) {
						$pngTmp = $this->makeTempPath( "hxs_av_{$userId}_{$key}_re", 'png' );
						$tmpFiles[] = $pngTmp;
						@imagepng( $reImg, $pngTmp, 6 );
						$tmpPath = $pngTmp;
					}
				}
				$storeStatus = $this->avatarBackend->storeTempFile( $tmpPath, $destName );
				if ( !$storeStatus->isOK() ) {
					return $storeStatus;
				}
			}
		} finally {
			foreach ( $tmpFiles as $tf ) {
				if ( is_file( $tf ) ) {
					@unlink( $tf );
				}
			}
		}

		$ts = wfTimestampNow();
		( new ProfileService() )->updateAvatarMeta( $userId, "u{$userId}_l.{$ext}", $ts );
		( new AchievementService() )->evaluateForUser( $targetUser );

		return Status::newGood( [
			'url_l' => $this->getAvatarUrl( $userId, 'l', $targetUser->getName() ),
			'url_m' => $this->getAvatarUrl( $userId, 'm', $targetUser->getName() ),
			'url_s' => $this->getAvatarUrl( $userId, 's', $targetUser->getName() ),
			'updated' => $ts,
		] );
	}

	/**
	 * Import avatar directly from an existing filesystem path (used by CLI migration script).
	 */
	public function importFromFile( User $targetUser, string $filePath ): Status {
		if ( !is_file( $filePath ) || !is_readable( $filePath ) ) {
			return Status::newFatal( 'henxsocial-error-image-invalid' );
		}
		$bytes = @file_get_contents( $filePath );
		if ( $bytes === false ) {
			return Status::newFatal( 'henxsocial-error-image-invalid' );
		}
		return $this->saveAvatarFromBytes( $targetUser, $bytes );
	}

	/**
	 * Remove custom avatar and revert user back to default SVG initials.
	 */
	public function removeAvatar( User $targetUser ): Status {
		$userId = $targetUser->getId();
		if ( $userId <= 0 ) {
			return Status::newFatal( 'henxsocial-user-not-found' );
		}
		$this->unlinkUserAvatarFiles( $userId );
		( new ProfileService() )->updateAvatarMeta( $userId, '', '' );

		return Status::newGood( [
			'url_l' => $this->getAvatarUrl( $userId, 'l', $targetUser->getName() ),
			'url_m' => $this->getAvatarUrl( $userId, 'm', $targetUser->getName() ),
			'url_s' => $this->getAvatarUrl( $userId, 's', $targetUser->getName() ),
		] );
	}

	/**
	 * Save a custom wide cover banner (up to 2400x600 2K Retina) via FileBackend.
	 */
	public function saveCoverFromBytes( User $targetUser, string $bytes ): Status {
		$userId = $targetUser->getId();
		if ( $userId <= 0 ) {
			return Status::newFatal( 'henxsocial-user-not-found' );
		}

		$maxBytes = max( 12582912, (int)$this->config->get( 'HenXSocialAvatarMaxBytes' ) );
		if ( strlen( $bytes ) === 0 ) {
			return Status::newFatal( 'henxsocial-error-image-empty' );
		}
		if ( strlen( $bytes ) > $maxBytes ) {
			$mb = round( $maxBytes / 1048576, 1 );
			return Status::newFatal( 'henxsocial-error-image-too-large', $mb );
		}
		if ( !function_exists( 'imagecreatefromstring' ) ) {
			return Status::newFatal( 'henxsocial-error-gd-missing' );
		}

		$info = @getimagesizefromstring( $bytes );
		if ( !$info || empty( $info[0] ) || empty( $info[1] ) ) {
			return Status::newFatal( 'henxsocial-error-image-invalid' );
		}
		$origW = (int)$info[0];
		$origH = (int)$info[1];
		$allowedTypes = [ IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_GIF, IMAGETYPE_WEBP ];
		if ( !in_array( $info[2], $allowedTypes, true ) ) {
			return Status::newFatal( 'henxsocial-error-image-format' );
		}
		if ( $origW > 8000 || $origH > 8000 ) {
			return Status::newFatal( 'henxsocial-error-image-dimensions', 8000 );
		}

		$srcImg = @imagecreatefromstring( $bytes );
		if ( !$srcImg ) {
			return Status::newFatal( 'henxsocial-error-image-decode' );
		}

		$this->coverBackend->deleteMatching( '/^c' . $userId . '_\d+\.(webp|png|jpg|jpeg)$/i' );

		$targetW = 2400;
		$targetH = 600;
		$targetRatio = $targetW / $targetH;
		$origRatio = $origW / $origH;

		if ( $origRatio > $targetRatio ) {
			$cropH = $origH;
			$cropW = (int)round( $origH * $targetRatio );
			$srcX = (int)floor( ( $origW - $cropW ) / 2 );
			$srcY = 0;
		} else {
			$cropW = $origW;
			$cropH = (int)round( $origW / $targetRatio );
			$srcX = 0;
			$srcY = (int)floor( ( $origH - $cropH ) / 2 );
		}

		$dstW = min( $targetW, max( 600, $cropW ) );
		$dstH = (int)round( $dstW / $targetRatio );
		$dstImg = imagecreatetruecolor( $dstW, $dstH );
		imagealphablending( $dstImg, false );
		imagesavealpha( $dstImg, true );
		if ( $srcX === 0 && $srcY === 0 && $cropW === $dstW && $cropH === $dstH ) {
			imagecopy( $dstImg, $srcImg, 0, 0, 0, 0, $dstW, $dstH );
		} else {
			imagecopyresampled( $dstImg, $srcImg, 0, 0, $srcX, $srcY, $dstW, $dstH, $cropW, $cropH );
		}

		$useWebp = $this->supportsWebp();
		$ext = $useWebp ? 'webp' : 'png';
		$ts = wfTimestampNow();
		$tmpFiles = [];

		try {
			$tmpPath = $this->makeTempPath( "hxs_cv_{$userId}", $ext );
			$tmpFiles[] = $tmpPath;
			$ok = $useWebp ? @imagewebp( $dstImg, $tmpPath, 94 ) : @imagepng( $dstImg, $tmpPath, 6 );

			if ( !$ok && $useWebp ) {
				$ext = 'png';
				$tmpPath = $this->makeTempPath( "hxs_cv_{$userId}", 'png' );
				$tmpFiles[] = $tmpPath;
				$ok = @imagepng( $dstImg, $tmpPath, 6 );
			}
			if ( !$ok ) {
				return Status::newFatal( 'henxsocial-error-storage-write' );
			}

			$fileName = "c{$userId}_{$ts}.{$ext}";
			$storeStatus = $this->coverBackend->storeTempFile( $tmpPath, $fileName );
			if ( !$storeStatus->isOK() ) {
				return $storeStatus;
			}
		} finally {
			foreach ( $tmpFiles as $tf ) {
				if ( is_file( $tf ) ) {
					@unlink( $tf );
				}
			}
		}

		$coverValue = 'custom:' . $fileName;
		( new ProfileService() )->updateCoverMeta( $userId, $coverValue );

		return Status::newGood( [
			'cover_preset' => $coverValue,
			'cover_url' => $this->getCoverUrl( $coverValue ),
			'cover_style' => ProfileService::resolveCoverStyle( $coverValue ),
		] );
	}

	/**
	 * Remove custom cover image and switch back to a built-in gradient preset.
	 */
	public function removeCover( User $targetUser, string $preset = 'aurora' ): Status {
		$userId = $targetUser->getId();
		if ( $userId <= 0 ) {
			return Status::newFatal( 'henxsocial-user-not-found' );
		}
		if ( !isset( ProfileService::COVER_PRESETS[$preset] ) ) {
			$preset = 'aurora';
		}
		$this->coverBackend->deleteMatching( '/^c' . $userId . '_\d+\.(webp|png|jpg|jpeg)$/i' );
		( new ProfileService() )->updateCoverMeta( $userId, $preset );

		return Status::newGood( [
			'cover_preset' => $preset,
			'cover_url' => '',
			'cover_style' => ProfileService::resolveCoverStyle( $preset ),
		] );
	}

	private function supportsWebp(): bool {
		if ( !function_exists( 'imagewebp' ) || !function_exists( 'gd_info' ) ) {
			return false;
		}
		$gd = gd_info();
		return !empty( $gd['WebP Support'] );
	}

	private function makeTempPath( string $prefix, string $ext ): string {
		$dir = rtrim( wfTempDir(), '/\\' );
		$rand = bin2hex( random_bytes( 6 ) );
		return $dir . DIRECTORY_SEPARATOR . "{$prefix}_{$rand}.{$ext}";
	}

	private function unlinkUserAvatarFiles( int $userId ): void {
		foreach ( [ 'l', 'm', 's' ] as $sizeKey ) {
			foreach ( [ 'webp', 'png', 'jpg', 'jpeg', 'gif' ] as $ext ) {
				$this->avatarBackend->deleteIfExists( "u{$userId}_{$sizeKey}.{$ext}" );
			}
		}
	}

	/**
	 * Return a relative path from $wgUploadPath/avatars/ for legacy SocialProfile consumers
	 * (such as CommentStreams SocialProfileInterface::getAvatar).
	 */
	public function getCompatAvatarImageRelPath( int $userId, string $size = 'm' ): string {
		$sizeKey = self::normalizeSize( $size );
		$explicitBackend = trim( (string)$this->config->get( 'HenXSocialFileBackend' ) ) !== '';
		$relPrefix = $explicitBackend ? '../henxsocial-avatars/' : '../henxsocial/avatars/';

		if ( $userId > 0 ) {
			$profile = ( new ProfileService() )->getProfile( $userId );
			if ( $profile['avatar_file'] !== '' ) {
				$ext = pathinfo( $profile['avatar_file'], PATHINFO_EXTENSION ) ?: 'webp';
				$ver = $profile['avatar_updated'] !== '' ? '?v=' . rawurlencode( $profile['avatar_updated'] ) : '';
				return "{$relPrefix}u{$userId}_{$sizeKey}.{$ext}{$ver}";
			}
		}

		$userName = '';
		if ( $userId > 0 ) {
			$u = MediaWikiServices::getInstance()->getUserFactory()->newFromId( $userId );
			$userName = $u->getName();
		}
		$svgName = 'default_v2_u' . max( 0, $userId ) . '.svg';
		if ( !$this->avatarBackend->fileExists( $svgName ) ) {
			$this->avatarBackend->storeContent( $this->buildDefaultAvatarSvg( $userId, $userName ), $svgName );
		}
		return $relPrefix . $svgName;
	}

	/**
	 * Minimalist line-art person silhouette SVG avatar when user hasn't uploaded one
	 * (soft neutral slate for guests, deterministic modern gradient for registered users).
	 */
	public function buildDefaultAvatarSvg( int $userId, string $userName ): string {
		if ( $userId <= 0 ) {
			$c1 = '#F1F5F9';
			$c2 = '#DDE5EF';
			$fg = '#334155';
			$strokeOp = '0.92';
			$headTint = '0.08';
			$tintTop = '0.10';
		} else {
			$palettes = [
				[ '#38BDF8', '#0284C7' ],
				[ '#818CF8', '#4F46E5' ],
				[ '#32ABE2', '#1A648C' ],
				[ '#34D399', '#059669' ],
				[ '#FBBF24', '#D97706' ],
				[ '#F472B6', '#DB2777' ],
				[ '#A78BFA', '#7C3AED' ],
				[ '#2DD4BF', '#0D9488' ],
			];
			$idx = abs( crc32( $userName !== '' ? $userName : (string)$userId ) ) % count( $palettes );
			[ $c1, $c2 ] = $palettes[$idx];
			$fg = '#FFFFFF';
			$strokeOp = '0.96';
			$headTint = '0.12';
			$tintTop = '0.16';
		}

		return "<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 128 128'>"
			. "<defs>"
			. "<linearGradient id='bg' x1='0' y1='0' x2='1' y2='1'>"
			. "<stop offset='0%' stop-color='{$c1}'/><stop offset='100%' stop-color='{$c2}'/>"
			. "</linearGradient>"
			. "<linearGradient id='sh' x1='0' y1='0' x2='0' y2='1'>"
			. "<stop offset='0%' stop-color='{$fg}' stop-opacity='{$tintTop}'/>"
			. "<stop offset='100%' stop-color='{$fg}' stop-opacity='0'/>"
			. "</linearGradient>"
			. "</defs>"
			. "<rect width='128' height='128' fill='url(#bg)'/>"
			. "<circle cx='64' cy='46' r='18.5' fill='{$fg}' fill-opacity='{$headTint}'/>"
			. "<path d='M 27 104 C 29.5 85 44 75.5 64 75.5 C 84 75.5 98.5 85 101 104 Z' fill='url(#sh)'/>"
			. "<circle cx='64' cy='46' r='18.5' fill='none' stroke='{$fg}' stroke-opacity='{$strokeOp}' stroke-width='6.6'/>"
			. "<path d='M 27 103 C 29.5 85 44 75.5 64 75.5 C 84 75.5 98.5 85 101 103' "
			. "fill='none' stroke='{$fg}' stroke-opacity='{$strokeOp}' stroke-width='6.6' "
			. "stroke-linecap='round' stroke-linejoin='round'/>"
			. "</svg>";
	}

	/**
	 * Minimalist line-art SVG avatar data URI when user hasn't uploaded one.
	 */
	public function buildDefaultAvatarDataUri( int $userId, string $userName ): string {
		return 'data:image/svg+xml;charset=UTF-8,' . rawurlencode( $this->buildDefaultAvatarSvg( $userId, $userName ) );
	}
}
