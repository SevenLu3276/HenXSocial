<?php

namespace HenXSocial\Api;

use HenXSocial\Services\ProfileService;
use MediaWiki\Api\ApiBase;
use MediaWiki\Title\Title;
use Wikimedia\ParamValidator\ParamValidator;

/**
 * Action API: action=henxsocial-profile
 * Supports updating profile info, pinning showcase badges, and muting/unmuting board users.
 */
class ApiHenXSocialProfile extends ApiBase {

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

		if ( $targetId !== $user->getId() ) {
			$this->dieWithError( 'henxsocial-error-own-profile-only' );
		}

		$profileService = new ProfileService();

		if ( $do === 'update' ) {
			$links = json_decode( (string)( $params['links'] ?? '{}' ), true );
			if ( !is_array( $links ) ) {
				$links = [];
			}
			$input = [
				'nickname' => $params['nickname'] ?? '',
				'title' => $params['title'] ?? '',
				'location' => $params['location'] ?? '',
				'bio' => $params['bio'] ?? '',
				'cover_preset' => $params['cover_preset'] ?? 'aurora',
				'board_enabled' => (bool)( $params['board_enabled'] ?? true ),
				'links' => $links,
			];
			$status = $profileService->saveProfile( $user, $targetId, $input );
			if ( !$status->isOK() ) {
				$this->dieStatus( $status );
			}
			$savedProfile = $status->getValue();
			$userTitle = Title::makeTitle( NS_USER, $user->getName() );
			$bioHtml = ProfileService::renderBioWikitext( (string)( $savedProfile['bio'] ?? '' ), $userTitle, $user );
			$this->getResult()->addValue( null, $this->getModuleName(), [
				'result' => 'ok',
				'profile' => $savedProfile,
				'bio_html' => $bioHtml,
			] );
			return;
		}

		if ( $do === 'pinbadges' ) {
			$codes = json_decode( (string)( $params['badges'] ?? '[]' ), true );
			if ( !is_array( $codes ) ) {
				$codes = [];
			}
			$status = $profileService->setPinnedBadges( $targetId, $codes );
			if ( !$status->isOK() ) {
				$this->dieStatus( $status );
			}
			$this->getResult()->addValue( null, $this->getModuleName(), [
				'result' => 'ok',
				'pinned' => $status->getValue(),
			] );
			return;
		}

		if ( $do === 'mute' || $do === 'unmute' ) {
			$muteUserId = (int)( $params['muteuserid'] ?? 0 );
			$status = $profileService->setUserMuted( $targetId, $muteUserId, $do === 'mute' );
			if ( !$status->isOK() ) {
				$this->dieStatus( $status );
			}
			$this->getResult()->addValue( null, $this->getModuleName(), [
				'result' => 'ok',
				'muted_users' => $status->getValue(),
			] );
		}
	}

	public function getAllowedParams(): array {
		return [
			'do' => [
				ParamValidator::PARAM_TYPE => [ 'update', 'pinbadges', 'mute', 'unmute' ],
				ParamValidator::PARAM_REQUIRED => true,
			],
			'userid' => [
				ParamValidator::PARAM_TYPE => 'integer',
				ParamValidator::PARAM_DEFAULT => 0,
			],
			'nickname' => [ ParamValidator::PARAM_TYPE => 'string' ],
			'title' => [ ParamValidator::PARAM_TYPE => 'string' ],
			'location' => [ ParamValidator::PARAM_TYPE => 'string' ],
			'bio' => [ ParamValidator::PARAM_TYPE => 'string' ],
			'cover_preset' => [ ParamValidator::PARAM_TYPE => 'string' ],
			'board_enabled' => [
				ParamValidator::PARAM_TYPE => 'boolean',
				ParamValidator::PARAM_DEFAULT => true,
			],
			'links' => [ ParamValidator::PARAM_TYPE => 'string' ],
			'badges' => [ ParamValidator::PARAM_TYPE => 'string' ],
			'muteuserid' => [
				ParamValidator::PARAM_TYPE => 'integer',
				ParamValidator::PARAM_DEFAULT => 0,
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
