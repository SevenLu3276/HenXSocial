<?php

namespace HenXSocial\Api;

use HenXSocial\Services\AchievementService;
use MediaWiki\Api\ApiBase;
use MediaWiki\MediaWikiServices;
use Wikimedia\ParamValidator\ParamValidator;

/**
 * Action API: action=henxsocial-achievements
 * Supports listing user achievements, syncing auto milestones, and admin grant/revoke.
 */
class ApiHenXSocialAchievements extends ApiBase {

	public function execute(): void {
		$params = $this->extractRequestParams();
		$do = $params['do'];
		$viewer = $this->getUser();
		$services = MediaWikiServices::getInstance();
		$achService = new AchievementService();

		$targetId = (int)$params['userid'];
		if ( $targetId <= 0 ) {
			$targetId = $viewer->getId();
		}
		$targetUser = $services->getUserFactory()->newFromId( $targetId );
		if ( !$targetUser->isRegistered() ) {
			$this->dieWithError( 'henxsocial-user-not-found' );
		}

		if ( $do === 'list' ) {
			$this->getResult()->addValue( null, $this->getModuleName(), $achService->getUserAchievementsView( $targetUser ) );
			return;
		}

		if ( !$this->getRequest()->wasPosted() ) {
			$this->dieWithError( [ 'apierror-mustbeposted', $this->getModuleName() ] );
		}
		if ( !$viewer->isRegistered() || !$viewer->matchEditToken( (string)( $params['token'] ?? '' ) ) ) {
			$this->dieWithError( 'apierror-badtoken' );
		}

		if ( $do === 'sync' ) {
			$newly = $achService->evaluateForUser( $targetUser );
			$view = $achService->getUserAchievementsView( $targetUser );
			$view['newly_unlocked'] = $newly;
			$this->getResult()->addValue( null, $this->getModuleName(), $view );
			return;
		}

		// Admin grant / revoke
		if ( !$services->getPermissionManager()->userHasRight( $viewer, 'henxsocial-manage' ) ) {
			$this->dieWithError( 'apierror-permissiondenied-generic' );
		}
		$code = trim( (string)( $params['badge'] ?? '' ) );
		if ( $do === 'grant' ) {
			$status = $achService->grantBadge( $targetUser, $code, $viewer->getId(), (string)( $params['reason'] ?? '' ) );
			if ( !$status->isOK() ) {
				$this->dieStatus( $status );
			}
			$this->getResult()->addValue( null, $this->getModuleName(), [ 'result' => 'ok' ] );
		} elseif ( $do === 'revoke' ) {
			$achService->revokeBadge( $targetId, $code );
			$this->getResult()->addValue( null, $this->getModuleName(), [ 'result' => 'ok' ] );
		}
	}

	public function getAllowedParams(): array {
		return [
			'do' => [
				ParamValidator::PARAM_TYPE => [ 'list', 'sync', 'grant', 'revoke' ],
				ParamValidator::PARAM_DEFAULT => 'list',
			],
			'userid' => [
				ParamValidator::PARAM_TYPE => 'integer',
				ParamValidator::PARAM_DEFAULT => 0,
			],
			'badge' => [ ParamValidator::PARAM_TYPE => 'string' ],
			'reason' => [ ParamValidator::PARAM_TYPE => 'string' ],
			'token' => [ ParamValidator::PARAM_TYPE => 'string' ],
		];
	}
}
