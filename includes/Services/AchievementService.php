<?php

namespace HenXSocial\Services;

use MediaWiki\MediaWikiServices;
use MediaWiki\Status\Status;
use MediaWiki\Title\Title;
use MediaWiki\User\User;

/**
 * Community achievements / badges engine.
 * Supports built-in milestone rules, custom admin-created badges, manual grant/revoke,
 * SVG vector icons or custom image URLs, and Echo notifications.
 */
class AchievementService {

	/**
	 * Built-in achievement definitions seeded automatically when the table is empty.
	 */
	public const BUILTIN_BADGES = [
		[
			'code' => 'welcome_member',
			'name' => '初来乍到',
			'desc' => '注册并加入社区大家庭',
			'icon' => 'sparkles',
			'color' => '#32ABE2',
			'rarity' => 'common',
			'rule_type' => 'account_days',
			'rule_threshold' => 0,
			'sort' => 10,
		],
		[
			'code' => 'avatar_custom',
			'name' => '崭露头角',
			'desc' => '上传并换上专属自定义头像',
			'icon' => 'heart',
			'color' => '#EC4899',
			'rarity' => 'common',
			'rule_type' => 'avatar_set',
			'rule_threshold' => 1,
			'sort' => 20,
		],
		[
			'code' => 'edit_1',
			'name' => '初次落笔',
			'desc' => '完成在社区的第 1 次词条编辑',
			'icon' => 'feather',
			'color' => '#10B981',
			'rarity' => 'common',
			'rule_type' => 'edits',
			'rule_threshold' => 1,
			'sort' => 30,
		],
		[
			'code' => 'edit_10',
			'name' => '渐入佳境',
			'desc' => '累计完成 10 次词条编辑',
			'icon' => 'book',
			'color' => '#0EA5E9',
			'rarity' => 'common',
			'rule_type' => 'edits',
			'rule_threshold' => 10,
			'sort' => 40,
		],
		[
			'code' => 'edit_50',
			'name' => '勤勉编者',
			'desc' => '累计完成 50 次词条编辑',
			'icon' => 'flame',
			'color' => '#F59E0B',
			'rarity' => 'rare',
			'rule_type' => 'edits',
			'rule_threshold' => 50,
			'sort' => 50,
		],
		[
			'code' => 'edit_200',
			'name' => '中流砥柱',
			'desc' => '累计完成 200 次词条编辑',
			'icon' => 'trophy',
			'color' => '#8B5CF6',
			'rarity' => 'epic',
			'rule_type' => 'edits',
			'rule_threshold' => 200,
			'sort' => 60,
		],
		[
			'code' => 'edit_1000',
			'name' => '百科大师',
			'desc' => '累计完成 1000 次词条编辑，铸就社区丰碑',
			'icon' => 'crown',
			'color' => '#EAB308',
			'rarity' => 'legendary',
			'rule_type' => 'edits',
			'rule_threshold' => 1000,
			'sort' => 70,
		],
		[
			'code' => 'page_1',
			'name' => '开疆拓土',
			'desc' => '新建第 1 个社区页面',
			'icon' => 'compass',
			'color' => '#14B8A6',
			'rarity' => 'common',
			'rule_type' => 'created_pages',
			'rule_threshold' => 1,
			'sort' => 80,
		],
		[
			'code' => 'page_10',
			'name' => '词条建筑师',
			'desc' => '累计新建 10 个社区页面',
			'icon' => 'gem',
			'color' => '#6366F1',
			'rarity' => 'rare',
			'rule_type' => 'created_pages',
			'rule_threshold' => 10,
			'sort' => 90,
		],
		[
			'code' => 'board_1',
			'name' => '热心互动',
			'desc' => '在社区留言板发出第 1 条留言',
			'icon' => 'star',
			'color' => '#38BDF8',
			'rarity' => 'common',
			'rule_type' => 'board_posts',
			'rule_threshold' => 1,
			'sort' => 100,
		],
		[
			'code' => 'veteran_180',
			'name' => '半年同行',
			'desc' => '注册加入社区满 180 天',
			'icon' => 'shield',
			'color' => '#3B82F6',
			'rarity' => 'rare',
			'rule_type' => 'account_days',
			'rule_threshold' => 180,
			'sort' => 110,
		],
		[
			'code' => 'veteran_365',
			'name' => '周年守护',
			'desc' => '注册加入社区满 365 天',
			'icon' => 'bolt',
			'color' => '#F97316',
			'rarity' => 'epic',
			'rule_type' => 'account_days',
			'rule_threshold' => 365,
			'sort' => 120,
		],
	];

	/**
	 * Ensure default built-in badges exist in henx_social_badges.
	 */
	public function ensureBuiltInBadges(): void {
		$services = MediaWikiServices::getInstance();
		$dbr = $services->getConnectionProvider()->getReplicaDatabase();
		$count = (int)$dbr->newSelectQueryBuilder()
			->select( 'COUNT(*)' )
			->from( 'henx_social_badges' )
			->caller( __METHOD__ )
			->fetchField();

		if ( $count > 0 ) {
			return;
		}

		$dbw = $services->getConnectionProvider()->getPrimaryDatabase();
		$now = wfTimestampNow();
		foreach ( self::BUILTIN_BADGES as $b ) {
			$dbw->newInsertQueryBuilder()
				->insertInto( 'henx_social_badges' )
				->ignore()
				->row( [
					'hsbg_code' => $b['code'],
					'hsbg_name' => 'msg:henxsocial-builtin-badge-' . $b['code'] . '-name',
					'hsbg_desc' => 'msg:henxsocial-builtin-badge-' . $b['code'] . '-desc',
					'hsbg_icon' => $b['icon'],
					'hsbg_color' => $b['color'],
					'hsbg_rarity' => $b['rarity'],
					'hsbg_rule_type' => $b['rule_type'],
					'hsbg_rule_threshold' => $b['rule_threshold'],
					'hsbg_sort' => $b['sort'],
					'hsbg_created_at' => $now,
				] )
				->caller( __METHOD__ )
				->execute();
		}
	}

	/**
	 * Fetch all badge definitions ordered by sort ascending.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function getAllBadges(): array {
		$this->ensureBuiltInBadges();
		$dbr = MediaWikiServices::getInstance()->getConnectionProvider()->getReplicaDatabase();
		$rows = $dbr->newSelectQueryBuilder()
			->select( [
				'hsbg_id',
				'hsbg_code',
				'hsbg_name',
				'hsbg_desc',
				'hsbg_icon',
				'hsbg_color',
				'hsbg_rarity',
				'hsbg_rule_type',
				'hsbg_rule_threshold',
				'hsbg_sort',
			] )
			->from( 'henx_social_badges' )
			->orderBy( [ 'hsbg_sort', 'hsbg_id' ], 'ASC' )
			->caller( __METHOD__ )
			->fetchResultSet();

		$list = [];
		foreach ( $rows as $row ) {
			$list[] = [
				'id' => (int)$row->hsbg_id,
				'code' => (string)$row->hsbg_code,
				'name' => self::resolveLocalizedField( (string)$row->hsbg_name ),
				'desc' => self::resolveLocalizedField( (string)$row->hsbg_desc ),
				'icon' => (string)$row->hsbg_icon,
				'color' => (string)$row->hsbg_color,
				'rarity' => (string)$row->hsbg_rarity,
				'rule_type' => (string)$row->hsbg_rule_type,
				'rule_threshold' => (int)$row->hsbg_rule_threshold,
				'sort' => (int)$row->hsbg_sort,
			];
		}
		return $list;
	}

	/**
	 * Resolve optional 'msg:<i18n-key>' fields into localized text while keeping custom admin text intact.
	 */
	public static function resolveLocalizedField( string $value ): string {
		if ( str_starts_with( $value, 'msg:' ) ) {
			$key = substr( $value, 4 );
			$msg = wfMessage( $key );
			if ( $msg->exists() ) {
				return $msg->text();
			}
		}
		return $value;
	}

	/**
	 * Return map of badge_code => ['awarded_at', 'granted_by', 'reason'] for a user.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public function getUserUnlockedMap( int $userId ): array {
		if ( $userId <= 0 ) {
			return [];
		}
		$dbr = MediaWikiServices::getInstance()->getConnectionProvider()->getReplicaDatabase();
		$rows = $dbr->newSelectQueryBuilder()
			->select( [ 'hsub_badge_code', 'hsub_granted_by', 'hsub_reason', 'hsub_awarded_at' ] )
			->from( 'henx_social_user_badges' )
			->where( [ 'hsub_user_id' => $userId ] )
			->caller( __METHOD__ )
			->fetchResultSet();

		$map = [];
		foreach ( $rows as $row ) {
			$map[(string)$row->hsub_badge_code] = [
				'granted_by' => (int)$row->hsub_granted_by,
				'reason' => (string)$row->hsub_reason,
				'awarded_at' => (string)$row->hsub_awarded_at,
			];
		}
		return $map;
	}

	/**
	 * Get full achievement list annotated with unlocked status, progress, and pinned state for a user.
	 */
	public function getUserAchievementsView( User $user ): array {
		$userId = $user->getId();
		$badges = $this->getAllBadges();
		$unlockedMap = $this->getUserUnlockedMap( $userId );
		$profile = ( new ProfileService() )->getProfile( $userId );
		$pinnedSet = array_flip( $profile['pinned_badges'] );

		$metrics = $this->collectUserMetrics( $user, $profile );
		$items = [];
		foreach ( $badges as $b ) {
			$code = $b['code'];
			$isUnlocked = isset( $unlockedMap[$code] );
			$currentVal = $this->resolveMetricValue( $b['rule_type'], $metrics );
			$threshold = max( 1, $b['rule_threshold'] );
			$progress = $isUnlocked ? 100 : ( $b['rule_type'] === 'manual' ? 0 : min( 99, (int)floor( $currentVal * 100 / $threshold ) ) );

			$items[] = array_merge( $b, [
				'unlocked' => $isUnlocked,
				'pinned' => isset( $pinnedSet[$code] ),
				'awarded_at' => $isUnlocked ? $this->formatDate( $unlockedMap[$code]['awarded_at'] ) : '',
				'reason' => $isUnlocked ? $unlockedMap[$code]['reason'] : '',
				'current_value' => $currentVal,
				'progress' => $progress,
				'icon_html' => self::renderBadgeIconHtml( $b['icon'], $b['color'] ),
			] );
		}

		return [
			'unlocked_count' => count( $unlockedMap ),
			'total_count' => count( $badges ),
			'pinned_codes' => $profile['pinned_badges'],
			'items' => $items,
		];
	}

	/**
	 * Evaluate all automatic achievement rules for a user and grant any newly unlocked badges.
	 *
	 * @return string[] Newly unlocked badge codes
	 */
	public function evaluateForUser( User $user ): array {
		$userId = $user->getId();
		if ( $userId <= 0 ) {
			return [];
		}

		$badges = $this->getAllBadges();
		$unlockedMap = $this->getUserUnlockedMap( $userId );
		$profile = ( new ProfileService() )->getProfile( $userId );
		$metrics = $this->collectUserMetrics( $user, $profile );
		$newlyUnlocked = [];

		foreach ( $badges as $b ) {
			if ( isset( $unlockedMap[$b['code']] ) || $b['rule_type'] === 'manual' ) {
				continue;
			}
			$val = $this->resolveMetricValue( $b['rule_type'], $metrics );
			if ( $val >= $b['rule_threshold'] ) {
				$status = $this->grantBadge( $user, $b['code'], 0, '' );
				if ( $status->isOK() ) {
					$newlyUnlocked[] = $b['code'];
				}
			}
		}

		return $newlyUnlocked;
	}

	/**
	 * Grant a badge to a user (system auto or manual admin grant).
	 */
	public function grantBadge( User $targetUser, string $badgeCode, int $grantedBy = 0, string $reason = '' ): Status {
		$userId = $targetUser->getId();
		if ( $userId <= 0 ) {
			return Status::newFatal( 'henxsocial-user-not-found' );
		}

		$dbr = MediaWikiServices::getInstance()->getConnectionProvider()->getReplicaDatabase();
		$badgeRow = $dbr->newSelectQueryBuilder()
			->select( [ 'hsbg_code', 'hsbg_name' ] )
			->from( 'henx_social_badges' )
			->where( [ 'hsbg_code' => $badgeCode ] )
			->caller( __METHOD__ )
			->fetchRow();
		if ( !$badgeRow ) {
			return Status::newFatal( 'henxsocial-error-badge-not-found', $badgeCode );
		}

		$dbw = MediaWikiServices::getInstance()->getConnectionProvider()->getPrimaryDatabase();
		$dbw->newInsertQueryBuilder()
			->insertInto( 'henx_social_user_badges' )
			->ignore()
			->row( [
				'hsub_user_id' => $userId,
				'hsub_badge_code' => $badgeCode,
				'hsub_granted_by' => $grantedBy,
				'hsub_reason' => mb_substr( trim( $reason ), 0, 200, 'UTF-8' ),
				'hsub_awarded_at' => wfTimestampNow(),
			] )
			->caller( __METHOD__ )
			->execute();

		if ( $dbw->affectedRows() > 0 ) {
			$this->notifyEchoAchievement(
				$targetUser,
				self::resolveLocalizedField( (string)$badgeRow->hsbg_name ),
				$badgeCode
			);
		}

		return Status::newGood();
	}

	/**
	 * Revoke a badge from a user.
	 */
	public function revokeBadge( int $userId, string $badgeCode ): Status {
		$dbw = MediaWikiServices::getInstance()->getConnectionProvider()->getPrimaryDatabase();
		$dbw->newDeleteQueryBuilder()
			->deleteFrom( 'henx_social_user_badges' )
			->where( [ 'hsub_user_id' => $userId, 'hsub_badge_code' => $badgeCode ] )
			->caller( __METHOD__ )
			->execute();

		// Also remove from pinned badges if pinned
		$profileService = new ProfileService();
		$profile = $profileService->getProfile( $userId );
		if ( in_array( $badgeCode, $profile['pinned_badges'], true ) ) {
			$remaining = array_values( array_filter( $profile['pinned_badges'], static fn ( $c ) => $c !== $badgeCode ) );
			$profileService->setPinnedBadges( $userId, $remaining );
		}

		return Status::newGood();
	}

	/**
	 * Create or update a badge definition (for Special:HenXSocialBadges).
	 */
	public function saveBadgeDefinition( array $data ): Status {
		$code = strtolower( preg_replace( '/[^a-zA-Z0-9_\-]/', '', trim( (string)( $data['code'] ?? '' ) ) ) );
		$name = mb_substr( trim( (string)( $data['name'] ?? '' ) ), 0, 60, 'UTF-8' );
		$desc = mb_substr( trim( (string)( $data['desc'] ?? '' ) ), 0, 240, 'UTF-8' );
		$icon = self::sanitizeIconValue( (string)( $data['icon'] ?? 'star' ) );
		$color = trim( (string)( $data['color'] ?? '#32ABE2' ) );
		if ( !preg_match( '/^#[0-9a-fA-F]{6}$/', $color ) ) {
			$color = '#32ABE2';
		}
		$rarity = (string)( $data['rarity'] ?? 'common' );
		if ( !in_array( $rarity, [ 'common', 'rare', 'epic', 'legendary' ], true ) ) {
			$rarity = 'common';
		}
		$ruleType = (string)( $data['rule_type'] ?? 'manual' );
		if ( !in_array( $ruleType, [ 'manual', 'edits', 'created_pages', 'board_posts', 'account_days', 'avatar_set' ], true ) ) {
			$ruleType = 'manual';
		}
		$threshold = max( 0, (int)( $data['rule_threshold'] ?? 0 ) );
		$sort = (int)( $data['sort'] ?? 100 );

		if ( $code === '' || $name === '' ) {
			return Status::newFatal( 'henxsocial-error-badge-required' );
		}

		$dbw = MediaWikiServices::getInstance()->getConnectionProvider()->getPrimaryDatabase();
		$dbw->newInsertQueryBuilder()
			->insertInto( 'henx_social_badges' )
			->row( [
				'hsbg_code' => $code,
				'hsbg_name' => $name,
				'hsbg_desc' => $desc,
				'hsbg_icon' => $icon !== '' ? $icon : 'star',
				'hsbg_color' => $color,
				'hsbg_rarity' => $rarity,
				'hsbg_rule_type' => $ruleType,
				'hsbg_rule_threshold' => $threshold,
				'hsbg_sort' => $sort,
				'hsbg_created_at' => wfTimestampNow(),
			] )
			->onDuplicateKeyUpdate()
			->uniqueIndexFields( [ 'hsbg_code' ] )
			->set( [
				'hsbg_name' => $name,
				'hsbg_desc' => $desc,
				'hsbg_icon' => $icon !== '' ? $icon : 'star',
				'hsbg_color' => $color,
				'hsbg_rarity' => $rarity,
				'hsbg_rule_type' => $ruleType,
				'hsbg_rule_threshold' => $threshold,
				'hsbg_sort' => $sort,
			] )
			->caller( __METHOD__ )
			->execute();

		return Status::newGood( [ 'code' => $code ] );
	}

	/**
	 * Delete a badge definition and all user assignments for it.
	 */
	public function deleteBadgeDefinition( string $code ): Status {
		$dbw = MediaWikiServices::getInstance()->getConnectionProvider()->getPrimaryDatabase();
		$dbw->newDeleteQueryBuilder()
			->deleteFrom( 'henx_social_badges' )
			->where( [ 'hsbg_code' => $code ] )
			->caller( __METHOD__ )
			->execute();
		$dbw->newDeleteQueryBuilder()
			->deleteFrom( 'henx_social_user_badges' )
			->where( [ 'hsub_badge_code' => $code ] )
			->caller( __METHOD__ )
			->execute();
		return Status::newGood();
	}

	/**
	 * Strictly validate badge icon as a built-in SVG key, safe http(s) URL, or single-slash local path.
	 */
	public static function sanitizeIconValue( string $icon ): string {
		$icon = mb_substr( trim( preg_replace( '/[\x00-\x1F\x7F]+/', '', $icon ) ?? '' ), 0, 255, 'UTF-8' );
		if ( $icon === '' ) {
			return 'star';
		}
		$builtinKeys = [ 'star', 'feather', 'flame', 'crown', 'shield', 'sparkles', 'compass', 'book', 'heart', 'trophy', 'bolt', 'gem' ];
		if ( in_array( $icon, $builtinKeys, true ) ) {
			return $icon;
		}
		if ( ProfileService::isHttpUrl( $icon ) ) {
			return $icon;
		}
		if ( preg_match( '/^\/(?!\/)[a-zA-Z0-9._\/\-]+$/', $icon ) && !str_contains( $icon, '..' ) ) {
			return $icon;
		}
		return 'star';
	}

	/**
	 * Render crisp built-in SVG icon or image tag for a badge.
	 */
	public static function renderBadgeIconHtml( string $icon, string $color = '#32ABE2' ): string {
		$icon = self::sanitizeIconValue( $icon );
		if ( ProfileService::isHttpUrl( $icon ) || str_starts_with( $icon, '/' ) ) {
			$safeSrc = htmlspecialchars( $icon, ENT_QUOTES );
			return "<img src=\"{$safeSrc}\" alt=\"\" class=\"hxs-badge-img\" loading=\"lazy\">";
		}

		$paths = [
			'star' => '<polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>',
			'feather' => '<path d="M20.24 12.24a6 6 0 0 0-8.49-8.49L5 10.5V19h8.5z"/><line x1="16" y1="8" x2="2" y2="22"/><line x1="17.5" y1="15" x2="9" y2="15"/>',
			'flame' => '<path d="M12 2c1 4-2 6-2 10a4 4 0 0 0 8 0c0-3-2-5-2-8 2 1 5 4 5 9a9 9 0 1 1-18 0c0-4 3-8 6-10 0 2 1 3 3-1z"/>',
			'crown' => '<path d="M2 18h20l-2-11-5 4-3-6-3 6-5-4-2 11z"/><line x1="2" y1="21" x2="22" y2="21"/>',
			'shield' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
			'sparkles' => '<path d="M12 3l1.8 4.8L18.5 9.5l-4.7 1.7L12 16l-1.8-4.8L5.5 9.5l4.7-1.7L12 3z"/><path d="M19 15l.9 2.1L22 18l-2.1.9L19 21l-.9-2.1L16 18l2.1-.9L19 15z"/>',
			'compass' => '<circle cx="12" cy="12" r="10"/><polygon points="16.24 7.76 14.12 14.12 7.76 16.24 9.88 9.88 16.24 7.76"/>',
			'book' => '<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/>',
			'heart' => '<path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/>',
			'trophy' => '<path d="M6 9H4.5a2.5 2.5 0 0 1 0-5H6"/><path d="M18 9h1.5a2.5 2.5 0 0 0 0-5H18"/><path d="M4 22h16"/><path d="M10 14.66V17c0 .55-.47.98-.97 1.21C7.85 18.75 7 20.24 7 22"/><path d="M14 14.66V17c0 .55.47.98.97 1.21C16.15 18.75 17 20.24 17 22"/><path d="M18 2H6v7a6 6 0 0 0 12 0V2Z"/>',
			'bolt' => '<polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/>',
			'gem' => '<polygon points="6 3 18 3 22 9 12 22 2 9 6 3"/>',
		];

		$body = $paths[$icon] ?? $paths['star'];
		$safeColor = preg_match( '/^#[0-9a-fA-F]{6}$/', $color ) ? $color : '#32ABE2';
		return "<svg class=\"hxs-badge-svg\" viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"{$safeColor}\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\">{$body}</svg>";
	}

	private function collectUserMetrics( User $user, array $profile ): array {
		$contrib = ( new ContributionService() )->getSummary( $user );
		$boardPosts = ( new BoardService() )->getPostCountByAuthor( $user->getId() );
		return [
			'edits' => $contrib['total_edits'],
			'created_pages' => $contrib['created_pages'],
			'account_days' => $contrib['joined_days'],
			'board_posts' => $boardPosts,
			'avatar_set' => $profile['avatar_file'] !== '' ? 1 : 0,
		];
	}

	private function resolveMetricValue( string $ruleType, array $metrics ): int {
		return (int)( $metrics[$ruleType] ?? 0 );
	}

	private function formatDate( string $mwTs ): string {
		$unix = (int)wfTimestamp( TS_UNIX, $mwTs );
		return $unix > 0 ? date( 'Y-m-d', $unix ) : '';
	}

	private function notifyEchoAchievement( User $targetUser, string $badgeName, string $badgeCode ): void {
		$eventClass = class_exists( '\\MediaWiki\\Extension\\Notifications\\Model\\Event' )
			? '\\MediaWiki\\Extension\\Notifications\\Model\\Event'
			: ( class_exists( '\\EchoEvent' ) ? '\\EchoEvent' : null );
		if ( !$eventClass ) {
			return;
		}
		try {
			$eventClass::create( [
				'type' => 'henxsocial-achievement',
				'title' => Title::makeTitle( NS_USER, $targetUser->getName() ),
				'extra' => [
					'recipient-id' => $targetUser->getId(),
					'badge-name' => $badgeName,
					'badge-code' => $badgeCode,
				],
			] );
		} catch ( \Throwable $e ) {
			// Ignore Echo errors
		}
	}
}
