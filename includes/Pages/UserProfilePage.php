<?php

namespace HenXSocial\Pages;

use HenXSocial\Services\AchievementService;
use HenXSocial\Services\AvatarService;
use HenXSocial\Services\BoardService;
use HenXSocial\Services\ContributionService;
use HenXSocial\Services\ProfileService;
use MediaWiki\Html\Html;
use MediaWiki\MediaWikiServices;
use MediaWiki\Page\Article;
use MediaWiki\SpecialPage\SpecialPage;
use MediaWiki\Title\Title;
use MediaWiki\User\User;

/**
 * Fully takes over NS_USER root pages (e.g. User:SevenLu) to render
 * HenXSocial's modern 5-in-1 social profile page.
 * User subpages (e.g. User:SevenLu/common.css) are NOT touched and remain standard wiki pages.
 */
class UserProfilePage extends Article {

	public function view(): void {
		$context = $this->getContext();
		$request = $context->getRequest();
		if (
			$request->getRawVal( 'diff' ) !== null
			|| $request->getRawVal( 'oldid' ) !== null
			|| $request->getRawVal( 'direction' ) !== null
		) {
			parent::view();
			return;
		}
		$out = $context->getOutput();
		$title = $this->getTitle();
		$viewer = $context->getUser();
		$services = MediaWikiServices::getInstance();

		$owner = $services->getUserFactory()->newFromName( $title->getText() );
		if ( !$owner || !$owner->isRegistered() ) {
			$out->setPageTitleMsg( $context->msg( 'henxsocial-user-not-found' ) );
			$out->addHTML(
				Html::rawElement( 'div', [ 'class' => 'hxs-empty-page' ],
					Html::element( 'p', [], $context->msg( 'henxsocial-user-not-found' )->text() )
				)
			);
			return;
		}

		$ownerId = $owner->getId();
		$ownerName = $owner->getName();
		$isOwner = $viewer->isRegistered() && $viewer->getId() === $ownerId;
		$isMod = $services->getPermissionManager()->userHasRight( $viewer, 'henxsocial-moderate' );
		$canEditProfile = $isOwner;

		$profileService = new ProfileService();
		$avatarService = new AvatarService();
		$contribService = new ContributionService();
		$achService = new AchievementService();
		$boardService = new BoardService();

		// Ensure baseline achievements (welcome_member etc.) are lazily synced
		$achService->evaluateForUser( $owner );

		$profile = $profileService->getProfile( $ownerId );
		$effectiveBio = $profileService->getEffectiveBioWikitext( $owner, $profile );
		$profile['bio'] = $effectiveBio;
		$avatarUrlL = $avatarService->getAvatarUrl( $ownerId, 'l', $ownerName );
		$contrib = $contribService->getSummary( $owner );
		$recentEdits = $contribService->getRecentEdits( $owner, 6 );
		$achView = $achService->getUserAchievementsView( $owner );
		$boardPreview = $boardService->listMessages( $ownerId, 1, 0, $viewer );

		$displayName = $profile['nickname'] !== '' ? $profile['nickname'] : $ownerName;
		$out->setPageTitle( $displayName );
		$out->setHTMLTitle( $displayName . ' - ' . $context->getConfig()->get( 'Sitename' ) );
		$out->addModuleStyles( [ 'ext.henxsocial.styles' ] );
		$out->addModules( [ 'ext.henxsocial.scripts' ] );

		// Cover style (custom uploaded banner OR gradient preset)
		$coverPreset = $profile['cover_preset'];
		$coverStyle = ProfileService::resolveCoverStyle( $coverPreset );
		$coverUrl = $avatarService->getCoverUrl( $coverPreset );
		$hasCustomCover = $coverUrl !== '';

		// User groups badges (localized via MediaWiki's native group-*-member messages!)
		$groups = $services->getUserGroupManager()->getUserGroups( $owner );

		// Resolve pinned showcase badges
		$badgeByCode = [];
		foreach ( $achView['items'] as $b ) {
			$badgeByCode[$b['code']] = $b;
		}
		$pinnedBadges = [];
		foreach ( $profile['pinned_badges'] as $code ) {
			if ( isset( $badgeByCode[$code] ) && $badgeByCode[$code]['unlocked'] ) {
				$pinnedBadges[] = $badgeByCode[$code];
			}
		}

		// Determine initial active tab from query string (?tab=board|achievements|contributions)
		$reqTab = (string)$context->getRequest()->getVal( 'tab', 'overview' );
		if ( !in_array( $reqTab, [ 'overview', 'board', 'achievements', 'contributions' ], true ) ) {
			$reqTab = 'overview';
		}

		// Build JSON bootstrap payload embedded right on the DOM node (SPA / View Transitions safe!)
		$clientConfig = [
			'ownerId' => $ownerId,
			'ownerName' => $ownerName,
			'displayName' => $displayName,
			'viewerId' => $viewer->getId(),
			'viewerLoggedIn' => $viewer->isRegistered(),
			'isOwner' => $isOwner,
			'isMod' => $isMod,
			'canEditProfile' => $canEditProfile,
			'boardEnabled' => $profile['board_enabled'],
			'viewerMuted' => $viewer->isRegistered() && in_array( $viewer->getId(), $profile['muted_users'], true ) && !$isMod,
			'hasCustomAvatar' => $profile['avatar_file'] !== '',
			'avatarUrlL' => $avatarUrlL,
			'hasCustomCover' => $hasCustomCover,
			'coverUrl' => $coverUrl,
			'coverPreset' => $coverPreset,
			'maxPinnedBadges' => (int)$context->getConfig()->get( 'HenXSocialMaxPinnedBadges' ),
			'boardPageSize' => (int)$context->getConfig()->get( 'HenXSocialBoardPageSize' ),
			'boardMaxLength' => (int)$context->getConfig()->get( 'HenXSocialBoardMaxLength' ),
			'initialTab' => $reqTab,
			'profile' => [
				'nickname' => $profile['nickname'],
				'title' => $profile['title'],
				'location' => $profile['location'],
				'bio' => $profile['bio'],
				'cover_preset' => $profile['cover_preset'],
				'board_enabled' => $profile['board_enabled'],
				'links' => $profile['links'],
			],
			'coverPresets' => array_map(
				static fn ( $k, $v ) => [
					'key' => $k,
					'label' => $context->msg( $v['msg'] )->text(),
					'css' => $v['css'],
				],
				array_keys( ProfileService::COVER_PRESETS ),
				array_values( ProfileService::COVER_PRESETS )
			),
		];

		$talkUrl = Title::makeTitle( NS_USER_TALK, $ownerName )->getLocalURL();
		$contribsUrl = SpecialPage::getTitleFor( 'Contributions', $ownerName )->getLocalURL();
		$leaderboardUrl = SpecialPage::getTitleFor( 'HenXSocialLeaderboard' )->getLocalURL();
		$settingsUrl = SpecialPage::getTitleFor( 'HenXSocialSettings' )->getLocalURL();

		// Build Hero HTML
		$avatarOverlay = $canEditProfile
			? '<button type="button" class="hxs-avatar-edit-btn" data-hxs-action="open-avatar" title="' . htmlspecialchars( $context->msg( 'henxsocial-change-avatar' )->text(), ENT_QUOTES ) . '">'
				. '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/></svg>'
				. '</button>'
			: '';

		$groupPillsHtml = '';
		foreach ( $groups as $g ) {
			$gMsg = $context->msg( "group-{$g}-member", $ownerName );
			$lbl = $gMsg->exists() ? $gMsg->text() : $g;
			$groupPillsHtml .= '<span class="hxs-pill hxs-pill-group">' . htmlspecialchars( $lbl ) . '</span>';
		}

		$titlePillHtml = $profile['title'] !== ''
			? '<span class="hxs-pill hxs-pill-title" data-hxs-bind="title">' . htmlspecialchars( $profile['title'] ) . '</span>'
			: '<span class="hxs-pill hxs-pill-title hxs-hidden" data-hxs-bind="title"></span>';

		$subUserHtml = $profile['nickname'] !== ''
			? '<span class="hxs-username-sub">@' . htmlspecialchars( $ownerName ) . '</span>'
			: '';

		$pinnedHtml = '';
		foreach ( $pinnedBadges as $pb ) {
			$pinnedHtml .= '<span class="hxs-pinned-chip hxs-rarity-' . htmlspecialchars( $pb['rarity'] ) . '" title="' . htmlspecialchars( $pb['name'] . ' — ' . $pb['desc'], ENT_QUOTES ) . '">'
				. $pb['icon_html']
				. '<span>' . htmlspecialchars( $pb['name'] ) . '</span>'
				. '</span>';
		}

		$actionBtnsHtml = '';
		if ( $isOwner ) {
			$actionBtnsHtml .= '<button type="button" class="hxs-btn hxs-btn-primary" data-hxs-action="open-profile-edit">'
				. htmlspecialchars( $context->msg( 'henxsocial-edit-profile' )->text() ) . '</button>';
			$actionBtnsHtml .= '<a class="hxs-btn hxs-btn-ghost" href="' . htmlspecialchars( $settingsUrl, ENT_QUOTES ) . '">'
				. htmlspecialchars( $context->msg( 'henxsocialsettings' )->text() ) . '</a>';
		} else {
			$actionBtnsHtml .= '<a class="hxs-btn hxs-btn-primary" href="' . htmlspecialchars( $talkUrl, ENT_QUOTES ) . '">'
				. htmlspecialchars( $context->msg( 'henxsocial-user-talk' )->text() ) . '</a>';
		}
		$actionBtnsHtml .= '<a class="hxs-btn hxs-btn-ghost" href="' . htmlspecialchars( $leaderboardUrl, ENT_QUOTES ) . '">'
			. htmlspecialchars( $context->msg( 'henxsocial-leaderboard-link' )->text() ) . '</a>';

		// Overview Tab SSR Content (Wikitext parsed!)
		$renderedBio = $effectiveBio !== ''
			? ProfileService::renderBioWikitext( $effectiveBio, $title, $viewer )
			: '';
		$bioHtml = $renderedBio !== ''
			? $renderedBio
			: '<span class="hxs-muted">' . htmlspecialchars( $context->msg( 'henxsocial-bio-empty' )->text() ) . '</span>';
		$editSourceUrl = $title->getLocalURL( [ 'action' => 'edit' ] );
		$bioEditLink = $isOwner
			? '<a class="hxs-card-more" href="' . htmlspecialchars( $editSourceUrl, ENT_QUOTES ) . '">' . htmlspecialchars( $context->msg( 'henxsocial-edit-source' )->text() ) . ' →</a>'
			: '';

		$linksHtml = $this->renderLinksHtml( $profile['links'], $context );
		$recentHtml = $this->renderRecentEditsPreviewHtml( $recentEdits, $context );

		$locationText = $profile['location'] !== '' ? htmlspecialchars( $profile['location'] ) : '<span class="hxs-muted">—</span>';
		$boardCountBadge = $boardPreview['total'] > 0 ? '<span class="hxs-tab-count" data-hxs-board-count>' . (int)$boardPreview['total'] . '</span>' : '<span class="hxs-tab-count hxs-hidden" data-hxs-board-count>0</span>';
		$badgeCountTag = '<span class="hxs-tab-count">' . (int)$achView['unlocked_count'] . '/' . (int)$achView['total_count'] . '</span>';

		$coverEditBtn = $canEditProfile
			? '<button type="button" class="hxs-cover-edit-btn" data-hxs-action="open-cover" title="' . htmlspecialchars( $context->msg( 'henxsocial-cover-modal-title' )->text(), ENT_QUOTES ) . '">'
				. '<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>'
				. '<span>' . htmlspecialchars( $context->msg( 'henxsocial-change-cover' )->text() ) . '</span>'
				. '</button>'
			: '';

		$html = '<div id="henx-social-root" class="hxs-shell" data-hxs-config="' . htmlspecialchars( json_encode( $clientConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ), ENT_QUOTES ) . '">'
			// Hero Card
			. '<section class="hxs-hero">'
				. '<div class="hxs-hero-cover" data-hxs-cover style="' . htmlspecialchars( $coverStyle, ENT_QUOTES ) . '">' . $coverEditBtn . '</div>'
				. '<div class="hxs-hero-body">'
					. '<div class="hxs-hero-main">'
						. '<div class="hxs-avatar-wrap">'
							. '<img class="hxs-avatar-lg" data-hxs-avatar src="' . htmlspecialchars( $avatarUrlL, ENT_QUOTES ) . '" alt="' . htmlspecialchars( $displayName, ENT_QUOTES ) . '">'
							. $avatarOverlay
						. '</div>'
						. '<div class="hxs-identity">'
							. '<div class="hxs-name-row">'
								. '<h2 class="hxs-display-name" data-hxs-bind="displayName">' . htmlspecialchars( $displayName ) . '</h2>'
								. $subUserHtml
								. '<span class="hxs-pill hxs-pill-level">Lv.' . (int)$contrib['level'] . ' · ' . htmlspecialchars( $contrib['level_title'] ) . '</span>'
								. $titlePillHtml
								. $groupPillsHtml
							. '</div>'
							. '<div class="hxs-exp-row">'
								. '<div class="hxs-exp-track"><div class="hxs-exp-fill" style="width:' . (int)$contrib['level_progress'] . '%;"></div></div>'
								. '<span class="hxs-exp-text">EXP ' . (int)$contrib['exp'] . ' / ' . (int)$contrib['next_level_exp'] . '</span>'
							. '</div>'
							. '<div class="hxs-pinned-row" data-hxs-pinned-row>' . $pinnedHtml . '</div>'
						. '</div>'
						. '<div class="hxs-hero-actions">' . $actionBtnsHtml . '</div>'
					. '</div>'
					. '<div class="hxs-kpi-grid">'
						. $this->renderKpi( $context->msg( 'henxsocial-stat-edits' )->text(), (string)$contrib['total_edits'] )
						. $this->renderKpi( $context->msg( 'henxsocial-stat-pages' )->text(), (string)$contrib['created_pages'] )
						. $this->renderKpi( $context->msg( 'henxsocial-stat-badges' )->text(), (string)$achView['unlocked_count'] )
						. $this->renderKpi( $context->msg( 'henxsocial-stat-days' )->text(), (string)$contrib['joined_days'] )
					. '</div>'
				. '</div>'
			. '</section>'

			// Tab Bar
			. '<nav class="hxs-tabs" role="tablist">'
				. $this->renderTabBtn( 'overview', $context->msg( 'henxsocial-tab-overview' )->text(), '', $reqTab === 'overview' )
				. $this->renderTabBtn( 'board', $context->msg( 'henxsocial-tab-board' )->text(), $boardCountBadge, $reqTab === 'board' )
				. $this->renderTabBtn( 'achievements', $context->msg( 'henxsocial-tab-achievements' )->text(), $badgeCountTag, $reqTab === 'achievements' )
				. $this->renderTabBtn( 'contributions', $context->msg( 'henxsocial-tab-contributions' )->text(), '', $reqTab === 'contributions' )
			. '</nav>'

			// Panels
			. '<div class="hxs-panels">'
				// Panel 1: Overview
				. '<section class="hxs-panel' . ( $reqTab === 'overview' ? ' is-active' : '' ) . '" data-hxs-panel="overview">'
					. '<div class="hxs-overview-grid">'
						. '<div class="hxs-col-main">'
							. '<div class="hxs-card">'
								. '<div class="hxs-card-head">'
									. '<h3 class="hxs-card-title">' . htmlspecialchars( $context->msg( 'henxsocial-bio-title' )->text() ) . '</h3>'
									. $bioEditLink
								. '</div>'
								. '<div class="hxs-bio-body mw-parser-output" data-hxs-bind="bio">' . $bioHtml . '</div>'
							. '</div>'
							. '<div class="hxs-card">'
								. '<div class="hxs-card-head">'
									. '<h3 class="hxs-card-title">' . htmlspecialchars( $context->msg( 'henxsocial-recent-activity-title' )->text() ) . '</h3>'
									. '<a class="hxs-card-more" href="' . htmlspecialchars( $contribsUrl, ENT_QUOTES ) . '">' . htmlspecialchars( $context->msg( 'henxsocial-view-contribs' )->text() ) . ' →</a>'
								. '</div>'
								. $recentHtml
							. '</div>'
						. '</div>'
						. '<div class="hxs-col-side">'
							. '<div class="hxs-card">'
								. '<h3 class="hxs-card-title">' . htmlspecialchars( $context->msg( 'henxsocial-info-title' )->text() ) . '</h3>'
								. '<dl class="hxs-meta-list">'
									. '<div><dt>' . htmlspecialchars( $context->msg( 'henxsocial-info-location' )->text() ) . '</dt><dd data-hxs-bind="location">' . $locationText . '</dd></div>'
									. '<div><dt>' . htmlspecialchars( $context->msg( 'henxsocial-info-joined' )->text() ) . '</dt><dd>' . htmlspecialchars( $contrib['joined_date'] ) . '</dd></div>'
									. '<div><dt>' . htmlspecialchars( $context->msg( 'henxsocial-info-edits-30d' )->text() ) . '</dt><dd>' . (int)$contrib['edits_30d'] . '</dd></div>'
								. '</dl>'
								. '<div class="hxs-links-box" data-hxs-links-box>' . $linksHtml . '</div>'
							. '</div>'
						. '</div>'
					. '</div>'
				. '</section>'

				// Panel 2: Board (hydrated dynamically via JS)
				. '<section class="hxs-panel' . ( $reqTab === 'board' ? ' is-active' : '' ) . '" data-hxs-panel="board">'
					. '<div class="hxs-card" data-hxs-board-root>'
						. '<div class="hxs-loading">' . htmlspecialchars( $context->msg( 'henxsocial-loading' )->text() ) . '</div>'
					. '</div>'
				. '</section>'

				// Panel 3: Achievements
				. '<section class="hxs-panel' . ( $reqTab === 'achievements' ? ' is-active' : '' ) . '" data-hxs-panel="achievements">'
					. '<div class="hxs-card" data-hxs-achievements-root>'
						. '<div class="hxs-loading">' . htmlspecialchars( $context->msg( 'henxsocial-loading' )->text() ) . '</div>'
					. '</div>'
				. '</section>'

				// Panel 4: Contributions
				. '<section class="hxs-panel' . ( $reqTab === 'contributions' ? ' is-active' : '' ) . '" data-hxs-panel="contributions">'
					. '<div class="hxs-card" data-hxs-contributions-root>'
						. '<div class="hxs-loading">' . htmlspecialchars( $context->msg( 'henxsocial-loading' )->text() ) . '</div>'
					. '</div>'
				. '</section>'
			. '</div>'
		. '</div>';

		$out->addHTML( $html );
	}

	private function renderKpi( string $label, string $value ): string {
		return '<div class="hxs-kpi"><div class="hxs-kpi-val">' . htmlspecialchars( $value ) . '</div><div class="hxs-kpi-lbl">' . htmlspecialchars( $label ) . '</div></div>';
	}

	private function renderTabBtn( string $key, string $label, string $badgeHtml, bool $active ): string {
		return '<button type="button" role="tab" class="hxs-tab-btn' . ( $active ? ' is-active' : '' ) . '" data-hxs-tab="' . htmlspecialchars( $key, ENT_QUOTES ) . '" aria-selected="' . ( $active ? 'true' : 'false' ) . '">'
			. '<span>' . htmlspecialchars( $label ) . '</span>' . $badgeHtml
			. '</button>';
	}

	private function renderLinksHtml( array $links, $context ): string {
		$items = [];
		$defs = [
			'website' => $context->msg( 'henxsocial-field-link-website' )->text(),
			'bilibili' => $context->msg( 'henxsocial-field-link-bilibili' )->text(),
			'github' => $context->msg( 'henxsocial-field-link-github' )->text(),
		];
		foreach ( $defs as $key => $label ) {
			$val = trim( (string)( $links[$key] ?? '' ) );
			if ( $val !== '' ) {
				$items[] = '<a class="hxs-link-chip" href="' . htmlspecialchars( $val, ENT_QUOTES ) . '" target="_blank" rel="noopener noreferrer">' . htmlspecialchars( $label ) . ' ↗</a>';
			}
		}
		$qq = trim( (string)( $links['qq'] ?? '' ) );
		if ( $qq !== '' ) {
			$items[] = '<span class="hxs-link-chip hxs-link-static">' . htmlspecialchars( $context->msg( 'henxsocial-field-link-qq' )->text() . ': ' . $qq ) . '</span>';
		}
		return $items ? '<div class="hxs-links-list">' . implode( '', $items ) . '</div>' : '';
	}

	private function renderRecentEditsPreviewHtml( array $edits, $context ): string {
		if ( !$edits ) {
			return '<p class="hxs-muted">' . htmlspecialchars( $context->msg( 'henxsocial-contrib-no-edits' )->text() ) . '</p>';
		}
		$newLabel = htmlspecialchars( $context->msg( 'henxsocial-new-page-tag' )->text() );
		$diffLabel = htmlspecialchars( $context->msg( 'henxsocial-diff-label' )->text() );
		$rows = '';
		foreach ( $edits as $e ) {
			$newBadge = $e['is_new'] ? '<span class="hxs-tag-new">' . $newLabel . '</span>' : '';
			$comment = $e['comment'] !== '' ? '<span class="hxs-edit-comment">' . htmlspecialchars( $e['comment'] ) . '</span>' : '';
			$rows .= '<li class="hxs-edit-row">'
				. '<div class="hxs-edit-main">'
					. $newBadge
					. '<a class="hxs-edit-title" href="' . htmlspecialchars( $e['url'], ENT_QUOTES ) . '">' . htmlspecialchars( $e['title'] ) . '</a>'
					. $comment
				. '</div>'
				. '<div class="hxs-edit-meta">'
					. '<a href="' . htmlspecialchars( $e['diff_url'], ENT_QUOTES ) . '">' . $diffLabel . '</a>'
					. '<span>' . htmlspecialchars( $e['timestamp'] ) . '</span>'
				. '</div>'
				. '</li>';
		}
		return '<ul class="hxs-edit-list">' . $rows . '</ul>';
	}
}
