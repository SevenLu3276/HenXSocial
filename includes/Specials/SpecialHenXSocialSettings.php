<?php

namespace HenXSocial\Specials;

use HenXSocial\Services\AvatarService;
use HenXSocial\Services\ProfileService;
use MediaWiki\Html\Html;
use MediaWiki\MediaWikiServices;
use MediaWiki\SpecialPage\SpecialPage;
use MediaWiki\Title\Title;

/**
 * Special:HenXSocialSettings (特殊:社交资料设置)
 * Dedicated settings page for profile fields, cover theme, avatar, and board mute blocklist.
 */
class SpecialHenXSocialSettings extends SpecialPage {

	public function __construct() {
		parent::__construct( 'HenXSocialSettings' );
	}

	public function doesWrites(): bool {
		return true;
	}

	protected function getGroupName(): string {
		return 'users';
	}

	public function execute( $subPage ): void {
		$this->setHeaders();
		$this->requireLogin();

		$user = $this->getUser();
		$out = $this->getOutput();
		$req = $this->getRequest();
		$out->setPageTitleMsg( $this->msg( 'henxsocialsettings' ) );
		$out->addModuleStyles( [ 'ext.henxsocial.styles' ] );
		$out->addModules( [ 'ext.henxsocial.scripts' ] );

		$profileService = new ProfileService();
		$avatarService = new AvatarService();
		$userId = $user->getId();
		$noticeHtml = '';

		if ( $req->wasPosted() && $user->matchEditToken( (string)$req->getVal( 'wpEditToken' ) ) ) {
			$formAction = (string)$req->getVal( 'hxs_form_action', 'save_profile' );
			if ( $formAction === 'unmute' ) {
				$unmuteId = (int)$req->getVal( 'unmute_userid', 0 );
				$profileService->setUserMuted( $userId, $unmuteId, false );
				$noticeHtml = '<div class="hxs-alert hxs-alert-ok">' . htmlspecialchars( $this->msg( 'henxsocial-settings-unmuted' )->text() ) . '</div>';
			} else {
				$rawLabels = $req->getArray( 'hxs_link_label', [] );
				$rawValues = $req->getArray( 'hxs_link_value', [] );
				$customLinks = [];
				$count = max( count( $rawLabels ), count( $rawValues ) );
				for ( $i = 0; $i < $count; $i++ ) {
					$customLinks[] = [
						'label' => (string)( $rawLabels[$i] ?? '' ),
						'value' => (string)( $rawValues[$i] ?? '' ),
					];
				}
				$status = $profileService->saveProfile( $user, $userId, [
					'nickname' => (string)$req->getVal( 'hxs_nickname', '' ),
					'title' => (string)$req->getVal( 'hxs_title', '' ),
					'location' => (string)$req->getVal( 'hxs_location', '' ),
					'bio' => (string)$req->getVal( 'hxs_bio', '' ),
					'cover_preset' => (string)$req->getVal( 'hxs_cover_preset', '__keep__' ),
					'board_enabled' => $req->getBool( 'hxs_board_enabled' ),
					'links' => $customLinks,
				] );
				if ( $status->isOK() ) {
					$noticeHtml = '<div class="hxs-alert hxs-alert-ok">✅ ' . htmlspecialchars( $this->msg( 'henxsocial-profile-saved' )->text() ) . '</div>';
				} else {
					$noticeHtml = '<div class="hxs-alert hxs-alert-err">⚠️ ' . htmlspecialchars( $status->getMessage()->text() ) . '</div>';
				}
			}
		}

		$profile = $profileService->getProfile( $userId );
		$profile['bio'] = $profileService->getEffectiveBioWikitext( $user, $profile );
		$avatarUrl = $avatarService->getAvatarUrl( $userId, 'l', $user->getName() );
		$coverUrl = $avatarService->getCoverUrl( $profile['cover_preset'] );
		$coverStyle = ProfileService::resolveCoverStyle( $profile['cover_preset'] );
		$userPageUrl = Title::makeTitle( NS_USER, $user->getName() )->getLocalURL();
		$token = htmlspecialchars( $user->getEditToken(), ENT_QUOTES );

		$coverOptions = '';
		if ( $coverUrl !== '' ) {
			$coverOptions .= '<label class="hxs-cover-option">'
				. '<input type="radio" name="hxs_cover_preset" value="__keep__" checked>'
				. '<span class="hxs-cover-swatch" style="' . htmlspecialchars( $coverStyle, ENT_QUOTES ) . '"></span>'
				. '<span>' . htmlspecialchars( $this->msg( 'henxsocial-cover-keep-custom' )->text() ) . '</span>'
				. '</label>';
		}
		foreach ( ProfileService::COVER_PRESETS as $key => $preset ) {
			$checked = $profile['cover_preset'] === $key ? ' checked' : '';
			$coverOptions .= '<label class="hxs-cover-option">'
				. '<input type="radio" name="hxs_cover_preset" value="' . htmlspecialchars( $key, ENT_QUOTES ) . '"' . $checked . '>'
				. '<span class="hxs-cover-swatch" style="background:' . htmlspecialchars( $preset['css'], ENT_QUOTES ) . ';"></span>'
				. '<span>' . htmlspecialchars( $this->msg( $preset['msg'] )->text() ) . '</span>'
				. '</label>';
		}

		// Muted users list
		$mutedHtml = '';
		if ( $profile['muted_users'] ) {
			$userFactory = MediaWikiServices::getInstance()->getUserFactory();
			$items = '';
			foreach ( $profile['muted_users'] as $mid ) {
				$mu = $userFactory->newFromId( (int)$mid );
				$mName = $mu->getName() ?: "User #{$mid}";
				$items .= '<li class="hxs-muted-item">'
					. '<span>' . htmlspecialchars( $mName ) . '</span>'
					. '<form method="post" style="display:inline;">'
						. '<input type="hidden" name="wpEditToken" value="' . $token . '">'
						. '<input type="hidden" name="hxs_form_action" value="unmute">'
						. '<input type="hidden" name="unmute_userid" value="' . (int)$mid . '">'
						. '<button type="submit" class="hxs-btn hxs-btn-sm hxs-btn-ghost">' . htmlspecialchars( $this->msg( 'henxsocial-settings-unmute' )->text() ) . '</button>'
					. '</form>'
					. '</li>';
			}
			$mutedHtml = '<ul class="hxs-muted-list">' . $items . '</ul>';
		} else {
			$mutedHtml = '<p class="hxs-muted">' . htmlspecialchars( $this->msg( 'henxsocial-settings-muted-empty' )->text() ) . '</p>';
		}

		$bootstrap = json_encode( [
			'ownerId' => $userId,
			'ownerName' => $user->getName(),
			'canEditProfile' => true,
			'hasCustomAvatar' => $profile['avatar_file'] !== '',
			'avatarUrlL' => $avatarUrl,
			'hasCustomCover' => $coverUrl !== '',
			'coverUrl' => $coverUrl,
			'coverPreset' => $profile['cover_preset'],
			'coverPresets' => array_map(
				fn ( $k, $v ) => [ 'key' => $k, 'label' => $this->msg( $v['msg'] )->text(), 'css' => $v['css'] ],
				array_keys( ProfileService::COVER_PRESETS ),
				array_values( ProfileService::COVER_PRESETS )
			),
		], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );

		$existingLinks = ProfileService::normalizeLinks( $profile['links'] );
		if ( !$existingLinks ) {
			$existingLinks = [ [ 'label' => '', 'value' => '' ] ];
		}
		$labelPh = htmlspecialchars( $this->msg( 'henxsocial-links-label-placeholder' )->text(), ENT_QUOTES );
		$valuePh = htmlspecialchars( $this->msg( 'henxsocial-links-value-placeholder' )->text(), ENT_QUOTES );
		$removeTitle = htmlspecialchars( $this->msg( 'henxsocial-links-remove' )->text(), ENT_QUOTES );
		$linkRowsHtml = '';
		foreach ( $existingLinks as $lk ) {
			$linkRowsHtml .= '<div class="hxs-link-edit-row" data-hxs-link-row>'
				. '<input type="text" name="hxs_link_label[]" maxlength="24" value="' . htmlspecialchars( $lk['label'], ENT_QUOTES ) . '" placeholder="' . $labelPh . '">'
				. '<input type="text" name="hxs_link_value[]" maxlength="300" value="' . htmlspecialchars( $lk['value'], ENT_QUOTES ) . '" placeholder="' . $valuePh . '">'
				. '<button type="button" class="hxs-btn hxs-btn-sm hxs-btn-ghost hxs-link-remove-btn" data-hxs-link-remove title="' . $removeTitle . '">&times;</button>'
				. '</div>';
		}

		$html = '<div class="hxs-shell hxs-settings-shell" id="henx-social-root" data-hxs-config="' . htmlspecialchars( $bootstrap, ENT_QUOTES ) . '">'
			. '<div class="hxs-page-top">'
				. '<a class="hxs-btn hxs-btn-ghost" href="' . htmlspecialchars( $userPageUrl, ENT_QUOTES ) . '">← ' . htmlspecialchars( $this->msg( 'henxsocial-back-to-profile' )->text() ) . '</a>'
			. '</div>'
			. $noticeHtml
			. '<div class="hxs-card hxs-settings-avatar-card">'
				. '<div class="hxs-settings-avatar-row">'
					. '<img class="hxs-avatar-md" data-hxs-avatar src="' . htmlspecialchars( $avatarUrl, ENT_QUOTES ) . '" alt="avatar">'
					. '<div style="flex:1;min-width:220px;">'
						. '<h3 class="hxs-card-title" style="margin-bottom:4px;">' . htmlspecialchars( $this->msg( 'henxsocial-settings-media-title' )->text() ) . '</h3>'
						. '<p class="hxs-muted" style="margin:0 0 12px 0;">' . htmlspecialchars( $this->msg( 'henxsocial-settings-media-desc' )->text() ) . '</p>'
						. '<div style="display:flex;gap:10px;flex-wrap:wrap;">'
							. '<button type="button" class="hxs-btn hxs-btn-primary" data-hxs-action="open-avatar">' . htmlspecialchars( $this->msg( 'henxsocial-change-avatar' )->text() ) . '</button>'
							. '<button type="button" class="hxs-btn hxs-btn-ghost" data-hxs-action="open-cover">' . htmlspecialchars( $this->msg( 'henxsocial-change-cover' )->text() ) . '</button>'
						. '</div>'
					. '</div>'
				. '</div>'
				. '<div class="hxs-settings-cover-preview" data-hxs-cover style="' . htmlspecialchars( $coverStyle, ENT_QUOTES ) . '"></div>'
			. '</div>'
			. '<form method="post" class="hxs-card hxs-form">'
				. '<input type="hidden" name="wpEditToken" value="' . $token . '">'
				. '<input type="hidden" name="hxs_form_action" value="save_profile">'
				. '<h3 class="hxs-card-title">' . htmlspecialchars( $this->msg( 'henxsocial-settings-basic-title' )->text() ) . '</h3>'
				. '<div class="hxs-form-grid">'
					. '<label class="hxs-field"><span>' . htmlspecialchars( $this->msg( 'henxsocial-field-nickname' )->text() ) . '</span>'
						. '<input type="text" name="hxs_nickname" maxlength="40" value="' . htmlspecialchars( $profile['nickname'], ENT_QUOTES ) . '"></label>'
					. '<label class="hxs-field"><span>' . htmlspecialchars( $this->msg( 'henxsocial-field-title' )->text() ) . '</span>'
						. '<input type="text" name="hxs_title" maxlength="48" value="' . htmlspecialchars( $profile['title'], ENT_QUOTES ) . '"></label>'
					. '<label class="hxs-field"><span>' . htmlspecialchars( $this->msg( 'henxsocial-field-location' )->text() ) . '</span>'
						. '<input type="text" name="hxs_location" maxlength="60" value="' . htmlspecialchars( $profile['location'], ENT_QUOTES ) . '"></label>'
				. '</div>'
				. '<div class="hxs-field">'
					. '<span>' . htmlspecialchars( $this->msg( 'henxsocial-links-section-title' )->text() ) . '</span>'
					. '<div class="hxs-links-editor" data-hxs-links-editor data-hxs-max-links="' . ProfileService::MAX_CUSTOM_LINKS . '" data-hxs-name-label="hxs_link_label[]" data-hxs-name-value="hxs_link_value[]">'
						. '<div class="hxs-links-editor-list" data-hxs-links-list>' . $linkRowsHtml . '</div>'
						. '<div class="hxs-links-editor-bar">'
							. '<button type="button" class="hxs-btn hxs-btn-sm hxs-btn-ghost" data-hxs-link-add>' . htmlspecialchars( $this->msg( 'henxsocial-links-add' )->text() ) . '</button>'
							. '<span class="hxs-muted" style="font-size:12px;">' . htmlspecialchars( $this->msg( 'henxsocial-links-hint' )->text() ) . '</span>'
						. '</div>'
					. '</div>'
				. '</div>'
				. '<label class="hxs-field"><span>' . htmlspecialchars( $this->msg( 'henxsocial-field-bio' )->text() ) . '</span>'
					. '<textarea name="hxs_bio" rows="6" maxlength="20000">' . htmlspecialchars( $profile['bio'] ) . '</textarea></label>'
				. '<div class="hxs-field"><span>' . htmlspecialchars( $this->msg( 'henxsocial-field-cover' )->text() ) . '</span>'
					. '<div class="hxs-cover-grid">' . $coverOptions . '</div></div>'
				. '<label class="hxs-checkbox-row">'
					. '<input type="checkbox" name="hxs_board_enabled" value="1"' . ( $profile['board_enabled'] ? ' checked' : '' ) . '>'
					. '<span>' . htmlspecialchars( $this->msg( 'henxsocial-field-board-enabled' )->text() ) . '</span>'
				. '</label>'
				. '<div class="hxs-form-actions">'
					. '<button type="submit" class="hxs-btn hxs-btn-primary">' . htmlspecialchars( $this->msg( 'henxsocial-save' )->text() ) . '</button>'
				. '</div>'
			. '</form>'
			. '<div class="hxs-card">'
				. '<h3 class="hxs-card-title">' . htmlspecialchars( $this->msg( 'henxsocial-settings-muted-title' )->text() ) . '</h3>'
				. $mutedHtml
			. '</div>'
		. '</div>';

		$out->addHTML( $html );
	}
}
