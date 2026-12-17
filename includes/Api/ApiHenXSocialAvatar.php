<?php

namespace HenXSocial\Api;

use HenXSocial\Services\AvatarService;
use MediaWiki\Api\ApiBase;
use MediaWiki\MediaWikiServices;
use Wikimedia\ParamValidator\ParamValidator;

/**
 * Action API: action=henxsocial-avatar
 * Supports uploading cropped avatar (multipart file or base64 data URI) and resetting to default.
 */
class ApiHenXSocialAvatar extends ApiBase {

	public function execute(): void {
		$user = $this->getUser();
		if ( !$user->isRegistered() ) {
			$this->dieWithError( 'apierror-mustbeloggedin' );
		}
		if ( $user->getBlock() ) {
			$this->dieBlocked( $user->getBlock() );
		}

		$params = $this->extractRequestParams();
		$do = $params['do'];
		$targetId = (int)( $params['userid'] ?? 0 );
		if ( $targetId <= 0 ) {
			$targetId = $user->getId();
		}

		$services = MediaWikiServices::getInstance();
		$isMod = $services->getPermissionManager()->userHasRight( $user, 'henxsocial-moderate' );
		if ( $targetId !== $user->getId() ) {
			// Only owner can upload avatar/cover; moderators may only clear violating media via remove/removecover
			if ( !$isMod || !in_array( $do, [ 'remove', 'removecover' ], true ) ) {
				$this->dieWithError( 'henxsocial-error-own-media-only' );
			}
		}

		$targetUser = $services->getUserFactory()->newFromId( $targetId );
		if ( !$targetUser->isRegistered() ) {
			$this->dieWithError( 'henxsocial-user-not-found' );
		}

		$avatarService = new AvatarService();

		if ( $do === 'remove' ) {
			$status = $avatarService->removeAvatar( $targetUser );
			if ( !$status->isOK() ) {
				$this->dieStatus( $status );
			}
			$this->getResult()->addValue( null, $this->getModuleName(), [
				'result' => 'ok',
				'avatar' => $status->getValue(),
			] );
			return;
		}

		if ( $do === 'removecover' ) {
			$preset = trim( (string)( $params['preset'] ?? 'aurora' ) );
			$status = $avatarService->removeCover( $targetUser, $preset );
			if ( !$status->isOK() ) {
				$this->dieStatus( $status );
			}
			$this->getResult()->addValue( null, $this->getModuleName(), [
				'result' => 'ok',
				'cover' => $status->getValue(),
			] );
			return;
		}

		// Upload mode (avatar or cover): accept either multipart 'file' or base64 'image'
		$bytes = '';
		$upload = $this->getRequest()->getUpload( 'file' );
		if ( $upload && $upload->exists() && $upload->getTempName() ) {
			$raw = @file_get_contents( $upload->getTempName() );
			if ( $raw !== false ) {
				$bytes = $raw;
			}
		} elseif ( !empty( $params['image'] ) ) {
			$b64 = (string)$params['image'];
			if ( preg_match( '/^data:image\/[a-zA-Z0-9+.-]+;base64,(.+)$/s', $b64, $m ) ) {
				$b64 = $m[1];
			}
			$decoded = base64_decode( $b64, true );
			if ( $decoded !== false ) {
				$bytes = $decoded;
			}
		}

		if ( $bytes === '' ) {
			$this->dieWithError( 'henxsocial-error-no-image' );
		}

		if ( $do === 'uploadcover' ) {
			$status = $avatarService->saveCoverFromBytes( $targetUser, $bytes );
			if ( !$status->isOK() ) {
				$this->dieStatus( $status );
			}
			$this->getResult()->addValue( null, $this->getModuleName(), [
				'result' => 'ok',
				'cover' => $status->getValue(),
			] );
			return;
		}

		$status = $avatarService->saveAvatarFromBytes( $targetUser, $bytes );
		if ( !$status->isOK() ) {
			$this->dieStatus( $status );
		}

		$this->getResult()->addValue( null, $this->getModuleName(), [
			'result' => 'ok',
			'avatar' => $status->getValue(),
		] );
	}

	public function getAllowedParams(): array {
		return [
			'do' => [
				ParamValidator::PARAM_TYPE => [ 'upload', 'remove', 'uploadcover', 'removecover' ],
				ParamValidator::PARAM_DEFAULT => 'upload',
			],
			'userid' => [
				ParamValidator::PARAM_TYPE => 'integer',
				ParamValidator::PARAM_DEFAULT => 0,
			],
			'preset' => [
				ParamValidator::PARAM_TYPE => 'string',
				ParamValidator::PARAM_DEFAULT => 'aurora',
			],
			'image' => [
				ParamValidator::PARAM_TYPE => 'string',
			],
			'file' => [
				ParamValidator::PARAM_TYPE => 'upload',
			],
		];
	}

	public function needsToken(): string {
		return 'csrf';
	}

	public function isWriteMode(): bool {
		return true;
	}

	public function mustBePosted(): bool {
		return true;
	}
}
