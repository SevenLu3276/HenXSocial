<?php

namespace HenXSocial\Services;

use MediaWiki\CommentStore\CommentStoreComment;
use MediaWiki\Content\ContentHandler;
use MediaWiki\MediaWikiServices;
use MediaWiki\Revision\SlotRecord;
use MediaWiki\Status\Status;
use MediaWiki\Title\Title;
use MediaWiki\User\User;

/**
 * Computes real-time & cached contribution analytics directly from MediaWiki's
 * revision/actor tables: summary stats, EXP/Level progression, 365-day heatmap,
 * recent edits, and community leaderboards.
 */
class ContributionService {

	private const CACHE_TTL = 180;
	private const LEVEL_CONFIG_PAGE = 'HenXSocial-levels.json';
	private static ?array $levelConfigMemo = null;

	/**
	 * Summary stats & EXP/Level for a user.
	 *
	 * @return array<string,mixed>
	 */
	public function getSummary( User $user ): array {
		$userId = $user->getId();
		if ( $userId <= 0 ) {
			return $this->emptySummary();
		}

		$services = MediaWikiServices::getInstance();
		$cache = $services->getMainWANObjectCache();
		$key = $cache->makeKey( 'henxsocial', 'contrib-summary', 'v2', $userId );

		$base = $cache->getWithSetCallback(
			$key,
			self::CACHE_TTL,
			function () use ( $user, $userId, $services ) {
				$dbr = $services->getConnectionProvider()->getReplicaDatabase();
				$actorId = $user->getActorId();

				$totalEdits = (int)$user->getEditCount();
				$createdPages = 0;
				$edits30d = 0;

				if ( $actorId > 0 ) {
					$createdPages = (int)$dbr->newSelectQueryBuilder()
						->select( 'COUNT(*)' )
						->from( 'revision' )
						->where( [
							'rev_actor' => $actorId,
							'rev_parent_id' => 0,
						] )
						->caller( __METHOD__ )
						->fetchField();

					$ts30 = $dbr->timestamp( time() - 30 * 86400 );
					$edits30d = (int)$dbr->newSelectQueryBuilder()
						->select( 'COUNT(*)' )
						->from( 'revision' )
						->where( [
							'rev_actor' => $actorId,
							$dbr->expr( 'rev_timestamp', '>=', $ts30 ),
						] )
						->caller( __METHOD__ )
						->fetchField();
				}

				$badgeCount = (int)$dbr->newSelectQueryBuilder()
					->select( 'COUNT(*)' )
					->from( 'henx_social_user_badges' )
					->where( [ 'hsub_user_id' => $userId ] )
					->caller( __METHOD__ )
					->fetchField();

				$regTs = $user->getRegistration();
				$regUnix = $regTs ? (int)wfTimestamp( TS_UNIX, $regTs ) : 0;
				$joinedDays = $regUnix > 0 ? max( 1, (int)floor( ( time() - $regUnix ) / 86400 ) ) : 0;
				$joinedDate = $regUnix > 0 ? date( 'Y-m-d', $regUnix ) : '—';

				$exp = $totalEdits * 10 + $createdPages * 40 + $badgeCount * 50;

				return [
					'total_edits' => $totalEdits,
					'created_pages' => $createdPages,
					'edits_30d' => $edits30d,
					'badge_count' => $badgeCount,
					'joined_days' => $joinedDays,
					'joined_date' => $joinedDate,
					'exp' => $exp,
				];
			}
		);

		$levelInfo = self::calculateLevel( (int)( $base['exp'] ?? 0 ) );
		$base['level'] = $levelInfo['level'];
		$base['level_title'] = $levelInfo['title'];
		$base['level_tier'] = $levelInfo['tier'];
		$base['level_progress'] = $levelInfo['progress'];
		$base['next_level_exp'] = $levelInfo['next_exp'];
		return $base;
	}

	/**
	 * 365-day daily edit counts map: ['YYYY-MM-DD' => int].
	 *
	 * @return array<string,int>
	 */
	public function getHeatmap( User $user ): array {
		$userId = $user->getId();
		$actorId = $user->getActorId();
		if ( $userId <= 0 || $actorId <= 0 ) {
			return [];
		}

		$services = MediaWikiServices::getInstance();
		$cache = $services->getMainWANObjectCache();
		$key = $cache->makeKey( 'henxsocial', 'contrib-heatmap', 'v1', $userId );

		return $cache->getWithSetCallback(
			$key,
			self::CACHE_TTL * 2,
			static function () use ( $actorId, $services ) {
				$dbr = $services->getConnectionProvider()->getReplicaDatabase();
				$since = $dbr->timestamp( time() - 365 * 86400 );

				$rows = $dbr->newSelectQueryBuilder()
					->select( 'rev_timestamp' )
					->from( 'revision' )
					->where( [
						'rev_actor' => $actorId,
						$dbr->expr( 'rev_timestamp', '>=', $since ),
					] )
					->caller( __METHOD__ )
					->fetchResultSet();

				$map = [];
				foreach ( $rows as $row ) {
					$ts = (string)$row->rev_timestamp;
					if ( strlen( $ts ) >= 8 ) {
						$day = substr( $ts, 0, 4 ) . '-' . substr( $ts, 4, 2 ) . '-' . substr( $ts, 6, 2 );
						$map[$day] = ( $map[$day] ?? 0 ) + 1;
					}
				}
				return $map;
			}
		);
	}

	/**
	 * Fetch recent public edits by this user.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function getRecentEdits( User $user, int $limit = 15 ): array {
		$actorId = $user->getActorId();
		if ( $actorId <= 0 ) {
			return [];
		}

		$limit = max( 1, min( 50, $limit ) );
		$services = MediaWikiServices::getInstance();
		$dbr = $services->getConnectionProvider()->getReplicaDatabase();

		$rows = $dbr->newSelectQueryBuilder()
			->select( [
				'rev_id',
				'rev_timestamp',
				'rev_len',
				'rev_parent_id',
				'rev_deleted',
				'page_namespace',
				'page_title',
				'comment_text',
			] )
			->from( 'revision' )
			->join( 'page', null, 'page_id = rev_page' )
			->leftJoin( 'comment', null, 'comment_id = rev_comment_id' )
			->where( [ 'rev_actor' => $actorId ] )
			->orderBy( 'rev_timestamp', 'DESC' )
			->limit( $limit )
			->caller( __METHOD__ )
			->fetchResultSet();

		$items = [];
		foreach ( $rows as $row ) {
			$deleted = (int)$row->rev_deleted;
			if ( ( $deleted & 1 ) !== 0 ) {
				continue;
			}
			$title = Title::makeTitle( (int)$row->page_namespace, (string)$row->page_title );
			$unix = (int)wfTimestamp( TS_UNIX, (string)$row->rev_timestamp );
			$items[] = [
				'rev_id' => (int)$row->rev_id,
				'title' => $title->getPrefixedText(),
				'url' => $title->getLocalURL(),
				'diff_url' => $title->getLocalURL( [ 'diff' => 'prev', 'oldid' => (int)$row->rev_id ] ),
				'is_new' => (int)$row->rev_parent_id === 0,
				'comment' => ( ( $deleted & 2 ) === 0 ) ? (string)( $row->comment_text ?? '' ) : '',
				'timestamp' => $unix > 0 ? date( 'Y-m-d H:i', $unix ) : '',
			];
		}

		return $items;
	}

	/**
	 * Community leaderboard for all / level / 30d / 7d / badges.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function getLeaderboard( string $period = 'all', int $limit = 30 ): array {
		$period = in_array( $period, [ 'all', 'level', '30d', '7d', 'badges' ], true ) ? $period : 'all';
		$limit = max( 1, min( 100, $limit ) );
		$services = MediaWikiServices::getInstance();
		$cache = $services->getMainWANObjectCache();
		$key = $cache->makeKey( 'henxsocial', 'leaderboard', 'v3', $period, $limit );
		$fetchLimit = $period === 'level' ? min( 200, max( 80, $limit * 3 ) ) : min( 120, $limit + 10 );

		$rows = $cache->getWithSetCallback(
			$key,
			300,
			function () use ( $period, $limit, $fetchLimit, $services ) {
				$dbr = $services->getConnectionProvider()->getReplicaDatabase();
				$avatarService = new AvatarService();
				$profileService = new ProfileService();
				$userFactory = $services->getUserFactory();
				$rowsData = [];

				if ( $period === 'all' || $period === 'level' ) {
					$res = $dbr->newSelectQueryBuilder()
						->select( [ 'user_id', 'user_name', 'user_editcount' ] )
						->from( 'user' )
						->where( $dbr->expr( 'user_editcount', '>', 0 ) )
						->orderBy( 'user_editcount', 'DESC' )
						->limit( $fetchLimit )
						->caller( __METHOD__ )
						->fetchResultSet();

					foreach ( $res as $r ) {
						$rowsData[] = [
							'user_id' => (int)$r->user_id,
							'user_name' => (string)$r->user_name,
							'score' => (int)$r->user_editcount,
							'edits' => (int)$r->user_editcount,
						];
					}
				} elseif ( $period === '30d' || $period === '7d' ) {
					$days = $period === '7d' ? 7 : 30;
					$since = $dbr->timestamp( time() - $days * 86400 );
					$res = $dbr->newSelectQueryBuilder()
						->select( [
							'actor_user',
							'actor_name',
							'edit_cnt' => 'COUNT(*)',
						] )
						->from( 'revision' )
						->join( 'actor', null, 'actor_id = rev_actor' )
						->where( [
							$dbr->expr( 'actor_user', '!=', null ),
							$dbr->expr( 'rev_timestamp', '>=', $since ),
						] )
						->groupBy( [ 'actor_user', 'actor_name' ] )
						->orderBy( 'edit_cnt', 'DESC' )
						->limit( $limit )
						->caller( __METHOD__ )
						->fetchResultSet();

					foreach ( $res as $r ) {
						$rowsData[] = [
							'user_id' => (int)$r->actor_user,
							'user_name' => (string)$r->actor_name,
							'score' => (int)$r->edit_cnt,
							'edits' => (int)$r->edit_cnt,
						];
					}
				} else {
					$res = $dbr->newSelectQueryBuilder()
						->select( [
							'hsub_user_id',
							'user_name',
							'user_editcount',
							'badge_cnt' => 'COUNT(*)',
						] )
						->from( 'henx_social_user_badges' )
						->join( 'user', null, 'user_id = hsub_user_id' )
						->groupBy( [ 'hsub_user_id', 'user_name', 'user_editcount' ] )
						->orderBy( [ 'badge_cnt', 'user_editcount' ], 'DESC' )
						->limit( $limit )
						->caller( __METHOD__ )
						->fetchResultSet();

					foreach ( $res as $r ) {
						$rowsData[] = [
							'user_id' => (int)$r->hsub_user_id,
							'user_name' => (string)$r->user_name,
							'score' => (int)$r->badge_cnt,
							'edits' => (int)$r->user_editcount,
							'badges' => (int)$r->badge_cnt,
						];
					}
				}

				$list = [];
				$rank = 1;
				foreach ( $rowsData as $item ) {
					if ( $period !== 'level' && count( $list ) >= $limit ) {
						break;
					}
					$uid = $item['user_id'];
					$uName = $item['user_name'];
					$uObj = $userFactory->newFromId( $uid );
					if ( !$uObj->isRegistered() || $uObj->isSystemUser() ) {
						continue;
					}
					$prof = $profileService->getProfile( $uid );
					$summary = $this->getSummary( $uObj );
					$badgeCnt = $item['badges'] ?? (int)$summary['badge_count'];
					$exp = (int)$summary['exp'];
					$lv = self::calculateLevel( $exp );

					$list[] = [
						'rank' => $rank++,
						'user_id' => $uid,
						'user_name' => $uName,
						'display_name' => $prof['nickname'] !== '' ? $prof['nickname'] : $uName,
						'title' => $prof['title'],
						'avatar' => $avatarService->getAvatarUrl( $uid, 's', $uName ),
						'url' => Title::makeTitle( NS_USER, $uName )->getLocalURL(),
						'edits' => $item['edits'],
						'created_pages' => (int)$summary['created_pages'],
						'badges' => $badgeCnt,
						'exp' => $exp,
						'level' => $lv['level'],
						'level_title' => $lv['title'],
						'level_tier' => $lv['tier'],
					];
				}
				if ( $period === 'level' ) {
					usort( $list, static function ( array $a, array $b ): int {
						return ( $b['exp'] <=> $a['exp'] ) ?: ( $b['edits'] <=> $a['edits'] );
					} );
					$list = array_slice( $list, 0, $limit );
					foreach ( $list as $i => &$rowItem ) {
						$rowItem['rank'] = $i + 1;
					}
					unset( $rowItem );
				}
				return $list;
			}
		);

		foreach ( $rows as &$row ) {
			if ( isset( $row['exp'] ) ) {
				$lv = self::calculateLevel( (int)$row['exp'] );
				$row['level'] = $lv['level'];
				$row['level_title'] = $lv['title'];
				$row['level_tier'] = $lv['tier'];
			}
		}
		unset( $row );
		return $rows;
	}

	/**
	 * Built-in localized 100-level titles map (minLevel => title).
	 *
	 * @return array<int,string>
	 */
	public static function getBuiltinLevelTitles(): array {
		$keys = [ 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 25, 50, 75, 100 ];
		$out = [];
		foreach ( $keys as $lv ) {
			$out[$lv] = wfMessage( "henxsocial-level-title-{$lv}" )->text();
		}
		return $out;
	}

	/**
	 * Load effective level progression config.
	 * Priority: 1) On-wiki MediaWiki:HenXSocial-levels.json (Special:HenXSocialBadges)
	 *           2) LocalSettings.php ($wgHenXSocialLevelTitles / $wgHenXSocialLevelStepIncrement)
	 *           3) Built-in localized 100-level defaults.
	 *
	 * @return array{step_increment:int,titles:array<int,string>,source:string}
	 */
	public static function getLevelConfig(): array {
		if ( self::$levelConfigMemo !== null ) {
			return self::$levelConfigMemo;
		}

		$services = MediaWikiServices::getInstance();
		$cache = $services->getMainWANObjectCache();
		$key = $cache->makeKey( 'henxsocial', 'level-config', 'v1' );

		$cfg = $cache->getWithSetCallback(
			$key,
			600,
			static function () use ( $services ) {
				$mwConfig = $services->getMainConfig();
				$defaultStep = $mwConfig->has( 'HenXSocialLevelStepIncrement' )
					? max( 0, min( 50000, (int)$mwConfig->get( 'HenXSocialLevelStepIncrement' ) ) )
					: 300;
				$lsTitles = $mwConfig->has( 'HenXSocialLevelTitles' )
					? self::sanitizeLevelTitlesMap( $mwConfig->get( 'HenXSocialLevelTitles' ) )
					: [];

				$title = Title::makeTitleSafe( NS_MEDIAWIKI, self::LEVEL_CONFIG_PAGE );
				if ( $title ) {
					$wikiPage = $services->getWikiPageFactory()->newFromTitle( $title );
					if ( $wikiPage->exists() ) {
						$content = $wikiPage->getContent();
						if ( $content && method_exists( $content, 'getText' ) ) {
							$decoded = json_decode( (string)$content->getText(), true );
							if ( is_array( $decoded ) && empty( $decoded['reset'] ) ) {
								$step = isset( $decoded['step_increment'] )
									? max( 0, min( 50000, (int)$decoded['step_increment'] ) )
									: $defaultStep;
								$wikiTitles = self::sanitizeLevelTitlesMap( $decoded['titles'] ?? [] );
								if ( $wikiTitles ) {
									return [
										'step_increment' => $step,
										'titles' => $wikiTitles,
										'source' => 'wiki',
									];
								}
							}
						}
					}
				}

				if ( $lsTitles ) {
					return [
						'step_increment' => $defaultStep,
						'titles' => $lsTitles,
						'source' => 'config',
					];
				}

				return [
					'step_increment' => $defaultStep,
					'titles' => [],
					'source' => 'builtin',
				];
			}
		);

		// Hydrate localized built-in titles dynamically per viewer language when source is builtin
		if ( $cfg['source'] === 'builtin' || empty( $cfg['titles'] ) ) {
			$cfg['titles'] = self::getBuiltinLevelTitles();
		}

		self::$levelConfigMemo = $cfg;
		return $cfg;
	}

	/**
	 * Persist admin-configured level curve & titles into MediaWiki:HenXSocial-levels.json.
	 */
	public static function saveLevelConfig( User $actor, int $stepIncrement, array $rawTitles ): Status {
		$step = max( 0, min( 50000, $stepIncrement ) );
		$titles = self::sanitizeLevelTitlesMap( $rawTitles );
		if ( !$titles ) {
			return Status::newFatal( 'henxsocial-admin-levels-empty' );
		}

		$payload = json_encode( [
			'step_increment' => $step,
			'titles' => $titles,
		], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );

		return self::writeLevelConfigPage( $actor, (string)$payload, 'Updated HenXSocial level configuration' );
	}

	/**
	 * Reset on-wiki level config back to built-in / LocalSettings defaults.
	 */
	public static function resetLevelConfig( User $actor ): Status {
		$payload = json_encode( [ 'reset' => true ], JSON_UNESCAPED_UNICODE );
		return self::writeLevelConfigPage( $actor, (string)$payload, 'Reset HenXSocial level configuration to defaults' );
	}

	private static function writeLevelConfigPage( User $actor, string $json, string $summary ): Status {
		$services = MediaWikiServices::getInstance();
		$title = Title::makeTitleSafe( NS_MEDIAWIKI, self::LEVEL_CONFIG_PAGE );
		if ( !$title ) {
			return Status::newFatal( 'henxsocial-error-storage-write' );
		}
		try {
			$wikiPage = $services->getWikiPageFactory()->newFromTitle( $title );
			$updater = $wikiPage->newPageUpdater( $actor );
			$content = ContentHandler::makeContent( $json, $title );
			$updater->setContent( SlotRecord::MAIN, $content );
			$updater->saveRevision(
				CommentStoreComment::newUnsavedComment( $summary ),
				EDIT_INTERNAL | EDIT_MINOR
			);
			$status = $updater->getStatus();
			self::invalidateLevelConfigCache();
			return $status->isOK() ? Status::newGood() : Status::wrap( $status );
		} catch ( \Throwable $e ) {
			return Status::newFatal( 'rawmessage', $e->getMessage() );
		}
	}

	public static function invalidateLevelConfigCache(): void {
		self::$levelConfigMemo = null;
		$cache = MediaWikiServices::getInstance()->getMainWANObjectCache();
		$cache->delete( $cache->makeKey( 'henxsocial', 'level-config', 'v1' ) );
	}

	/**
	 * Sanitize [ minLevel => title ] map (strict anti-injection, sorted ascending by minLevel).
	 *
	 * @param mixed $raw
	 * @return array<int,string>
	 */
	private static function sanitizeLevelTitlesMap( $raw ): array {
		if ( !is_array( $raw ) ) {
			return [];
		}
		$out = [];
		foreach ( $raw as $minLv => $label ) {
			$lv = (int)$minLv;
			if ( $lv < 1 || $lv > 999 ) {
				continue;
			}
			$clean = preg_replace( '/[\x00-\x1F\x7F]|[\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', (string)$label ) ?? '';
			$clean = mb_substr( trim( $clean ), 0, 32, 'UTF-8' );
			if ( $clean !== '' ) {
				$out[$lv] = $clean;
			}
			if ( count( $out ) >= 50 ) {
				break;
			}
		}
		ksort( $out, SORT_NUMERIC );
		return $out;
	}

	public function invalidateUserCache( int $userId ): void {
		$cache = MediaWikiServices::getInstance()->getMainWANObjectCache();
		$cache->delete( $cache->makeKey( 'henxsocial', 'contrib-summary', 'v2', $userId ) );
		$cache->delete( $cache->makeKey( 'henxsocial', 'contrib-summary', 'v1', $userId ) );
		$cache->delete( $cache->makeKey( 'henxsocial', 'contrib-heatmap', 'v1', $userId ) );
	}

	/**
	 * Smooth nonlinear 100-level progression with 7 visual prestige tiers and custom title support.
	 *
	 * @return array{level:int,title:string,tier:int,progress:int,next_exp:int}
	 */
	public static function calculateLevel( int $exp ): array {
		$thresholds = [
			1 => 0,
			2 => 50,
			3 => 150,
			4 => 350,
			5 => 700,
			6 => 1200,
			7 => 2000,
			8 => 3500,
			9 => 6000,
			10 => 10000,
		];

		$level = 1;
		$curMin = 0;
		$nextExp = 50;

		foreach ( $thresholds as $lv => $minExp ) {
			if ( $exp >= $minExp ) {
				$level = $lv;
				$curMin = $minExp;
			} else {
				$nextExp = $minExp;
				break;
			}
		}

		$lvlCfg = self::getLevelConfig();
		if ( $level === 10 ) {
			$stepInc = $lvlCfg['step_increment'];
			$curMin = 10000;
			$step = 5000;
			while ( $exp >= $curMin + $step && $level < 999 ) {
				$curMin += $step;
				$level++;
				$step += $stepInc;
			}
			$nextExp = $curMin + $step;
		}

		$span = max( 1, $nextExp - $curMin );
		$progress = min( 100, max( 0, (int)round( ( $exp - $curMin ) * 100 / $span ) ) );
		$tier = self::resolveLevelTier( $level );
		$title = self::resolveLevelTitle( $level, $lvlCfg['titles'] );

		return [
			'level' => $level,
			'title' => $title,
			'tier' => $tier,
			'progress' => $progress,
			'next_exp' => $nextExp,
		];
	}

	/**
	 * Map level to 1..7 prestige visual tier (Lv.1-4, 5-9, 10-24, 25-49, 50-74, 75-99, 100+).
	 */
	public static function resolveLevelTier( int $level ): int {
		if ( $level >= 100 ) {
			return 7;
		}
		if ( $level >= 75 ) {
			return 6;
		}
		if ( $level >= 50 ) {
			return 5;
		}
		if ( $level >= 25 ) {
			return 4;
		}
		if ( $level >= 10 ) {
			return 3;
		}
		if ( $level >= 5 ) {
			return 2;
		}
		return 1;
	}

	/**
	 * Resolve level title from active level config map (sorted descending by threshold).
	 *
	 * @param int $level
	 * @param array<int,string>|null $titlesMap
	 */
	public static function resolveLevelTitle( int $level, ?array $titlesMap = null ): string {
		$map = $titlesMap ?? self::getLevelConfig()['titles'];
		krsort( $map, SORT_NUMERIC );
		foreach ( $map as $minLv => $label ) {
			if ( $level >= $minLv ) {
				return $label;
			}
		}
		return wfMessage( 'henxsocial-level-title-1' )->text();
	}

	private function emptySummary(): array {
		return [
			'total_edits' => 0,
			'created_pages' => 0,
			'edits_30d' => 0,
			'badge_count' => 0,
			'joined_days' => 0,
			'joined_date' => '—',
			'exp' => 0,
			'level' => 1,
			'level_title' => self::resolveLevelTitle( 1 ),
			'level_tier' => 1,
			'level_progress' => 0,
			'next_level_exp' => 50,
		];
	}
}
