<?php
/**
 * One-shot CLI migration script from legacy SocialProfile to HenXSocial.
 *
 * Usage:
 *   php maintenance/run.php HenXSocial:migrateFromSocialProfile --dry-run
 *   php maintenance/run.php HenXSocial:migrateFromSocialProfile --avatars-dir=/path/to/images/avatars
 *
 * @file
 * @ingroup Maintenance
 */

namespace HenXSocial\Maintenance;

use HenXSocial\Services\AchievementService;
use HenXSocial\Services\AvatarService;
use HenXSocial\Services\ProfileService;
use MediaWiki\Maintenance\Maintenance;
use MediaWiki\MediaWikiServices;

$IP = getenv( 'MW_INSTALL_PATH' );
if ( $IP === false ) {
	$IP = __DIR__ . '/../../..';
}
require_once "$IP/maintenance/Maintenance.php";

class MigrateFromSocialProfile extends Maintenance {

	public function __construct() {
		parent::__construct();
		$this->addDescription( 'Migrate avatars, profiles, public board messages, and system gifts from SocialProfile to HenXSocial.' );
		$this->addOption( 'dry-run', 'Preview migration counts without writing any files or database rows.' );
		$this->addOption( 'avatars-dir', 'Path to SocialProfile avatars directory (default: $wgUploadDirectory/avatars).', false, true );
		$this->addOption( 'skip-avatars', 'Skip migrating avatar images.' );
		$this->addOption( 'skip-profiles', 'Skip migrating user_profile rows.' );
		$this->addOption( 'skip-board', 'Skip migrating public user_board messages.' );
		$this->addOption( 'skip-badges', 'Skip migrating system_gift / user_system_gift awards.' );
		$this->requireExtension( 'HenXSocial' );
	}

	public function execute(): void {
		$dryRun = $this->hasOption( 'dry-run' );
		$this->output( $dryRun ? "=== HenXSocial Migration (DRY RUN) ===\n" : "=== HenXSocial Migration ===\n" );

		if ( !$this->hasOption( 'skip-profiles' ) ) {
			$this->migrateProfiles( $dryRun );
		}
		if ( !$this->hasOption( 'skip-avatars' ) ) {
			$this->migrateAvatars( $dryRun );
		}
		if ( !$this->hasOption( 'skip-board' ) ) {
			$this->migrateBoard( $dryRun );
		}
		if ( !$this->hasOption( 'skip-badges' ) ) {
			$this->migrateSystemGifts( $dryRun );
		}

		$this->output( "=== Done ===\n" );
	}

	private function migrateProfiles( bool $dryRun ): void {
		$services = MediaWikiServices::getInstance();
		$dbr = $services->getConnectionProvider()->getReplicaDatabase();
		if ( !$dbr->tableExists( 'user_profile', __METHOD__ ) ) {
			$this->output( "[Profiles] Table 'user_profile' not found, skipping.\n" );
			return;
		}

		$res = $dbr->newSelectQueryBuilder()
			->select( [
				'actor_user',
				'up_about',
				'up_location_city',
				'up_location_state',
				'up_location_country',
				'up_occupation',
				'up_websites',
			] )
			->from( 'user_profile' )
			->join( 'actor', null, 'actor_id = up_actor' )
			->where( $dbr->expr( 'actor_user', '!=', null ) )
			->caller( __METHOD__ )
			->fetchResultSet();

		$profileService = new ProfileService();
		$userFactory = $services->getUserFactory();
		$count = 0;

		foreach ( $res as $row ) {
			$uid = (int)$row->actor_user;
			if ( $uid <= 0 ) {
				continue;
			}
			$locParts = array_filter( [
				trim( (string)( $row->up_location_country ?? '' ) ),
				trim( (string)( $row->up_location_state ?? '' ) ),
				trim( (string)( $row->up_location_city ?? '' ) ),
			] );
			$location = implode( ' · ', array_unique( $locParts ) );
			$bio = trim( (string)( $row->up_about ?? '' ) );
			$title = trim( (string)( $row->up_occupation ?? '' ) );

			$website = '';
			$rawWeb = trim( (string)( $row->up_websites ?? '' ) );
			if ( $rawWeb !== '' ) {
				$firstLine = trim( explode( "\n", $rawWeb )[0] );
				if ( preg_match( '#https?://\S+#i', $firstLine, $m ) ) {
					$website = $m[0];
				}
			}

			if ( !$dryRun ) {
				$user = $userFactory->newFromId( $uid );
				$profileService->saveProfile( $user, $uid, [
					'title' => $title,
					'location' => $location,
					'bio' => $bio,
					'links' => [ 'website' => $website ],
				], true );
			}
			$count++;
		}

		$this->output( "[Profiles] Processed {$count} user profiles.\n" );
	}

	private function migrateAvatars( bool $dryRun ): void {
		$services = MediaWikiServices::getInstance();
		$config = $services->getMainConfig();
		$dir = (string)$this->getOption(
			'avatars-dir',
			rtrim( (string)$config->get( 'UploadDirectory' ), '/\\' ) . DIRECTORY_SEPARATOR . 'avatars'
		);

		if ( !is_dir( $dir ) ) {
			$this->output( "[Avatars] Directory not found ({$dir}), skipping.\n" );
			return;
		}

		// Match SocialProfile filenames: {prefix}_{uid}_l.{ext} (prefer _l > _ml > _m)
		$byUser = [];
		$priority = [ 'l' => 3, 'ml' => 2, 'm' => 1 ];
		foreach ( scandir( $dir ) ?: [] as $file ) {
			if ( !preg_match( '/_(\d+)_(l|ml|m)\.(jpg|jpeg|png|gif|webp)$/i', $file, $m ) ) {
				continue;
			}
			$uid = (int)$m[1];
			$sz = strtolower( $m[2] );
			$score = $priority[$sz] ?? 0;
			if ( !isset( $byUser[$uid] ) || $score > $byUser[$uid]['score'] ) {
				$byUser[$uid] = [
					'score' => $score,
					'path' => $dir . DIRECTORY_SEPARATOR . $file,
				];
			}
		}

		$avatarService = new AvatarService();
		$userFactory = $services->getUserFactory();
		$ok = 0;
		$failed = 0;

		foreach ( $byUser as $uid => $info ) {
			$user = $userFactory->newFromId( $uid );
			if ( !$user->isRegistered() ) {
				continue;
			}
			if ( $dryRun ) {
				$ok++;
				continue;
			}
			$status = $avatarService->importFromFile( $user, $info['path'] );
			if ( $status->isOK() ) {
				$ok++;
			} else {
				$failed++;
				$this->output( "  ! Failed avatar for user #{$uid}: " . $status->getMessage()->text() . "\n" );
			}
		}

		$this->output( "[Avatars] Imported {$ok} avatars (failed: {$failed}).\n" );
	}

	private function migrateBoard( bool $dryRun ): void {
		$services = MediaWikiServices::getInstance();
		$dbr = $services->getConnectionProvider()->getReplicaDatabase();
		if ( !$dbr->tableExists( 'user_board', __METHOD__ ) ) {
			$this->output( "[Board] Table 'user_board' not found, skipping.\n" );
			return;
		}

		// Only migrate PUBLIC messages (ub_type = 0) so old private messages are never leaked!
		$res = $dbr->newSelectQueryBuilder()
			->select( [
				'ub_id',
				'ub_message',
				'ub_date',
				'owner_uid' => 'a_to.actor_user',
				'author_uid' => 'a_from.actor_user',
			] )
			->from( 'user_board' )
			->join( 'actor', 'a_to', 'a_to.actor_id = ub_actor' )
			->join( 'actor', 'a_from', 'a_from.actor_id = ub_actor_from' )
			->where( [
				'ub_type' => 0,
				$dbr->expr( 'a_to.actor_user', '!=', null ),
				$dbr->expr( 'a_from.actor_user', '!=', null ),
			] )
			->orderBy( 'ub_id', 'ASC' )
			->caller( __METHOD__ )
			->fetchResultSet();

		$dbw = $services->getConnectionProvider()->getPrimaryDatabase();
		$count = 0;

		foreach ( $res as $row ) {
			$ownerId = (int)$row->owner_uid;
			$authorId = (int)$row->author_uid;
			$msg = trim( (string)$row->ub_message );
			if ( $ownerId <= 0 || $authorId <= 0 || $msg === '' ) {
				continue;
			}
			$ts = wfTimestamp( TS_MW, strtotime( (string)$row->ub_date ) ?: time() );

			if ( !$dryRun ) {
				$dbw->newInsertQueryBuilder()
					->insertInto( 'henx_social_board' )
					->row( [
						'hsb_owner_id' => $ownerId,
						'hsb_author_id' => $authorId,
						'hsb_parent_id' => 0,
						'hsb_reply_to_user_id' => 0,
						'hsb_content' => $msg,
						'hsb_is_pinned' => 0,
						'hsb_is_deleted' => 0,
						'hsb_created_at' => $ts,
					] )
					->caller( __METHOD__ )
					->execute();
			}
			$count++;
		}

		$this->output( "[Board] Migrated {$count} public board messages (private messages skipped for privacy).\n" );
	}

	private function migrateSystemGifts( bool $dryRun ): void {
		$services = MediaWikiServices::getInstance();
		$dbr = $services->getConnectionProvider()->getReplicaDatabase();
		if ( !$dbr->tableExists( 'system_gift', __METHOD__ ) || !$dbr->tableExists( 'user_system_gift', __METHOD__ ) ) {
			$this->output( "[Badges] Legacy system_gift tables not found, skipping.\n" );
			return;
		}

		$achService = new AchievementService();
		if ( !$dryRun ) {
			$achService->ensureBuiltInBadges();
		}

		$gifts = $dbr->newSelectQueryBuilder()
			->select( [ 'gift_id', 'gift_name', 'gift_description' ] )
			->from( 'system_gift' )
			->caller( __METHOD__ )
			->fetchResultSet();

		$giftCount = 0;
		foreach ( $gifts as $g ) {
			$code = 'sp_gift_' . (int)$g->gift_id;
			if ( !$dryRun ) {
				$achService->saveBadgeDefinition( [
					'code' => $code,
					'name' => (string)$g->gift_name,
					'desc' => (string)$g->gift_description,
					'icon' => 'trophy',
					'color' => '#F59E0B',
					'rarity' => 'rare',
					'rule_type' => 'manual',
					'sort' => 200 + (int)$g->gift_id,
				] );
			}
			$giftCount++;
		}

		$userGifts = $dbr->newSelectQueryBuilder()
			->select( [ 'sg_gift_id', 'actor_user' ] )
			->from( 'user_system_gift' )
			->join( 'actor', null, 'actor_id = sg_actor' )
			->where( $dbr->expr( 'actor_user', '!=', null ) )
			->caller( __METHOD__ )
			->fetchResultSet();

		$userFactory = $services->getUserFactory();
		$awardCount = 0;
		foreach ( $userGifts as $ug ) {
			$uid = (int)$ug->actor_user;
			$code = 'sp_gift_' . (int)$ug->sg_gift_id;
			if ( $uid <= 0 ) {
				continue;
			}
			if ( !$dryRun ) {
				$u = $userFactory->newFromId( $uid );
				if ( $u->isRegistered() ) {
					$achService->grantBadge( $u, $code, 0, '从旧版 SocialProfile 迁移' );
				}
			}
			$awardCount++;
		}

		$this->output( "[Badges] Migrated {$giftCount} gift definitions and {$awardCount} user awards.\n" );
	}
}

$maintClass = MigrateFromSocialProfile::class;
require_once RUN_MAINTENANCE_IF_MAIN;
