<?php

namespace HenXSocial\Specials;

use HenXSocial\Services\AchievementService;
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
			}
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

		$html = '<div class="hxs-shell">'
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
		. '</div>';

		$out->addHTML( $html );
	}
}
