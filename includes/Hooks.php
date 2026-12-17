<?php

namespace HenXSocial;

use HenXSocial\Pages\UserProfilePage;
use HenXSocial\Services\AchievementService;
use HenXSocial\Services\AvatarService;
use HenXSocial\Services\ContributionService;
use HenXSocial\Services\ProfileService;
use MediaWiki\Hook\TitleIsAlwaysKnownHook;
use MediaWiki\Html\Html;
use MediaWiki\Installer\Hook\LoadExtensionSchemaUpdatesHook;
use MediaWiki\MediaWikiServices;
use MediaWiki\Output\Hook\BeforePageDisplayHook;
use MediaWiki\Output\Hook\OutputPageBodyAttributesHook;
use MediaWiki\Page\Hook\ArticleFromTitleHook;
use MediaWiki\Parser\Hook\ParserFirstCallInitHook;
use MediaWiki\Parser\Parser;
use MediaWiki\Specials\Hook\SoftwareInfoHook;
use MediaWiki\Storage\Hook\PageSaveCompleteHook;
use MediaWiki\Title\Title;

/**
 * Central HookHandlers implementation for HenXSocial (MediaWiki >= 1.43).
 */
class Hooks implements
	ArticleFromTitleHook,
	TitleIsAlwaysKnownHook,
	OutputPageBodyAttributesHook,
	BeforePageDisplayHook,
	LoadExtensionSchemaUpdatesHook,
	PageSaveCompleteHook,
	ParserFirstCallInitHook,
	SoftwareInfoHook
{

	/**
	 * Take over NS_USER root pages (excluding subpages and unregistered users).
	 *
	 * @inheritDoc
	 */
	public function onArticleFromTitle( $title, &$article, $context ): void {
		if ( !$title->inNamespace( NS_USER ) || $title->isSubpage() ) {
			return;
		}
		$request = $context->getRequest();
		$action = $request->getRawVal( 'action' ) ?? 'view';
		if (
			$action !== 'view'
			|| $request->getRawVal( 'diff' ) !== null
			|| $request->getRawVal( 'oldid' ) !== null
			|| $request->getRawVal( 'direction' ) !== null
		) {
			return;
		}

		$userNameUtils = MediaWikiServices::getInstance()->getUserNameUtils();
		if ( !$userNameUtils->isUsable( $title->getText() ) ) {
			return;
		}

		$user = MediaWikiServices::getInstance()->getUserFactory()->newFromName( $title->getText() );
		if ( $user && $user->isRegistered() ) {
			$article = new UserProfilePage( $title );
		}
	}

	/**
	 * Keep registered users' root User: links blue instead of red links.
	 *
	 * @inheritDoc
	 */
	public function onTitleIsAlwaysKnown( $title, &$isKnown ): void {
		if ( !$title->inNamespace( NS_USER ) || $title->isSubpage() ) {
			return;
		}
		$userNameUtils = MediaWikiServices::getInstance()->getUserNameUtils();
		if ( !$userNameUtils->isUsable( $title->getText() ) ) {
			return;
		}
		$user = MediaWikiServices::getInstance()->getUserFactory()->newFromName( $title->getText() );
		if ( $user && $user->isRegistered() ) {
			$isKnown = true;
		}
	}

	/**
	 * Add body class on social profile pages for clean skin integration (HenXSkin etc.).
	 *
	 * @inheritDoc
	 */
	public function onOutputPageBodyAttributes( $out, $skin, &$bodyAttrs ): void {
		$title = $out->getTitle();
		$request = $out->getRequest();
		$action = $request->getRawVal( 'action' ) ?? 'view';
		if (
			$title
			&& $title->inNamespace( NS_USER )
			&& !$title->isSubpage()
			&& $action === 'view'
			&& $request->getRawVal( 'diff' ) === null
			&& $request->getRawVal( 'oldid' ) === null
			&& $request->getRawVal( 'direction' ) === null
		) {
			$bodyAttrs['class'] = trim( ( $bodyAttrs['class'] ?? '' ) . ' hxs-user-profile-page' );
		}
	}

	/**
	 * Ensure HenXSocial styles/scripts are loaded on User: pages and HenXSocial special pages.
	 *
	 * @inheritDoc
	 */
	public function onBeforePageDisplay( $out, $skin ): void {
		$title = $out->getTitle();
		if ( !$title ) {
			return;
		}
		$isSocialPage = ( $title->inNamespace( NS_USER ) && !$title->isSubpage() )
			|| $title->isSpecial( 'HenXSocialSettings' )
			|| $title->isSpecial( 'HenXSocialBadges' )
			|| $title->isSpecial( 'HenXSocialLeaderboard' );

		if ( $isSocialPage ) {
			$out->addModuleStyles( [ 'ext.henxsocial.styles' ] );
			$out->addModules( [ 'ext.henxsocial.scripts' ] );
		}
	}

	/**
	 * Register HenXSocial database tables for maintenance/run.php update.
	 *
	 * @inheritDoc
	 */
	public function onLoadExtensionSchemaUpdates( $updater ): void {
		$dbType = $updater->getDB()->getType();
		if ( $dbType === 'postgres' ) {
			$sqlFile = __DIR__ . '/../sql/postgres/tables.sql';
		} elseif ( $dbType === 'sqlite' ) {
			$sqlFile = __DIR__ . '/../sql/sqlite/tables.sql';
		} else {
			$sqlFile = __DIR__ . '/../sql/tables.sql';
		}

		$updater->addExtensionTable( 'henx_social_profile', $sqlFile );
		$updater->addExtensionTable( 'henx_social_board', $sqlFile );
		$updater->addExtensionTable( 'henx_social_badges', $sqlFile );
		$updater->addExtensionTable( 'henx_social_user_badges', $sqlFile );
	}

	/**
	 * Invalidate contribution cache & evaluate edit achievements after page save.
	 *
	 * @inheritDoc
	 */
	public function onPageSaveComplete( $wikiPage, $user, $summary, $flags, $revisionRecord, $editResult ): void {
		if ( !$user->isRegistered() ) {
			return;
		}
		$services = MediaWikiServices::getInstance();
		$fullUser = $services->getUserFactory()->newFromUserIdentity( $user );
		( new ContributionService() )->invalidateUserCache( $fullUser->getId() );
		( new AchievementService() )->evaluateForUser( $fullUser );

		// Sync root User: page wikitext edits into HenXSocial bio
		if ( !ProfileService::$syncingWikiPage ) {
			$title = $wikiPage->getTitle();
			if ( $title->inNamespace( NS_USER ) && !$title->isSubpage() ) {
				$owner = $services->getUserFactory()->newFromName( $title->getText() );
				if ( $owner && $owner->isRegistered() ) {
					$content = $wikiPage->getContent();
					if ( $content && method_exists( $content, 'getText' ) ) {
						( new ProfileService() )->syncBioFromWikiPage( $owner->getId(), (string)$content->getText() );
					}
				}
			}
		}
	}

	/**
	 * Preload existing HenXSocial bio into the wikitext editor when creating a root User: page.
	 */
	public static function onEditFormPreloadText( string &$text, Title $title ): void {
		if ( $text !== '' || !$title->inNamespace( NS_USER ) || $title->isSubpage() ) {
			return;
		}
		$services = MediaWikiServices::getInstance();
		if ( !$services->getUserNameUtils()->isUsable( $title->getText() ) ) {
			return;
		}
		$owner = $services->getUserFactory()->newFromName( $title->getText() );
		if ( $owner && $owner->isRegistered() ) {
			$profile = ( new ProfileService() )->getProfile( $owner->getId() );
			if ( $profile['bio'] !== '' ) {
				$text = $profile['bio'];
			}
		}
	}

	/**
	 * Register {{#henxavatar:Username|size}} parser function for templates & infoboxes.
	 *
	 * @inheritDoc
	 */
	public function onParserFirstCallInit( $parser ): void {
		$parser->setFunctionHook( 'henxavatar', [ self::class, 'renderAvatarParserFunction' ] );
	}

	/**
	 * Render {{#henxavatar:Username|m|40}} inline avatar HTML.
	 */
	public static function renderAvatarParserFunction( Parser $parser, string $userName = '', string $size = 'm', string $px = '40' ): array {
		$userName = trim( $userName );
		$user = $userName !== ''
			? MediaWikiServices::getInstance()->getUserFactory()->newFromName( $userName )
			: null;
		$uid = ( $user && $user->isRegistered() ) ? $user->getId() : 0;
		$url = ( new AvatarService() )->getAvatarUrl( $uid, $size, $userName );
		$dim = max( 16, min( 256, (int)$px ?: 40 ) );

		$html = Html::element( 'img', [
			'src' => $url,
			'alt' => $userName !== '' ? $userName : 'avatar',
			'class' => 'hxs-inline-avatar',
			'width' => $dim,
			'height' => $dim,
			'loading' => 'lazy',
			'style' => "width:{$dim}px;height:{$dim}px;border-radius:50%;object-fit:cover;vertical-align:middle;",
		] );
		return [ $html, 'noparse' => true, 'isHTML' => true ];
	}

	/**
	 * Register HenXSocial info on Special:Version.
	 *
	 * @inheritDoc
	 */
	public function onSoftwareInfo( &$software ): void {
		$software['[https://henx.sevenluutopia.top/ HenXSocial]'] = '1.1.0';
	}

	/**
	 * Optional Echo notifications registration (safe when Echo is installed).
	 */
	public static function onBeforeCreateEchoEvent(
		array &$notifications,
		array &$notificationCategories,
		array &$icons
	): void {
		$locator = class_exists( '\\MediaWiki\\Extension\\Notifications\\UserLocator' )
			? 'MediaWiki\\Extension\\Notifications\\UserLocator::locateFromEventExtra'
			: 'EchoUserLocator::locateFromEventExtra';

		$icons['henxsocial-achievement'] = [
			'path' => 'HenXSocial/resources/icons/achievement.svg',
		];
		$icons['henxsocial-chat'] = [
			'path' => 'HenXSocial/resources/icons/board-chat.svg',
		];

		$notificationCategories['henxsocial'] = [
			'priority' => 3,
			'tooltip' => 'echo-pref-tooltip-henxsocial',
		];

		$notifications['henxsocial-board-message'] = [
			'category' => 'henxsocial',
			'group' => 'interactive',
			'section' => 'message',
			'icon' => 'henxsocial-chat',
			'presentation-model' => EchoNotifications\BoardMessagePresentationModel::class,
			'bundle' => [
				'web' => true,
				'expandable' => true,
			],
			'user-locators' => [
				[ $locator, [ 'recipient-id' ] ],
			],
		];

		$notifications['henxsocial-board-reply'] = [
			'category' => 'henxsocial',
			'group' => 'interactive',
			'section' => 'message',
			'icon' => 'henxsocial-chat',
			'presentation-model' => EchoNotifications\BoardMessagePresentationModel::class,
			'user-locators' => [
				[ $locator, [ 'recipient-id' ] ],
			],
		];

		$notifications['henxsocial-achievement'] = [
			'category' => 'henxsocial',
			'group' => 'positive',
			'section' => 'alert',
			'icon' => 'henxsocial-achievement',
			'presentation-model' => EchoNotifications\AchievementPresentationModel::class,
			'user-locators' => [
				[ $locator, [ 'recipient-id' ] ],
			],
		];
	}

	public static function onEchoGetBundleRules( $event, &$bundleString ): void {
		if ( $event->getType() === 'henxsocial-board-message' ) {
			$bundleString = 'henxsocial-board-' . ( $event->getExtraParam( 'recipient-id' ) ?? 0 );
		}
	}
}
