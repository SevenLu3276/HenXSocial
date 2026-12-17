<?php

namespace HenXSocial\Specials;

use HenXSocial\Services\AchievementService;
use HenXSocial\Services\ContributionService;
use MediaWiki\MediaWikiServices;
use MediaWiki\SpecialPage\SpecialPage;

/**
 * Special:HenXSocialBadges (特殊:成就勋章管理)
 * Admin console to create/edit/delete achievements and manually grant/revoke badges.
 */
class SpecialHenXSocialBadges extends SpecialPage {

	public function __construct() {
		if ( version_compare( MW_VERSION, '1.46', '>=' ) ) {
			parent::__construct( 'HenXSocialBadges' );
		} else {
			// @phan-suppress-next-line PhanParamTooMany
			parent::__construct( 'HenXSocialBadges', 'henxsocial-manage' );
		}
	}

	public function getRestriction(): string {
		return 'henxsocial-manage';
	}

	public function isListed(): bool {
		return $this->userCanExecute( $this->getUser() );
	}

	public function doesWrites(): bool {
		return true;
	}

	protected function getGroupName(): string {
		return 'users';
	}

	public function execute( $subPage ): void {
		$this->setHeaders();
		$this->checkPermissions();

		$user = $this->getUser();
		$out = $this->getOutput();
		$req = $this->getRequest();
		$out->setPageTitleMsg( $this->msg( 'henxsocialbadges' ) );
		$out->addModuleStyles( [ 'ext.henxsocial.styles' ] );
		$out->addModules( [ 'ext.henxsocial.scripts' ] );

		$achService = new AchievementService();
		$notice = '';

		if ( $req->wasPosted() && $user->matchEditToken( (string)$req->getVal( 'wpEditToken' ) ) ) {
			$op = (string)$req->getVal( 'op', '' );
			if ( $op === 'save_badge' ) {
				$status = $achService->saveBadgeDefinition( [
					'code' => $req->getVal( 'code', '' ),
					'name' => $req->getVal( 'name', '' ),
					'desc' => $req->getVal( 'desc', '' ),
					'icon' => $req->getVal( 'icon', 'star' ),
					'color' => $req->getVal( 'color', '#32ABE2' ),
					'rarity' => $req->getVal( 'rarity', 'common' ),
					'rule_type' => $req->getVal( 'rule_type', 'manual' ),
					'rule_threshold' => $req->getInt( 'rule_threshold', 0 ),
					'sort' => $req->getInt( 'sort', 100 ),
				] );
				$notice = $status->isOK()
					? '<div class="hxs-alert hxs-alert-ok">' . htmlspecialchars( $this->msg( 'henxsocial-admin-badge-saved' )->text() ) . '</div>'
					: '<div class="hxs-alert hxs-alert-err">' . htmlspecialchars( $status->getMessage()->text() ) . '</div>';
			} elseif ( $op === 'delete_badge' ) {
				$achService->deleteBadgeDefinition( (string)$req->getVal( 'code', '' ) );
				$notice = '<div class="hxs-alert hxs-alert-ok">' . htmlspecialchars( $this->msg( 'henxsocial-admin-badge-deleted' )->text() ) . '</div>';
			} elseif ( $op === 'grant_user' || $op === 'revoke_user' ) {
				$targetName = trim( (string)$req->getVal( 'target_user', '' ) );
				$badgeCode = trim( (string)$req->getVal( 'badge_code', '' ) );
				$reason = trim( (string)$req->getVal( 'reason', '' ) );
				$targetUser = MediaWikiServices::getInstance()->getUserFactory()->newFromName( $targetName );
				if ( !$targetUser || !$targetUser->isRegistered() ) {
					$notice = '<div class="hxs-alert hxs-alert-err">' . htmlspecialchars( $this->msg( 'henxsocial-admin-user-missing', $targetName )->text() ) . '</div>';
				} elseif ( $op === 'grant_user' ) {
					$status = $achService->grantBadge( $targetUser, $badgeCode, $user->getId(), $reason );
					$notice = $status->isOK()
						? '<div class="hxs-alert hxs-alert-ok">' . htmlspecialchars( $this->msg( 'henxsocial-admin-badge-granted', $targetUser->getName(), $badgeCode )->text() ) . '</div>'
						: '<div class="hxs-alert hxs-alert-err">' . htmlspecialchars( $status->getMessage()->text() ) . '</div>';
				} else {
					$achService->revokeBadge( $targetUser->getId(), $badgeCode );
					$notice = '<div class="hxs-alert hxs-alert-ok">' . htmlspecialchars( $this->msg( 'henxsocial-admin-badge-revoked', $targetUser->getName(), $badgeCode )->text() ) . '</div>';
				}
			} elseif ( $op === 'save_levels' ) {
				$stepInc = $req->getInt( 'level_step_increment', 300 );
				$mins = $req->getArray( 'level_min', [] );
				$titles = $req->getArray( 'level_title', [] );
				$rawMap = [];
				$cnt = max( count( $mins ), count( $titles ) );
				for ( $i = 0; $i < $cnt; $i++ ) {
					$lv = (int)( $mins[$i] ?? 0 );
					$lbl = trim( (string)( $titles[$i] ?? '' ) );
					if ( $lv >= 1 && $lbl !== '' ) {
						$rawMap[$lv] = $lbl;
					}
				}
				$status = ContributionService::saveLevelConfig( $user, $stepInc, $rawMap );
				$notice = $status->isOK()
					? '<div class="hxs-alert hxs-alert-ok">' . htmlspecialchars( $this->msg( 'henxsocial-admin-levels-saved' )->text() ) . '</div>'
					: '<div class="hxs-alert hxs-alert-err">' . htmlspecialchars( $status->getMessage()->text() ) . '</div>';
			} elseif ( $op === 'reset_levels' ) {
				$status = ContributionService::resetLevelConfig( $user );
				$notice = $status->isOK()
					? '<div class="hxs-alert hxs-alert-ok">' . htmlspecialchars( $this->msg( 'henxsocial-admin-levels-reset-done' )->text() ) . '</div>'
					: '<div class="hxs-alert hxs-alert-err">' . htmlspecialchars( $status->getMessage()->text() ) . '</div>';
			}
		}

		$levelCfg = ContributionService::getLevelConfig();
		$lvMinPh = htmlspecialchars( $this->msg( 'henxsocial-admin-level-min-placeholder' )->text(), ENT_QUOTES );
		$lvTitlePh = htmlspecialchars( $this->msg( 'henxsocial-admin-level-title-placeholder' )->text(), ENT_QUOTES );
		$lvRemoveTitle = htmlspecialchars( $this->msg( 'henxsocial-links-remove' )->text(), ENT_QUOTES );
		$levelRowsHtml = '';
		foreach ( $levelCfg['titles'] as $minLv => $lvTitle ) {
			$levelRowsHtml .= '<div class="hxs-link-edit-row" data-hxs-level-row>'
				. '<input type="number" name="level_min[]" min="1" max="999" value="' . (int)$minLv . '" placeholder="' . $lvMinPh . '">'
				. '<input type="text" name="level_title[]" maxlength="32" value="' . htmlspecialchars( $lvTitle, ENT_QUOTES ) . '" placeholder="' . $lvTitlePh . '">'
				. '<button type="button" class="hxs-btn hxs-btn-sm hxs-btn-ghost hxs-link-remove-btn" data-hxs-level-remove title="' . $lvRemoveTitle . '">&times;</button>'
				. '</div>';
		}

		$badges = $achService->getAllBadges();
		$token = htmlspecialchars( $user->getEditToken(), ENT_QUOTES );

		$badgeOptions = '';
		$tableRows = '';
		foreach ( $badges as $b ) {
			$badgeOptions .= '<option value="' . htmlspecialchars( $b['code'], ENT_QUOTES ) . '">' . htmlspecialchars( $b['name'] . ' (' . $b['code'] . ')' ) . '</option>';
			$ruleDesc = $b['rule_type'] === 'manual'
				? $this->msg( 'henxsocial-badge-manual' )->text()
				: "{$b['rule_type']} >= {$b['rule_threshold']}";
			$tableRows .= '<tr>'
				. '<td><span class="hxs-admin-badge-icon">' . AchievementService::renderBadgeIconHtml( $b['icon'], $b['color'] ) . '</span></td>'
				. '<td><code>' . htmlspecialchars( $b['code'] ) . '</code></td>'
				. '<td><strong>' . htmlspecialchars( $b['name'] ) . '</strong><div class="hxs-muted" style="font-size:12px;">' . htmlspecialchars( $b['desc'] ) . '</div></td>'
				. '<td><span class="hxs-pill hxs-rarity-' . htmlspecialchars( $b['rarity'] ) . '">' . htmlspecialchars( $b['rarity'] ) . '</span></td>'
				. '<td>' . htmlspecialchars( $ruleDesc ) . '</td>'
				. '<td>'
					. '<form method="post" style="display:inline;">'
						. '<input type="hidden" name="wpEditToken" value="' . $token . '">'
						. '<input type="hidden" name="op" value="delete_badge">'
						. '<input type="hidden" name="code" value="' . htmlspecialchars( $b['code'], ENT_QUOTES ) . '">'
						. '<button type="submit" class="hxs-btn hxs-btn-sm hxs-btn-danger">' . htmlspecialchars( $this->msg( 'henxsocial-delete' )->text() ) . '</button>'
					. '</form>'
				. '</td>'
				. '</tr>';
		}

		$html = '<div class="hxs-shell" id="henx-social-root" data-hxs-config="{}">'
			. $notice
			. '<div class="hxs-overview-grid">'
				. '<form method="post" class="hxs-card hxs-form">'
					. '<input type="hidden" name="wpEditToken" value="' . $token . '">'
					. '<input type="hidden" name="op" value="save_badge">'
					. '<h3 class="hxs-card-title">' . htmlspecialchars( $this->msg( 'henxsocial-admin-create-title' )->text() ) . '</h3>'
					. '<div class="hxs-form-grid">'
						. '<label class="hxs-field"><span>Code (slug)</span><input type="text" name="code" required placeholder="event_2026"></label>'
						. '<label class="hxs-field"><span>Name</span><input type="text" name="name" required></label>'
						. '<label class="hxs-field"><span>Icon (built-in or URL)</span><input type="text" name="icon" value="star" placeholder="star / crown / https://..."></label>'
						. '<label class="hxs-field"><span>Color</span><input type="color" name="color" value="#32ABE2"></label>'
						. '<label class="hxs-field"><span>Rarity</span><select name="rarity"><option value="common">common</option><option value="rare">rare</option><option value="epic">epic</option><option value="legendary">legendary</option></select></label>'
						. '<label class="hxs-field"><span>Rule</span><select name="rule_type"><option value="manual">manual</option><option value="edits">edits</option><option value="created_pages">created_pages</option><option value="board_posts">board_posts</option><option value="account_days">account_days</option><option value="avatar_set">avatar_set</option></select></label>'
						. '<label class="hxs-field"><span>Threshold</span><input type="number" name="rule_threshold" min="0" value="0"></label>'
						. '<label class="hxs-field"><span>Sort</span><input type="number" name="sort" value="100"></label>'
					. '</div>'
					. '<label class="hxs-field"><span>Description</span><input type="text" name="desc" required></label>'
					. '<div class="hxs-form-actions"><button type="submit" class="hxs-btn hxs-btn-primary">' . htmlspecialchars( $this->msg( 'henxsocial-save' )->text() ) . '</button></div>'
				. '</form>'
				. '<form method="post" class="hxs-card hxs-form">'
					. '<input type="hidden" name="wpEditToken" value="' . $token . '">'
					. '<h3 class="hxs-card-title">' . htmlspecialchars( $this->msg( 'henxsocial-admin-grant-title' )->text() ) . '</h3>'
					. '<label class="hxs-field"><span>Username</span><input type="text" name="target_user" required></label>'
					. '<label class="hxs-field"><span>Badge</span><select name="badge_code">' . $badgeOptions . '</select></label>'
					. '<label class="hxs-field"><span>Reason</span><input type="text" name="reason"></label>'
					. '<div class="hxs-form-actions">'
						. '<button type="submit" name="op" value="grant_user" class="hxs-btn hxs-btn-primary">Grant</button>'
						. '<button type="submit" name="op" value="revoke_user" class="hxs-btn hxs-btn-danger">Revoke</button>'
					. '</div>'
				. '</form>'
			. '</div>'
			. '<div class="hxs-card">'
				. '<h3 class="hxs-card-title">' . htmlspecialchars( $this->msg( 'henxsocial-admin-list-title', count( $badges ) )->text() ) . '</h3>'
				. '<div class="hxs-table-wrap"><table class="hxs-table"><thead><tr><th>Icon</th><th>Code</th><th>Badge</th><th>Rarity</th><th>Rule</th><th>Action</th></tr></thead><tbody>' . $tableRows . '</tbody></table></div>'
			. '</div>'
			. '<form method="post" class="hxs-card hxs-form">'
				. '<input type="hidden" name="wpEditToken" value="' . $token . '">'
				. '<h3 class="hxs-card-title">' . htmlspecialchars( $this->msg( 'henxsocial-admin-levels-title' )->text() ) . '</h3>'
				. '<p class="hxs-muted" style="margin:0 0 8px 0;font-size:13px;">' . htmlspecialchars( $this->msg( 'henxsocial-admin-levels-desc' )->text() ) . '</p>'
				. '<div class="hxs-form-grid">'
					. '<label class="hxs-field"><span>' . htmlspecialchars( $this->msg( 'henxsocial-admin-levels-step' )->text() ) . '</span>'
						. '<input type="number" name="level_step_increment" min="0" max="50000" value="' . (int)$levelCfg['step_increment'] . '"></label>'
				. '</div>'
				. '<div class="hxs-field">'
					. '<span>' . htmlspecialchars( $this->msg( 'henxsocial-admin-levels-tiers-label' )->text() ) . '</span>'
					. '<div class="hxs-links-editor" data-hxs-levels-editor>'
						. '<div class="hxs-links-editor-list" data-hxs-levels-list>' . $levelRowsHtml . '</div>'
						. '<div class="hxs-links-editor-bar">'
							. '<button type="button" class="hxs-btn hxs-btn-sm hxs-btn-ghost" data-hxs-level-add>' . htmlspecialchars( $this->msg( 'henxsocial-admin-levels-add' )->text() ) . '</button>'
						. '</div>'
					. '</div>'
				. '</div>'
				. '<div class="hxs-form-actions">'
					. '<button type="submit" name="op" value="reset_levels" class="hxs-btn hxs-btn-ghost">' . htmlspecialchars( $this->msg( 'henxsocial-admin-levels-reset' )->text() ) . '</button>'
					. '<button type="submit" name="op" value="save_levels" class="hxs-btn hxs-btn-primary">' . htmlspecialchars( $this->msg( 'henxsocial-save' )->text() ) . '</button>'
				. '</div>'
			. '</form>'
		. '</div>';

		$out->addHTML( $html );
	}
}
