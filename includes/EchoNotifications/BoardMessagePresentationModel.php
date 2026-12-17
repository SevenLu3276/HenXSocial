<?php

namespace HenXSocial\EchoNotifications;

use MediaWiki\Extension\Notifications\Formatters\EchoEventPresentationModel;
use MediaWiki\Title\Title;

/**
 * Echo notification presentation model for HenXSocial board messages & replies.
 */
class BoardMessagePresentationModel extends EchoEventPresentationModel {

	public function getIconType(): string {
		return 'henxsocial-chat';
	}

	public function getHeaderMessage() {
		if ( $this->isBundled() ) {
			$msg = $this->msg( 'henxsocial-echo-board-bundle' );
			$agent = $this->event->getAgent();
			$msg->params( $agent ? $agent->getName() : '' );
			$msg->numParams( $this->getBundleCount() );
			return $msg;
		}

		$isReply = $this->event->getType() === 'henxsocial-board-reply';
		$key = $isReply ? 'henxsocial-echo-board-reply-header' : 'henxsocial-echo-board-header';
		$msg = $this->getMessageWithAgent( $key );
		return $msg;
	}

	public function getBodyMessage() {
		$excerpt = trim( (string)$this->event->getExtraParam( 'excerpt', '' ) );
		if ( $excerpt === '' ) {
			return false;
		}
		return $this->msg( 'rawmessage' )->plaintextParams( $excerpt );
	}

	public function getPrimaryLink() {
		$ownerName = (string)$this->event->getExtraParam( 'owner-name', '' );
		$title = $ownerName !== ''
			? Title::makeTitle( NS_USER, $ownerName )
			: $this->event->getTitle();
		if ( !$title ) {
			return false;
		}
		return [
			'url' => $title->getLocalURL( [ 'tab' => 'board' ] ),
			'label' => $this->msg( 'henxsocial-tab-board' )->text(),
		];
	}
}
