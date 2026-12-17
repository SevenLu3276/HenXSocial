<?php

namespace HenXSocial\Api;

use HenXSocial\Services\BoardService;
use MediaWiki\Api\ApiBase;
use Wikimedia\ParamValidator\ParamValidator;

/**
 * Action API: action=henxsocial-board
 * Supports listing messages (GET), posting message/reply, deleting, and pinning (POST+CSRF).
 */
class ApiHenXSocialBoard extends ApiBase {

	public function execute(): void {
		$params = $this->extractRequestParams();
		$do = $params['do'];
		$viewer = $this->getUser();
		$boardService = new BoardService();

		if ( $do === 'list' ) {
			$ownerId = (int)$params['ownerid'];
			if ( $ownerId <= 0 ) {
				$this->dieWithError( 'henxsocial-user-not-found' );
			}
			$data = $boardService->listMessages(
				$ownerId,
				(int)$params['limit'],
				(int)$params['offset'],
				$viewer
			);
			$this->getResult()->addValue( null, $this->getModuleName(), $data );
			return;
		}

		// Write operations require POST + CSRF token
		if ( !$this->getRequest()->wasPosted() ) {
			$this->dieWithError( [ 'apierror-mustbeposted', $this->getModuleName() ] );
		}
		if ( !$viewer->isRegistered() ) {
			$this->dieWithError( 'apierror-mustbeloggedin' );
		}
		if ( !$viewer->matchEditToken( (string)( $params['token'] ?? '' ) ) ) {
			$this->dieWithError( 'apierror-badtoken' );
		}

		if ( $do === 'post' ) {
			$status = $boardService->postMessage(
				$viewer,
				(int)$params['ownerid'],
				(string)( $params['content'] ?? '' ),
				(int)$params['parentid'],
				(int)$params['replytouserid']
			);
			if ( !$status->isOK() ) {
				$this->dieStatus( $status );
			}
			$this->getResult()->addValue( null, $this->getModuleName(), [
				'result' => 'ok',
				'message' => $status->getValue(),
			] );
			return;
		}

		if ( $do === 'delete' ) {
			$status = $boardService->deleteMessage( $viewer, (int)$params['messageid'] );
			if ( !$status->isOK() ) {
				$this->dieStatus( $status );
			}
			$this->getResult()->addValue( null, $this->getModuleName(), [ 'result' => 'ok' ] );
			return;
		}

		if ( $do === 'pin' || $do === 'unpin' ) {
			$status = $boardService->setPinned( $viewer, (int)$params['messageid'], $do === 'pin' );
			if ( !$status->isOK() ) {
				$this->dieStatus( $status );
			}
			$this->getResult()->addValue( null, $this->getModuleName(), [ 'result' => 'ok' ] );
		}
	}

	public function getAllowedParams(): array {
		return [
			'do' => [
				ParamValidator::PARAM_TYPE => [ 'list', 'post', 'delete', 'pin', 'unpin' ],
				ParamValidator::PARAM_DEFAULT => 'list',
			],
			'ownerid' => [
				ParamValidator::PARAM_TYPE => 'integer',
				ParamValidator::PARAM_DEFAULT => 0,
			],
			'messageid' => [
				ParamValidator::PARAM_TYPE => 'integer',
				ParamValidator::PARAM_DEFAULT => 0,
			],
			'parentid' => [
				ParamValidator::PARAM_TYPE => 'integer',
				ParamValidator::PARAM_DEFAULT => 0,
			],
			'replytouserid' => [
				ParamValidator::PARAM_TYPE => 'integer',
				ParamValidator::PARAM_DEFAULT => 0,
			],
			'content' => [
				ParamValidator::PARAM_TYPE => 'string',
			],
			'limit' => [
				ParamValidator::PARAM_TYPE => 'integer',
				ParamValidator::PARAM_DEFAULT => 15,
			],
			'offset' => [
				ParamValidator::PARAM_TYPE => 'integer',
				ParamValidator::PARAM_DEFAULT => 0,
			],
			'token' => [
				ParamValidator::PARAM_TYPE => 'string',
			],
		];
	}
}
