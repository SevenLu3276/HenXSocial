<?php

namespace HenXSocial\Services;

use MediaWiki\MediaWikiServices;
use MediaWiki\Status\Status;
use MediaWiki\Title\Title;
use MediaWiki\User\User;

/**
 * Threaded 2-level user message board with pin, soft-delete, mute/blocklist,
 * cooldown rate limiting, Echo notifications, and extensible pre-save content audit hook.
 */
class BoardService {

	/**
	 * Fetch paginated top-level messages + nested replies for a board owner.
	 *
	 * @return array{messages:array,has_more:bool,total:int}
	 */
	public function listMessages( int $ownerId, int $limit = 15, int $offset = 0, ?User $viewer = null ): array {
		$services = MediaWikiServices::getInstance();
		$dbr = $services->getConnectionProvider()->getReplicaDatabase();
		$limit = max( 1, min( 50, $limit ) );
		$offset = max( 0, $offset );

		$total = (int)$dbr->newSelectQueryBuilder()
			->select( 'COUNT(*)' )
			->from( 'henx_social_board' )
			->where( [
				'hsb_owner_id' => $ownerId,
				'hsb_parent_id' => 0,
				'hsb_is_deleted' => 0,
			] )
			->caller( __METHOD__ )
			->fetchField();

		$rows = $dbr->newSelectQueryBuilder()
			->select( [
				'hsb_id',
				'hsb_owner_id',
				'hsb_author_id',
				'hsb_parent_id',
				'hsb_reply_to_user_id',
				'hsb_content',
				'hsb_is_pinned',
				'hsb_created_at',
			] )
			->from( 'henx_social_board' )
			->where( [
				'hsb_owner_id' => $ownerId,
				'hsb_parent_id' => 0,
				'hsb_is_deleted' => 0,
			] )
			->orderBy( [ 'hsb_is_pinned', 'hsb_id' ], 'DESC' )
			->limit( $limit + 1 )
			->offset( $offset )
			->caller( __METHOD__ )
			->fetchResultSet();

		$topRows = [];
		$parentIds = [];
		$userIds = [ $ownerId ];

		foreach ( $rows as $row ) {
			if ( count( $topRows ) >= $limit ) {
				break;
			}
			$topRows[] = $row;
			$parentIds[] = (int)$row->hsb_id;
			$userIds[] = (int)$row->hsb_author_id;
		}
		$hasMore = $rows->numRows() > $limit;

		// Fetch all replies for these parent IDs in one query
		$repliesByParent = [];
		if ( $parentIds ) {
			$replyRows = $dbr->newSelectQueryBuilder()
				->select( [
					'hsb_id',
					'hsb_owner_id',
					'hsb_author_id',
					'hsb_parent_id',
					'hsb_reply_to_user_id',
					'hsb_content',
					'hsb_created_at',
				] )
				->from( 'henx_social_board' )
				->where( [
					'hsb_parent_id' => $parentIds,
					'hsb_is_deleted' => 0,
				] )
				->orderBy( 'hsb_id', 'ASC' )
				->caller( __METHOD__ )
				->fetchResultSet();

			foreach ( $replyRows as $rr ) {
				$pid = (int)$rr->hsb_parent_id;
				$repliesByParent[$pid][] = $rr;
				$userIds[] = (int)$rr->hsb_author_id;
				if ( (int)$rr->hsb_reply_to_user_id > 0 ) {
					$userIds[] = (int)$rr->hsb_reply_to_user_id;
				}
			}
		}

		$userMap = $this->resolveUsersMeta( array_values( array_unique( $userIds ) ) );
		$viewerId = $viewer ? $viewer->getId() : 0;
		$isMod = $viewer && $services->getPermissionManager()->userHasRight( $viewer, 'henxsocial-moderate' );

		$messages = [];
		foreach ( $topRows as $row ) {
			$id = (int)$row->hsb_id;
			$authorId = (int)$row->hsb_author_id;
			$author = $userMap[$authorId] ?? $this->fallbackUserMeta( $authorId );

			$replyList = [];
			foreach ( $repliesByParent[$id] ?? [] as $rr ) {
				$rAuthorId = (int)$rr->hsb_author_id;
				$rAuthor = $userMap[$rAuthorId] ?? $this->fallbackUserMeta( $rAuthorId );
				$replyToId = (int)$rr->hsb_reply_to_user_id;
				$replyTo = $replyToId > 0 ? ( $userMap[$replyToId] ?? null ) : null;

				$replyList[] = [
					'id' => (int)$rr->hsb_id,
					'parent_id' => $id,
					'author_id' => $rAuthorId,
					'author_name' => $rAuthor['name'],
					'author_display' => $rAuthor['display'],
					'author_avatar' => $rAuthor['avatar'],
					'author_url' => $rAuthor['url'],
					'reply_to_id' => $replyToId,
					'reply_to_name' => $replyTo ? $replyTo['display'] : '',
					'content' => (string)$rr->hsb_content,
					'created_at' => $this->formatTimestamp( (string)$rr->hsb_created_at ),
					'can_delete' => $isMod || $viewerId === $ownerId || $viewerId === $rAuthorId,
				];
			}

			$messages[] = [
				'id' => $id,
				'owner_id' => $ownerId,
				'author_id' => $authorId,
				'author_name' => $author['name'],
				'author_display' => $author['display'],
				'author_avatar' => $author['avatar'],
				'author_url' => $author['url'],
				'content' => (string)$row->hsb_content,
				'is_pinned' => (int)$row->hsb_is_pinned === 1,
				'created_at' => $this->formatTimestamp( (string)$row->hsb_created_at ),
				'can_delete' => $isMod || $viewerId === $ownerId || $viewerId === $authorId,
				'can_pin' => $isMod || $viewerId === $ownerId,
				'can_mute' => $viewerId === $ownerId && $authorId !== $ownerId,
				'replies' => $replyList,
			];
		}

		return [
			'messages' => $messages,
			'has_more' => $hasMore,
			'total' => $total,
		];
	}

	/**
	 * Post a new message or threaded reply.
	 * Fires HenXSocialBeforeContentSave hook before writing to DB.
	 */
	public function postMessage(
		User $author,
		int $ownerId,
		string $content,
		int $parentId = 0,
		int $replyToUserId = 0
	): Status {
		if ( !$author->isRegistered() ) {
			return Status::newFatal( 'henxsocial-board-login-prompt' );
		}
		if ( $author->getBlock() ) {
			return Status::newFatal( 'henxsocial-error-blocked' );
		}

		$services = MediaWikiServices::getInstance();
		$config = $services->getMainConfig();
		$isMod = $services->getPermissionManager()->userHasRight( $author, 'henxsocial-moderate' );

		$ownerUser = $services->getUserFactory()->newFromId( $ownerId );
		if ( !$ownerUser->isRegistered() ) {
			return Status::newFatal( 'henxsocial-user-not-found' );
		}

		$ownerProfile = ( new ProfileService() )->getProfile( $ownerId );
		if ( !$ownerProfile['board_enabled'] && $author->getId() !== $ownerId && !$isMod ) {
			return Status::newFatal( 'henxsocial-board-disabled-notice' );
		}
		if ( in_array( $author->getId(), $ownerProfile['muted_users'], true ) && !$isMod ) {
			return Status::newFatal( 'henxsocial-board-muted-notice' );
		}

		$content = trim( str_replace( [ "\r\n", "\r" ], "\n", $content ) );
		$maxLen = (int)$config->get( 'HenXSocialBoardMaxLength' );
		if ( $content === '' ) {
			return Status::newFatal( 'henxsocial-error-board-empty' );
		}
		if ( mb_strlen( $content, 'UTF-8' ) > $maxLen ) {
			return Status::newFatal( 'henxsocial-error-board-too-long', $maxLen );
		}

		// Cooldown check
		$cooldown = (int)$config->get( 'HenXSocialBoardCooldownSeconds' );
		if ( $cooldown > 0 && !$isMod ) {
			$dbr = $services->getConnectionProvider()->getReplicaDatabase();
			$lastTs = $dbr->newSelectQueryBuilder()
				->select( 'hsb_created_at' )
				->from( 'henx_social_board' )
				->where( [ 'hsb_author_id' => $author->getId() ] )
				->orderBy( 'hsb_id', 'DESC' )
				->limit( 1 )
				->caller( __METHOD__ )
				->fetchField();
			if ( $lastTs ) {
				$diff = (int)wfTimestamp( TS_UNIX ) - (int)wfTimestamp( TS_UNIX, $lastTs );
				if ( $diff < $cooldown ) {
					$wait = $cooldown - $diff;
					return Status::newFatal( 'henxsocial-error-board-cooldown', $wait );
				}
			}
		}

		// Validate parent message if replying
		$parentAuthorId = 0;
		if ( $parentId > 0 ) {
			$dbr = $services->getConnectionProvider()->getReplicaDatabase();
			$parentRow = $dbr->newSelectQueryBuilder()
				->select( [ 'hsb_id', 'hsb_owner_id', 'hsb_author_id', 'hsb_parent_id', 'hsb_is_deleted' ] )
				->from( 'henx_social_board' )
				->where( [ 'hsb_id' => $parentId ] )
				->caller( __METHOD__ )
				->fetchRow();
			if ( !$parentRow || (int)$parentRow->hsb_is_deleted === 1 || (int)$parentRow->hsb_owner_id !== $ownerId ) {
				return Status::newFatal( 'henxsocial-error-reply-target' );
			}
			// Keep threads strictly 2 levels deep
			if ( (int)$parentRow->hsb_parent_id > 0 ) {
				$parentId = (int)$parentRow->hsb_parent_id;
			}
			$parentAuthorId = (int)$parentRow->hsb_author_id;
		}

		// Fire pre-save audit hook (for DoubaoAudit or custom content moderation extensions)
		$scene = $parentId > 0 ? 'board_reply' : 'board_message';
		$auditStatus = Status::newGood();
		$services->getHookContainer()->run(
			'HenXSocialBeforeContentSave',
			[
				$author,
				$scene,
				$content,
				&$auditStatus,
				[
					'ownerId' => $ownerId,
					'parentId' => $parentId,
					'replyToUserId' => $replyToUserId,
				],
			]
		);
		if ( !$auditStatus->isOK() ) {
			return $auditStatus;
		}

		$now = wfTimestampNow();
		$dbw = $services->getConnectionProvider()->getPrimaryDatabase();
		$dbw->newInsertQueryBuilder()
			->insertInto( 'henx_social_board' )
			->row( [
				'hsb_owner_id' => $ownerId,
				'hsb_author_id' => $author->getId(),
				'hsb_parent_id' => $parentId,
				'hsb_reply_to_user_id' => $replyToUserId,
				'hsb_content' => $content,
				'hsb_is_pinned' => 0,
				'hsb_is_deleted' => 0,
				'hsb_created_at' => $now,
			] )
			->caller( __METHOD__ )
			->execute();
		$newId = (int)$dbw->insertId();

		// Notify via Echo (optional)
		$this->dispatchEchoNotification( $author, $ownerUser, $parentId, $parentAuthorId, $replyToUserId, $content );

		// Evaluate achievements (e.g., first board post)
		( new AchievementService() )->evaluateForUser( $author );

		return Status::newGood( [
			'id' => $newId,
			'parent_id' => $parentId,
		] );
	}

	/**
	 * Soft-delete a board message (and its replies if top-level).
	 */
	public function deleteMessage( User $actor, int $messageId ): Status {
		$services = MediaWikiServices::getInstance();
		$dbw = $services->getConnectionProvider()->getPrimaryDatabase();
		$row = $dbw->newSelectQueryBuilder()
			->select( [ 'hsb_id', 'hsb_owner_id', 'hsb_author_id', 'hsb_parent_id' ] )
			->from( 'henx_social_board' )
			->where( [ 'hsb_id' => $messageId, 'hsb_is_deleted' => 0 ] )
			->caller( __METHOD__ )
			->fetchRow();

		if ( !$row ) {
			return Status::newFatal( 'henxsocial-error-msg-not-found' );
		}

		$isMod = $services->getPermissionManager()->userHasRight( $actor, 'henxsocial-moderate' );
		$uid = $actor->getId();
		if ( !$isMod && $uid !== (int)$row->hsb_owner_id && $uid !== (int)$row->hsb_author_id ) {
			return Status::newFatal( 'henxsocial-error-msg-delete-denied' );
		}

		$dbw->newUpdateQueryBuilder()
			->update( 'henx_social_board' )
			->set( [ 'hsb_is_deleted' => 1, 'hsb_is_pinned' => 0 ] )
			->where( [ 'hsb_id' => $messageId ] )
			->caller( __METHOD__ )
			->execute();

		if ( (int)$row->hsb_parent_id === 0 ) {
			$dbw->newUpdateQueryBuilder()
				->update( 'henx_social_board' )
				->set( [ 'hsb_is_deleted' => 1 ] )
				->where( [ 'hsb_parent_id' => $messageId ] )
				->caller( __METHOD__ )
				->execute();
		}

		return Status::newGood();
	}

	/**
	 * Pin or unpin a top-level board message.
	 */
	public function setPinned( User $actor, int $messageId, bool $pinned ): Status {
		$services = MediaWikiServices::getInstance();
		$dbw = $services->getConnectionProvider()->getPrimaryDatabase();
		$row = $dbw->newSelectQueryBuilder()
			->select( [ 'hsb_id', 'hsb_owner_id', 'hsb_parent_id' ] )
			->from( 'henx_social_board' )
			->where( [ 'hsb_id' => $messageId, 'hsb_is_deleted' => 0 ] )
			->caller( __METHOD__ )
			->fetchRow();

		if ( !$row || (int)$row->hsb_parent_id !== 0 ) {
			return Status::newFatal( 'henxsocial-error-msg-pin-top-only' );
		}

		$isMod = $services->getPermissionManager()->userHasRight( $actor, 'henxsocial-moderate' );
		if ( !$isMod && $actor->getId() !== (int)$row->hsb_owner_id ) {
			return Status::newFatal( 'henxsocial-error-msg-pin-denied' );
		}

		$dbw->newUpdateQueryBuilder()
			->update( 'henx_social_board' )
			->set( [ 'hsb_is_pinned' => $pinned ? 1 : 0 ] )
			->where( [ 'hsb_id' => $messageId ] )
			->caller( __METHOD__ )
			->execute();

		return Status::newGood();
	}

	public function getPostCountByAuthor( int $userId ): int {
		if ( $userId <= 0 ) {
			return 0;
		}
		$dbr = MediaWikiServices::getInstance()->getConnectionProvider()->getReplicaDatabase();
		return (int)$dbr->newSelectQueryBuilder()
			->select( 'COUNT(*)' )
			->from( 'henx_social_board' )
			->where( [ 'hsb_author_id' => $userId, 'hsb_is_deleted' => 0 ] )
			->caller( __METHOD__ )
			->fetchField();
	}

	private function dispatchEchoNotification(
		User $author,
		User $ownerUser,
		int $parentId,
		int $parentAuthorId,
		int $replyToUserId,
		string $content
	): void {
		$eventClass = class_exists( '\\MediaWiki\\Extension\\Notifications\\Model\\Event' )
			? '\\MediaWiki\\Extension\\Notifications\\Model\\Event'
			: ( class_exists( '\\EchoEvent' ) ? '\\EchoEvent' : null );
		if ( !$eventClass ) {
			return;
		}

		$excerpt = mb_substr( $content, 0, 120, 'UTF-8' );
		$targetTitle = Title::makeTitle( NS_USER, $ownerUser->getName() );
		$notifyIds = [];

		if ( $ownerUser->getId() !== $author->getId() ) {
			$notifyIds[$ownerUser->getId()] = 'henxsocial-board-message';
		}
		if ( $parentId > 0 ) {
			$replyTarget = $replyToUserId > 0 ? $replyToUserId : $parentAuthorId;
			if ( $replyTarget > 0 && $replyTarget !== $author->getId() ) {
				$notifyIds[$replyTarget] = 'henxsocial-board-reply';
			}
		}

		foreach ( $notifyIds as $recipientId => $eventType ) {
			try {
				$eventClass::create( [
					'type' => $eventType,
					'title' => $targetTitle,
					'agent' => $author,
					'extra' => [
						'recipient-id' => $recipientId,
						'owner-name' => $ownerUser->getName(),
						'excerpt' => $excerpt,
					],
				] );
			} catch ( \Throwable $e ) {
				// Never block posting if Echo notification fails
			}
		}
	}

	/**
	 * @param int[] $userIds
	 * @return array<int,array<string,string>>
	 */
	private function resolveUsersMeta( array $userIds ): array {
		$services = MediaWikiServices::getInstance();
		$userFactory = $services->getUserFactory();
		$profileService = new ProfileService();
		$avatarService = new AvatarService();
		$map = [];

		foreach ( $userIds as $uid ) {
			if ( $uid <= 0 ) {
				continue;
			}
			$u = $userFactory->newFromId( $uid );
			$name = $u->getName();
			$profile = $profileService->getProfile( $uid );
			$display = $profile['nickname'] !== '' ? $profile['nickname'] : $name;
			$map[$uid] = [
				'name' => $name,
				'display' => $display,
				'avatar' => $avatarService->getAvatarUrl( $uid, 's', $name ),
				'url' => Title::makeTitle( NS_USER, $name )->getLocalURL(),
			];
		}

		return $map;
	}

	private function fallbackUserMeta( int $userId ): array {
		return [
			'name' => "User #{$userId}",
			'display' => "User #{$userId}",
			'avatar' => ( new AvatarService() )->buildDefaultAvatarDataUri( $userId, '?' ),
			'url' => '#',
		];
	}

	private function formatTimestamp( string $mwTs ): string {
		$unix = (int)wfTimestamp( TS_UNIX, $mwTs );
		if ( $unix <= 0 ) {
			return '';
		}
		return date( 'Y-m-d H:i', $unix );
	}
}
