<?php

namespace HenXSocial\Api;

use HenXSocial\Services\ContributionService;
use MediaWiki\Api\ApiBase;
use MediaWiki\MediaWikiServices;
use Wikimedia\ParamValidator\ParamValidator;

/**
 * Action API: action=henxsocial-contributions
 * Returns summary stats, 365-day heatmap, recent edits, and community leaderboard.
 */
class ApiHenXSocialContributions extends ApiBase {

	public function execute(): void {
		$params = $this->extractRequestParams();
		$do = $params['do'];
		$contribService = new ContributionService();

		if ( $do === 'leaderboard' ) {
			$list = $contribService->getLeaderboard( (string)$params['period'], (int)$params['limit'] );
			$this->getResult()->addValue( null, $this->getModuleName(), [
				'period' => (string)$params['period'],
				'items' => $list,
			] );
			return;
		}

		$userId = (int)$params['userid'];
		if ( $userId <= 0 ) {
			$userId = $this->getUser()->getId();
		}
		$targetUser = MediaWikiServices::getInstance()->getUserFactory()->newFromId( $userId );
		if ( !$targetUser->isRegistered() ) {
			$this->dieWithError( 'henxsocial-user-not-found' );
		}

		$this->getResult()->addValue( null, $this->getModuleName(), [
			'summary' => $contribService->getSummary( $targetUser ),
			'heatmap' => $contribService->getHeatmap( $targetUser ),
			'recent' => $contribService->getRecentEdits( $targetUser, (int)$params['limit'] ),
		] );
	}

	public function getAllowedParams(): array {
		return [
			'do' => [
				ParamValidator::PARAM_TYPE => [ 'user', 'leaderboard' ],
				ParamValidator::PARAM_DEFAULT => 'user',
			],
			'userid' => [
				ParamValidator::PARAM_TYPE => 'integer',
				ParamValidator::PARAM_DEFAULT => 0,
			],
			'period' => [
				ParamValidator::PARAM_TYPE => [ 'all', 'level', '30d', '7d', 'badges' ],
				ParamValidator::PARAM_DEFAULT => 'all',
			],
			'limit' => [
				ParamValidator::PARAM_TYPE => 'integer',
				ParamValidator::PARAM_DEFAULT => 20,
			],
		];
	}
}
