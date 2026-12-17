# HenXSocial

A modern, lightweight, **5-in-1 social extension for MediaWiki (>= 1.43)** designed for single-server wikis and multi-tenant wiki farms (such as **Miraheze**).

> Built as a clean, modern replacement for legacy SocialProfile with zero external JS dependencies, native MediaWiki `FileBackend` storage, full dark-mode support across skins (Vector 2022, Citizen, MinervaNeue, HenXSkin), and full i18n (`en`, `zh-hans`, `zh-hant`, `qqq`).

---

## Features

1. **HD Avatars & Custom Profile Covers (`FileBackend`)**
   - Zero-dependency interactive HTML5 Canvas cropper (drag + zoom + touch support).
   - Stores square `512 / 256 / 128px` avatars and `1200×300` cover banners via MediaWiki's **`LocalRepo` `public` zone / `FileBackend`** (works out of the box on Swift / S3 wiki farms like Miraheze, `img_auth.php` private wikis, and single-server `FSFileBackend` with zero extra container ACL setup).
   - Automatic WebP encoding with PNG fallback + minimalist line-art SVG silhouette avatar when default.
   - Collision-safe `\wAvatar` compatibility shim (`getAvatarURL`, `getAvatarImage`, `isDefault`) for skins & extensions such as `CommentStreams`, plus `{{#henxavatar:Username|m|48}}` parser function.
2. **Modern Wikitext User Profile Pages**
   - Cleanly renders root `User:Username` pages (leaving user subpages such as `User:Username/common.css` completely untouched).
   - Bidirectional sync between the profile **About** card and the user's native `User:Username` wikitext source (`action=edit` preloads existing bio; saving wikitext updates the card with full MediaWiki parser output).
   - 7 built-in gradient cover presets + custom cropped banner images, level/EXP progress bar, pinned showcase badges, and external links.
3. **Threaded 2-Level Message Board**
   - Supports top-level posts, 2-level nested replies, pin/unpin, soft-delete, per-user mute/blocklist, board toggle, cooldown throttling, and Echo notifications.
   - Exposes the backend `HenXSocialBeforeContentSave` hook so moderation / AI audit extensions can inspect and reject content server-side.
4. **Achievements & Badges**
   - 12 built-in localized milestone achievements auto-evaluated on edit/avatar/board milestones.
   - `Special:HenXSocialBadges` admin console (`henxsocial-manage` right) for custom rules or manual event badge grants/revocations.
   - Users can pin up to 5 unlocked badges to their profile header.
5. **Contribution Analytics & Leaderboard**
   - Directly queries MediaWiki's `revision` and `actor` tables (cached via `WANObjectCache`, invalidated on `PageSaveComplete`) — zero drift.
   - Interactive 365-day GitHub-style contribution heatmap with month/weekday axes and hover/tap daily readout.
   - `Special:HenXSocialLeaderboard` with All-Time, 30-day, 7-day, and Most Badges rankings.

---

## Installation

1. Clone or copy this repository into `extensions/HenXSocial`:
   ```bash
   git clone https://github.com/SevenLu3276/HenXSocial.git extensions/HenXSocial
   ```
2. Load the extension in `LocalSettings.php`:
   ```php
   wfLoadExtension( 'HenXSocial' );
   ```
3. Run the database schema updater (supports MySQL/MariaDB, PostgreSQL, and SQLite):
   ```bash
   php maintenance/run.php update --quick
   ```

---

## Configuration

| Variable | Default | Description |
| :--- | :--- | :--- |
| `$wgHenXSocialFileBackend` | `''` | Optional dedicated MediaWiki `FileBackend` name. Empty string (recommended) automatically delegates to `LocalRepo`'s `public` zone (`$wgUploadDirectory/henxsocial/` on single-server, `local-public/henxsocial/` on Swift/S3 wiki farms, or `img_auth.php` on private wikis). |
| `$wgHenXSocialAvatarMaxBytes` | `5242880` (5 MB) | Maximum upload size in bytes for avatars. |
| `$wgHenXSocialAvatarSizes` | `[ 'l' => 512, 'm' => 256, 's' => 128 ]` | Output square sizes in pixels. |
| `$wgHenXSocialBoardMaxLength` | `1000` | Max characters per board message/reply. |
| `$wgHenXSocialBoardCooldownSeconds` | `10` | Minimum seconds between posts for non-moderators. |
| `$wgHenXSocialMaxPinnedBadges` | `5` | Max showcase badges pinned on profile header. |
| `$wgHenXSocialBoardPageSize` | `15` | Top-level board messages per page. |

### Wiki Farm / Miraheze Example

```php
// Works out of the box using LocalRepo's existing public Swift/S3 zone (zero container ACL setup needed):
wfLoadExtension( 'HenXSocial' );

// Or optionally point to a dedicated custom FileBackend container:
// $wgHenXSocialFileBackend = 'custom-swift-backend';
```

---

## Content Moderation Hook (`HenXSocialBeforeContentSave`)

Other extensions can hook into `HenXSocialBeforeContentSave` before any board message, reply, or profile bio is persisted:

```php
public static function onHenXSocialBeforeContentSave(
	\MediaWiki\User\User $actor,
	string $scene, // 'board_message' | 'board_reply' | 'profile_bio'
	string $text,
	\MediaWiki\Status\Status &$status,
	array $context
): bool {
	if ( /* content rejected */ ) {
		$status->fatal( 'rawmessage', 'Rejection reason shown to the user' );
		return false;
	}
	return true;
}
```

---

## Migration from SocialProfile

A CLI maintenance script is included to migrate legacy avatars, profiles, public board messages (private DMs are skipped for privacy), and system gifts:

```bash
php maintenance/run.php HenXSocial:migrateFromSocialProfile --dry-run
php maintenance/run.php HenXSocial:migrateFromSocialProfile --avatars-dir=/path/to/images/avatars
```

---

## License

Licensed under the **GNU General Public License v2.0 or later** (`GPL-2.0-or-later`). See [LICENSE](LICENSE).
