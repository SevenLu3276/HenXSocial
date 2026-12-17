<?php
/**
 * Collision-safe compatibility shim for SocialProfile's global \wAvatar class.
 * Only defines \wAvatar if another avatar extension has not already defined it.
 */

use HenXSocial\Services\AvatarService;
use MediaWiki\Html\Html;

if ( !class_exists( 'wAvatar', false ) ) {
	// phpcs:ignore Squiz.Classes.ValidClassName.NotCamelCaps
	class wAvatar {

		private int $userId;
		private string $size;

		/**
		 * @param int $userId
		 * @param string $size One of 's', 'm', 'ml', 'l'
		 */
		public function __construct( $userId, $size = 'm' ) {
			$this->userId = (int)$userId;
			$this->size = AvatarService::normalizeSize( (string)$size );
		}

		/**
		 * Return raw avatar image URL (or data URI for default avatar).
		 */
		public function getAvatarUrlRaw(): string {
			$service = new AvatarService();
			return $service->getAvatarUrl( $this->userId, $this->size );
		}

		/**
		 * Return HTML <img> element matching SocialProfile's wAvatar::getAvatarURL() contract.
		 *
		 * @param array $extraParams
		 * @return string
		 */
		public function getAvatarURL( $extraParams = [] ): string {
			$url = $this->getAvatarUrlRaw();
			$attrs = array_merge( [
				'src' => $url,
				'alt' => 'avatar',
				'class' => 'hx-user-avatar',
				'loading' => 'lazy',
			], is_array( $extraParams ) ? $extraParams : [] );

			return Html::element( 'img', $attrs );
		}

		/**
		 * Return legacy relative filename under $wgUploadPath/avatars/ (used by CommentStreams etc.).
		 */
		public function getAvatarImage(): string {
			return ( new AvatarService() )->getCompatAvatarImageRelPath( $this->userId, $this->size );
		}

		/**
		 * Whether the user is using the default avatar.
		 */
		public function isDefault(): bool {
			return !( new AvatarService() )->hasCustomAvatar( $this->userId );
		}

		public function __toString(): string {
			return $this->getAvatarURL();
		}
	}
}
