<?php

namespace HenXSocial\EchoNotifications;

use MediaWiki\Extension\Notifications\Formatters\EchoEventPresentationModel;

/**
 * Echo notification presentation model for newly unlocked/granted achievements.
 */
class AchievementPresentationModel extends EchoEventPresentationModel {

	public function getIconType(): string {
		return 'henxsocial-achievement';
	}

	public function getHeaderMessage() {
		$badgeName = (string)$this->event->getExtraParam( 'badge-name', '' );
		return $this->msg( 'henxsocial-echo-achievement-header' )->plaintextParams( $badgeName );
	}

	public function getPrimaryLink() {
		$title = $this->event->getTitle();
		if ( !$title ) {
			return false;
		}
		return [
			'url' => $title->getLocalURL( [ 'tab' => 'achievements' ] ),
			'label' => $this->msg( 'henxsocial-tab-achievements' )->text(),
		];
	}
}
