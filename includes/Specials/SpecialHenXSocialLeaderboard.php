<?php

namespace HenXSocial\Specials;

use HenXSocial\Services\ContributionService;
use MediaWiki\SpecialPage\SpecialPage;

/**
 * Special:HenXSocialLeaderboard (特殊:贡献排行榜)
 * Community leaderboard across All-Time, 30d, 7d, and Achievements.
 */
class SpecialHenXSocialLeaderboard extends SpecialPage {

	public function __construct() {
		parent::__construct( 'HenXSocialLeaderboard' );
	}

	protected function getGroupName(): string {
		return 'users';
	}

	public function execute( $subPage ): void {
		$this->setHeaders();
		$out = $this->getOutput();
		$req = $this->getRequest();
		$out->setPageTitleMsg( $this->msg( 'henxsocial-leaderboard-title' ) );
		$out->addModuleStyles( [ 'ext.henxsocial.styles' ] );

		$period = (string)$req->getVal( 'period', 'all' );
		if ( !in_array( $period, [ 'all', 'level', '30d', '7d', 'badges' ], true ) ) {
			$period = 'all';
		}

		$list = ( new ContributionService() )->getLeaderboard( $period, 50 );
		$baseUrl = $this->getPageTitle()->getLocalURL();

		$tabs = [
			'all' => $this->msg( 'henxsocial-leaderboard-period-all' )->text(),
			'level' => $this->msg( 'henxsocial-leaderboard-period-level' )->text(),
			'30d' => $this->msg( 'henxsocial-leaderboard-period-30d' )->text(),
			'7d' => $this->msg( 'henxsocial-leaderboard-period-7d' )->text(),
			'badges' => $this->msg( 'henxsocial-leaderboard-period-badges' )->text(),
		];

		$tabsHtml = '';
		foreach ( $tabs as $key => $label ) {
			$url = $baseUrl . ( str_contains( $baseUrl, '?' ) ? '&' : '?' ) . 'period=' . $key;
			$cls = 'hxs-tab-btn' . ( $period === $key ? ' is-active' : '' );
			$tabsHtml .= '<a class="' . $cls . '" href="' . htmlspecialchars( $url, ENT_QUOTES ) . '">' . htmlspecialchars( $label ) . '</a>';
		}

		$editsUnit = htmlspecialchars( $this->msg( 'henxsocial-leaderboard-edits-unit' )->text() );
		$pagesUnit = htmlspecialchars( $this->msg( 'henxsocial-leaderboard-pages-unit' )->text() );
		$badgesUnit = htmlspecialchars( $this->msg( 'henxsocial-leaderboard-badges-unit' )->text() );
		$rowsHtml = '';
		foreach ( $list as $item ) {
			$rank = (int)$item['rank'];
			$rankCls = $rank <= 3 ? " hxs-rank-top hxs-rank-{$rank}" : '';
			$titleSub = $item['title'] !== '' ? '<span class="hxs-pill hxs-pill-title">' . htmlspecialchars( $item['title'] ) . '</span>' : '';
			$rowsHtml .= '<a class="hxs-lb-row" href="' . htmlspecialchars( $item['url'], ENT_QUOTES ) . '">'
				. '<div class="hxs-lb-rank' . $rankCls . '">#' . $rank . '</div>'
				. '<img class="hxs-avatar-sm" src="' . htmlspecialchars( $item['avatar'], ENT_QUOTES ) . '" alt="" loading="lazy">'
				. '<div class="hxs-lb-user">'
					. '<div class="hxs-lb-name">' . htmlspecialchars( $item['display_name'] ) . $titleSub . '</div>'
					. '<div style="margin-top:3px;"><span class="hxs-pill hxs-pill-level hxs-pill-level-sm hxs-level-tier-' . (int)( $item['level_tier'] ?? 1 ) . '">Lv.' . (int)$item['level'] . ' · ' . htmlspecialchars( $item['level_title'] ) . '</span></div>'
				. '</div>'
				. '<div class="hxs-lb-stats">'
					. ( $period === 'level'
						? '<span><strong>' . number_format( (int)( $item['exp'] ?? 0 ) ) . '</strong> EXP</span>'
							. '<span><strong>' . (int)( $item['created_pages'] ?? 0 ) . '</strong> ' . $pagesUnit . '</span>'
							. '<span><strong>' . (int)$item['edits'] . '</strong> ' . $editsUnit . '</span>'
						: '<span><strong>' . (int)$item['edits'] . '</strong> ' . $editsUnit . '</span>'
							. '<span><strong>' . (int)$item['badges'] . '</strong> ' . $badgesUnit . '</span>'
					)
				. '</div>'
				. '</a>';
		}

		if ( $rowsHtml === '' ) {
			$rowsHtml = '<p class="hxs-muted" style="padding:24px;text-align:center;">' . htmlspecialchars( $this->msg( 'henxsocial-leaderboard-empty' )->text() ) . '</p>';
		}

		$html = '<div class="hxs-shell">'
			. '<nav class="hxs-tabs">' . $tabsHtml . '</nav>'
			. '<div class="hxs-card hxs-lb-list">' . $rowsHtml . '</div>'
		. '</div>';

		$out->addHTML( $html );
	}
}
