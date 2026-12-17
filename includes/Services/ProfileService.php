<?php

namespace HenXSocial\Services;

use MediaWiki\CommentStore\CommentStoreComment;
use MediaWiki\Content\WikitextContent;
use MediaWiki\MediaWikiServices;
use MediaWiki\Parser\ParserOptions;
use MediaWiki\Revision\SlotRecord;
use MediaWiki\Status\Status;
use MediaWiki\Title\Title;
use MediaWiki\User\User;

/**
 * Manages structured user social profile data (bio, nickname, title, location,
 * cover banner preset, social links, pinned badges, board toggle & muted users).
 */
class ProfileService {

	/** Guard flag to prevent recursive User: page <-> hsp_bio sync loops */
	public static bool $syncingWikiPage = false;

	public const COVER_PRESETS = [
		'aurora' => [ 'msg' => 'henxsocial-cover-aurora', 'css' => 'linear-gradient(135deg, #32ABE2 0%, #2563EB 55%, #7C3AED 100%)' ],
		'ocean' => [ 'msg' => 'henxsocial-cover-ocean', 'css' => 'linear-gradient(135deg, #0EA5E9 0%, #0284C7 50%, #0F766E 100%)' ],
		'sunset' => [ 'msg' => 'henxsocial-cover-sunset', 'css' => 'linear-gradient(135deg, #F97316 0%, #EC4899 55%, #8B5CF6 100%)' ],
		'emerald' => [ 'msg' => 'henxsocial-cover-emerald', 'css' => 'linear-gradient(135deg, #10B981 0%, #059669 50%, #0D9488 100%)' ],
		'sakura' => [ 'msg' => 'henxsocial-cover-sakura', 'css' => 'linear-gradient(135deg, #F472B6 0%, #FB7185 50%, #FBBF24 100%)' ],
		'midnight' => [ 'msg' => 'henxsocial-cover-midnight', 'css' => 'linear-gradient(135deg, #1E293B 0%, #312E81 55%, #0F172A 100%)' ],
		'cyber' => [ 'msg' => 'henxsocial-cover-cyber', 'css' => 'linear-gradient(135deg, #06B6D4 0%, #3B82F6 45%, #A855F7 100%)' ],
	];

	private const CACHE_TTL = 300;

	/**
	 * Fetch structured profile for a user ID (returns clean defaults if row doesn't exist yet).
	 *
	 * @return array<string,mixed>
	 */
	public function getProfile( int $userId ): array {
		$defaults = [
			'user_id' => $userId,
			'nickname' => '',
			'title' => '',
			'bio' => '',
			'location' => '',
			'links' => [
				'website' => '',
				'bilibili' => '',
				'github' => '',
				'qq' => '',
			],
			'cover_preset' => 'aurora',
			'avatar_file' => '',
			'avatar_updated' => '',
			'pinned_badges' => [],
			'board_enabled' => true,
			'muted_users' => [],
			'updated_at' => '',
		];

		if ( $userId <= 0 ) {
			return $defaults;
		}

		$services = MediaWikiServices::getInstance();
		$cache = $services->getMainWANObjectCache();
		$key = $cache->makeKey( 'henxsocial', 'profile', 'v1', $userId );

		return $cache->getWithSetCallback(
			$key,
			self::CACHE_TTL,
			static function () use ( $userId, $defaults, $services ) {
				$dbr = $services->getConnectionProvider()->getReplicaDatabase();
				$row = $dbr->newSelectQueryBuilder()
					->select( [
						'hsp_nickname',
						'hsp_title',
						'hsp_bio',
						'hsp_location',
						'hsp_links_json',
						'hsp_cover_preset',
						'hsp_avatar_file',
						'hsp_avatar_updated',
						'hsp_pinned_badges',
						'hsp_board_enabled',
						'hsp_muted_users',
						'hsp_updated_at',
					] )
					->from( 'henx_social_profile' )
					->where( [ 'hsp_user_id' => $userId ] )
					->caller( __METHOD__ )
					->fetchRow();

				if ( !$row ) {
					return $defaults;
				}

				$links = json_decode( (string)( $row->hsp_links_json ?? '' ), true );
				if ( !is_array( $links ) ) {
					$links = [];
				}
				$pinned = json_decode( (string)( $row->hsp_pinned_badges ?? '' ), true );
				if ( !is_array( $pinned ) ) {
					$pinned = [];
				}
				$muted = json_decode( (string)( $row->hsp_muted_users ?? '' ), true );
				if ( !is_array( $muted ) ) {
					$muted = [];
				}

				$preset = (string)$row->hsp_cover_preset;
				if ( !str_starts_with( $preset, 'custom:' ) && !isset( self::COVER_PRESETS[$preset] ) ) {
					$preset = 'aurora';
				}

				return [
					'user_id' => $userId,
					'nickname' => (string)$row->hsp_nickname,
					'title' => (string)$row->hsp_title,
					'bio' => (string)( $row->hsp_bio ?? '' ),
					'location' => (string)$row->hsp_location,
					'links' => [
						'website' => (string)( $links['website'] ?? '' ),
						'bilibili' => (string)( $links['bilibili'] ?? '' ),
						'github' => (string)( $links['github'] ?? '' ),
						'qq' => (string)( $links['qq'] ?? '' ),
					],
					'cover_preset' => $preset,
					'avatar_file' => (string)$row->hsp_avatar_file,
					'avatar_updated' => (string)$row->hsp_avatar_updated,
					'pinned_badges' => array_values( array_unique( array_map( 'strval', $pinned ) ) ),
					'board_enabled' => (int)$row->hsp_board_enabled === 1,
					'muted_users' => array_values( array_unique( array_map( 'intval', $muted ) ) ),
					'updated_at' => (string)$row->hsp_updated_at,
				];
			}
		);
	}

	/**
	 * Update editable profile fields. Runs HenXSocialBeforeContentSave hook so external
	 * audit extensions (e.g. DoubaoAudit) can inspect and block inappropriate content.
	 */
	public function saveProfile( User $actor, int $targetUserId, array $input, bool $bypassHooks = false ): Status {
		if ( $targetUserId <= 0 ) {
			return Status::newFatal( 'henxsocial-user-not-found' );
		}

		$current = $this->getProfile( $targetUserId );

		$nickname = isset( $input['nickname'] )
			? mb_substr( trim( (string)$input['nickname'] ), 0, 40, 'UTF-8' )
			: $current['nickname'];
		$title = isset( $input['title'] )
			? mb_substr( trim( (string)$input['title'] ), 0, 48, 'UTF-8' )
			: $current['title'];
		$bio = isset( $input['bio'] )
			? mb_substr( trim( (string)$input['bio'] ), 0, 20000, 'UTF-8' )
			: $current['bio'];
		$location = isset( $input['location'] )
			? mb_substr( trim( (string)$input['location'] ), 0, 60, 'UTF-8' )
			: $current['location'];

		$cover = isset( $input['cover_preset'] ) ? trim( (string)$input['cover_preset'] ) : $current['cover_preset'];
		if ( $cover === '' || $cover === '__keep__' ) {
			$cover = $current['cover_preset'];
		} elseif ( !str_starts_with( $cover, 'custom:' ) && !isset( self::COVER_PRESETS[$cover] ) ) {
			$cover = 'aurora';
		}

		$boardEnabled = isset( $input['board_enabled'] )
			? (bool)$input['board_enabled']
			: $current['board_enabled'];

		$links = $current['links'];
		if ( isset( $input['links'] ) && is_array( $input['links'] ) ) {
			$links['website'] = $this->sanitizeUrl( (string)( $input['links']['website'] ?? '' ) );
			$links['bilibili'] = $this->sanitizeUrl( (string)( $input['links']['bilibili'] ?? '' ) );
			$links['github'] = $this->sanitizeUrl( (string)( $input['links']['github'] ?? '' ) );
			$links['qq'] = mb_substr( trim( (string)( $input['links']['qq'] ?? '' ) ), 0, 32, 'UTF-8' );
		}

		// Fire extensible pre-save content audit hook (for DoubaoAudit etc.)
		if ( !$bypassHooks ) {
			$auditText = trim( implode( "\n", array_filter( [ $nickname, $title, $location, $bio ] ) ) );
			if ( $auditText !== '' ) {
				$auditStatus = Status::newGood();
				MediaWikiServices::getInstance()->getHookContainer()->run(
					'HenXSocialBeforeContentSave',
					[
						$actor,
						'profile_bio',
						$auditText,
						&$auditStatus,
						[
							'targetUserId' => $targetUserId,
							'fields' => [
								'nickname' => $nickname,
								'title' => $title,
								'location' => $location,
								'bio' => $bio,
							],
						],
					]
				);
				if ( !$auditStatus->isOK() ) {
					return $auditStatus;
				}
			}
		}

		$now = wfTimestampNow();
		$dbw = MediaWikiServices::getInstance()->getConnectionProvider()->getPrimaryDatabase();
		$dbw->newInsertQueryBuilder()
			->insertInto( 'henx_social_profile' )
			->row( [
				'hsp_user_id' => $targetUserId,
				'hsp_nickname' => $nickname,
				'hsp_title' => $title,
				'hsp_bio' => $bio,
				'hsp_location' => $location,
				'hsp_links_json' => json_encode( $links, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
				'hsp_cover_preset' => $cover,
				'hsp_avatar_file' => $current['avatar_file'],
				'hsp_avatar_updated' => $current['avatar_updated'],
				'hsp_pinned_badges' => json_encode( $current['pinned_badges'], JSON_UNESCAPED_UNICODE ),
				'hsp_board_enabled' => $boardEnabled ? 1 : 0,
				'hsp_muted_users' => json_encode( $current['muted_users'] ),
				'hsp_updated_at' => $now,
			] )
			->onDuplicateKeyUpdate()
			->uniqueIndexFields( [ 'hsp_user_id' ] )
			->set( [
				'hsp_nickname' => $nickname,
				'hsp_title' => $title,
				'hsp_bio' => $bio,
				'hsp_location' => $location,
				'hsp_links_json' => json_encode( $links, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
				'hsp_cover_preset' => $cover,
				'hsp_board_enabled' => $boardEnabled ? 1 : 0,
				'hsp_updated_at' => $now,
			] )
			->caller( __METHOD__ )
			->execute();

		$this->invalidateCache( $targetUserId );

		// Bidirectionally sync bio back to the user's native User: page wikitext when edited by the owner
		if ( !$bypassHooks && isset( $input['bio'] ) && $actor->getId() === $targetUserId ) {
			$this->syncBioToWikiPage( $actor, $bio );
		}

		return Status::newGood( $this->getProfile( $targetUserId ) );
	}

	/**
	 * Read the authoritative bio wikitext for a user:
	 * prefers the user's native User: page source if it exists, falling back to hsp_bio.
	 */
	public function getEffectiveBioWikitext( User $owner, ?array $profile = null ): string {
		$profile ??= $this->getProfile( $owner->getId() );
		$title = Title::makeTitle( NS_USER, $owner->getName() );
		$wikiPage = MediaWikiServices::getInstance()->getWikiPageFactory()->newFromTitle( $title );
		if ( $wikiPage->exists() ) {
			$content = $wikiPage->getContent();
			if ( $content && method_exists( $content, 'getText' ) ) {
				$text = trim( (string)$content->getText() );
				if ( $text !== '' ) {
					return $text;
				}
			}
		}
		return trim( (string)( $profile['bio'] ?? '' ) );
	}

	/**
	 * Render bio wikitext into safe HTML using MediaWiki's native Parser
	 * (supports [[/subpage]], [https://... links], templates, lists, formatting, etc.).
	 */
	public static function renderBioWikitext( string $wikitext, Title $title, User $viewer ): string {
		$wikitext = trim( $wikitext );
		if ( $wikitext === '' ) {
			return '';
		}
		$services = MediaWikiServices::getInstance();
		$parser = $services->getParserFactory()->create();
		$opts = ParserOptions::newFromUser( $viewer );
		$opts->setOption( 'enableLimitReport', false );
		$parserOutput = $parser->parse( $wikitext, $title, $opts, true, true );

		if ( method_exists( $parserOutput, 'runOutputPipeline' ) ) {
			return $parserOutput->runOutputPipeline( $opts, [
				'enableSectionEditLinks' => false,
				'unwrap' => true,
			] )->getContentHolderText();
		}
		return $parserOutput->getContentHolderText();
	}

	/**
	 * Sync native User: page wikitext edits into hsp_bio (called from PageSaveComplete).
	 */
	public function syncBioFromWikiPage( int $userId, string $wikitext ): void {
		if ( $userId <= 0 ) {
			return;
		}
		$bio = mb_substr( trim( $wikitext ), 0, 20000, 'UTF-8' );
		$current = $this->getProfile( $userId );
		if ( $current['bio'] === $bio ) {
			return;
		}
		$now = wfTimestampNow();
		$dbw = MediaWikiServices::getInstance()->getConnectionProvider()->getPrimaryDatabase();
		$dbw->newInsertQueryBuilder()
			->insertInto( 'henx_social_profile' )
			->row( [
				'hsp_user_id' => $userId,
				'hsp_nickname' => $current['nickname'],
				'hsp_title' => $current['title'],
				'hsp_bio' => $bio,
				'hsp_location' => $current['location'],
				'hsp_links_json' => json_encode( $current['links'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
				'hsp_cover_preset' => $current['cover_preset'],
				'hsp_avatar_file' => $current['avatar_file'],
				'hsp_avatar_updated' => $current['avatar_updated'],
				'hsp_pinned_badges' => json_encode( $current['pinned_badges'], JSON_UNESCAPED_UNICODE ),
				'hsp_board_enabled' => $current['board_enabled'] ? 1 : 0,
				'hsp_muted_users' => json_encode( $current['muted_users'] ),
				'hsp_updated_at' => $now,
			] )
			->onDuplicateKeyUpdate()
			->uniqueIndexFields( [ 'hsp_user_id' ] )
			->set( [
				'hsp_bio' => $bio,
				'hsp_updated_at' => $now,
			] )
			->caller( __METHOD__ )
			->execute();

		$this->invalidateCache( $userId );
	}

	/**
	 * Write updated bio wikitext back to the owner's User: wiki page so "编辑源代码" stays in sync.
	 */
	private function syncBioToWikiPage( User $owner, string $bio ): void {
		try {
			$title = Title::makeTitle( NS_USER, $owner->getName() );
			$wikiPage = MediaWikiServices::getInstance()->getWikiPageFactory()->newFromTitle( $title );
			$existingText = '';
			if ( $wikiPage->exists() ) {
				$content = $wikiPage->getContent();
				if ( $content && method_exists( $content, 'getText' ) ) {
					$existingText = trim( (string)$content->getText() );
				}
			}
			if ( $existingText === $bio ) {
				return;
			}
			if ( !$wikiPage->exists() && $bio === '' ) {
				return;
			}

			self::$syncingWikiPage = true;
			$updater = $wikiPage->newPageUpdater( $owner );
			$updater->setContent( SlotRecord::MAIN, new WikitextContent( $bio ) );
			$updater->saveRevision(
				CommentStoreComment::newUnsavedComment(
					wfMessage( 'henxsocial-bio-sync-summary' )->inContentLanguage()->text()
				)
			);
		} catch ( \Throwable $e ) {
			// Do not break profile save if wiki page sync fails (e.g. protected user page)
		} finally {
			self::$syncingWikiPage = false;
		}
	}

	/**
	 * Update avatar metadata columns only.
	 */
	public function updateAvatarMeta( int $userId, string $avatarFile, string $updatedTs ): void {
		$current = $this->getProfile( $userId );
		$now = wfTimestampNow();
		$dbw = MediaWikiServices::getInstance()->getConnectionProvider()->getPrimaryDatabase();
		$dbw->newInsertQueryBuilder()
			->insertInto( 'henx_social_profile' )
			->row( [
				'hsp_user_id' => $userId,
				'hsp_nickname' => $current['nickname'],
				'hsp_title' => $current['title'],
				'hsp_bio' => $current['bio'],
				'hsp_location' => $current['location'],
				'hsp_links_json' => json_encode( $current['links'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
				'hsp_cover_preset' => $current['cover_preset'],
				'hsp_avatar_file' => $avatarFile,
				'hsp_avatar_updated' => $updatedTs,
				'hsp_pinned_badges' => json_encode( $current['pinned_badges'], JSON_UNESCAPED_UNICODE ),
				'hsp_board_enabled' => $current['board_enabled'] ? 1 : 0,
				'hsp_muted_users' => json_encode( $current['muted_users'] ),
				'hsp_updated_at' => $now,
			] )
			->onDuplicateKeyUpdate()
			->uniqueIndexFields( [ 'hsp_user_id' ] )
			->set( [
				'hsp_avatar_file' => $avatarFile,
				'hsp_avatar_updated' => $updatedTs,
				'hsp_updated_at' => $now,
			] )
			->caller( __METHOD__ )
			->execute();

		$this->invalidateCache( $userId );
	}

	/**
	 * Update cover preset or custom cover image key (e.g. 'aurora' or 'custom:c1_2026...webp').
	 */
	public function updateCoverMeta( int $userId, string $coverValue ): void {
		$current = $this->getProfile( $userId );
		$now = wfTimestampNow();
		$dbw = MediaWikiServices::getInstance()->getConnectionProvider()->getPrimaryDatabase();
		$dbw->newInsertQueryBuilder()
			->insertInto( 'henx_social_profile' )
			->row( [
				'hsp_user_id' => $userId,
				'hsp_nickname' => $current['nickname'],
				'hsp_title' => $current['title'],
				'hsp_bio' => $current['bio'],
				'hsp_location' => $current['location'],
				'hsp_links_json' => json_encode( $current['links'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
				'hsp_cover_preset' => $coverValue,
				'hsp_avatar_file' => $current['avatar_file'],
				'hsp_avatar_updated' => $current['avatar_updated'],
				'hsp_pinned_badges' => json_encode( $current['pinned_badges'], JSON_UNESCAPED_UNICODE ),
				'hsp_board_enabled' => $current['board_enabled'] ? 1 : 0,
				'hsp_muted_users' => json_encode( $current['muted_users'] ),
				'hsp_updated_at' => $now,
			] )
			->onDuplicateKeyUpdate()
			->uniqueIndexFields( [ 'hsp_user_id' ] )
			->set( [
				'hsp_cover_preset' => $coverValue,
				'hsp_updated_at' => $now,
			] )
			->caller( __METHOD__ )
			->execute();

		$this->invalidateCache( $userId );
	}

	/**
	 * Resolve inline CSS background string for either a preset gradient or a custom uploaded cover image.
	 */
	public static function resolveCoverStyle( string $coverPreset ): string {
		if ( str_starts_with( $coverPreset, 'custom:' ) ) {
			$url = ( new AvatarService() )->getCoverUrl( $coverPreset );
			if ( $url !== '' ) {
				$safeUrl = str_replace( [ '"', "'", ')', '\\', "\r", "\n" ], '', $url );
				return "background-image:url('{$safeUrl}');background-size:cover;background-position:center;";
			}
		}
		$css = self::COVER_PRESETS[$coverPreset]['css'] ?? self::COVER_PRESETS['aurora']['css'];
		return 'background:' . $css . ';';
	}

	/**
	 * Save user's pinned showcase badge codes (validated against owned badges).
	 */
	public function setPinnedBadges( int $userId, array $badgeCodes ): Status {
		$max = (int)MediaWikiServices::getInstance()->getMainConfig()->get( 'HenXSocialMaxPinnedBadges' );
		$clean = array_values( array_unique( array_filter( array_map( 'strval', $badgeCodes ) ) ) );
		if ( count( $clean ) > $max ) {
			return Status::newFatal( 'henxsocial-badge-pin-limit', $max );
		}

		$achService = new AchievementService();
		$ownedCodes = array_keys( $achService->getUserUnlockedMap( $userId ) );
		$clean = array_values( array_intersect( $clean, $ownedCodes ) );

		$current = $this->getProfile( $userId );
		$now = wfTimestampNow();
		$dbw = MediaWikiServices::getInstance()->getConnectionProvider()->getPrimaryDatabase();
		$dbw->newInsertQueryBuilder()
			->insertInto( 'henx_social_profile' )
			->row( [
				'hsp_user_id' => $userId,
				'hsp_nickname' => $current['nickname'],
				'hsp_title' => $current['title'],
				'hsp_bio' => $current['bio'],
				'hsp_location' => $current['location'],
				'hsp_links_json' => json_encode( $current['links'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
				'hsp_cover_preset' => $current['cover_preset'],
				'hsp_avatar_file' => $current['avatar_file'],
				'hsp_avatar_updated' => $current['avatar_updated'],
				'hsp_pinned_badges' => json_encode( $clean, JSON_UNESCAPED_UNICODE ),
				'hsp_board_enabled' => $current['board_enabled'] ? 1 : 0,
				'hsp_muted_users' => json_encode( $current['muted_users'] ),
				'hsp_updated_at' => $now,
			] )
			->onDuplicateKeyUpdate()
			->uniqueIndexFields( [ 'hsp_user_id' ] )
			->set( [
				'hsp_pinned_badges' => json_encode( $clean, JSON_UNESCAPED_UNICODE ),
				'hsp_updated_at' => $now,
			] )
			->caller( __METHOD__ )
			->execute();

		$this->invalidateCache( $userId );
		return Status::newGood( $clean );
	}

	/**
	 * Mute or unmute another user on the owner's board.
	 */
	public function setUserMuted( int $ownerId, int $targetUserId, bool $mute ): Status {
		if ( $ownerId <= 0 || $targetUserId <= 0 || $ownerId === $targetUserId ) {
			return Status::newFatal( 'henxsocial-error-invalid-mute' );
		}
		$current = $this->getProfile( $ownerId );
		$muted = $current['muted_users'];
		if ( $mute ) {
			if ( !in_array( $targetUserId, $muted, true ) ) {
				$muted[] = $targetUserId;
			}
		} else {
			$muted = array_values( array_filter( $muted, static fn ( $id ) => (int)$id !== $targetUserId ) );
		}

		$now = wfTimestampNow();
		$dbw = MediaWikiServices::getInstance()->getConnectionProvider()->getPrimaryDatabase();
		$dbw->newInsertQueryBuilder()
			->insertInto( 'henx_social_profile' )
			->row( [
				'hsp_user_id' => $ownerId,
				'hsp_nickname' => $current['nickname'],
				'hsp_title' => $current['title'],
				'hsp_bio' => $current['bio'],
				'hsp_location' => $current['location'],
				'hsp_links_json' => json_encode( $current['links'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
				'hsp_cover_preset' => $current['cover_preset'],
				'hsp_avatar_file' => $current['avatar_file'],
				'hsp_avatar_updated' => $current['avatar_updated'],
				'hsp_pinned_badges' => json_encode( $current['pinned_badges'], JSON_UNESCAPED_UNICODE ),
				'hsp_board_enabled' => $current['board_enabled'] ? 1 : 0,
				'hsp_muted_users' => json_encode( $muted ),
				'hsp_updated_at' => $now,
			] )
			->onDuplicateKeyUpdate()
			->uniqueIndexFields( [ 'hsp_user_id' ] )
			->set( [
				'hsp_muted_users' => json_encode( $muted ),
				'hsp_updated_at' => $now,
			] )
			->caller( __METHOD__ )
			->execute();

		$this->invalidateCache( $ownerId );
		return Status::newGood( $muted );
	}

	public function invalidateCache( int $userId ): void {
		$cache = MediaWikiServices::getInstance()->getMainWANObjectCache();
		$cache->delete( $cache->makeKey( 'henxsocial', 'profile', 'v1', $userId ) );
	}

	private function sanitizeUrl( string $url ): string {
		$url = trim( $url );
		if ( $url === '' ) {
			return '';
		}
		if ( !preg_match( '#^https?://#i', $url ) ) {
			$url = 'https://' . ltrim( $url, '/' );
		}
		if ( !filter_var( $url, FILTER_VALIDATE_URL ) ) {
			return '';
		}
		return mb_substr( $url, 0, 255, 'UTF-8' );
	}
}
