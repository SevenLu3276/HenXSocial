<div align="center">

# HenXSocial

**A modern, zero-dependency, 5-in-1 social extension for MediaWiki — built to replace legacy SocialProfile.**

[![MediaWiki](https://img.shields.io/badge/MediaWiki-1.43%2B-006699?logo=mediawiki&logoColor=white)](https://www.mediawiki.org/wiki/Extension:HenXSocial)
[![PHP](https://img.shields.io/badge/PHP-8.1%2B-777BB4?logo=php&logoColor=white)](https://www.php.net/)
[![License](https://img.shields.io/badge/License-GPL--2.0--or--later-22c55e)](LICENSE)
[![CI](https://github.com/SevenLu3276/HenXSocial/actions/workflows/ci.yml/badge.svg)](https://github.com/SevenLu3276/HenXSocial/actions/workflows/ci.yml)
[![MediaWiki.org](https://img.shields.io/badge/Docs-MediaWiki.org-3366cc?logo=wikipedia&logoColor=white)](https://www.mediawiki.org/wiki/Extension:HenXSocial)

**English** | [简体中文](README.zh-CN.md)

<br>

<img src="docs/preview-profile-en.jpg" alt="HenXSocial User Profile Preview" width="920">

*Clean, responsive user profile card with HD avatars, 2K Retina cover banners, bidirectional Wikitext bios, pinned badges, threaded board, and 365-day contribution heatmap.*

</div>

---

## Why HenXSocial?

Legacy `SocialProfile` was designed in 2008 and carries heavy UI, multi-module setup, 75px blurry avatars, and local-disk assumptions. **HenXSocial** brings MediaWiki user pages into the modern web in a single lightweight extension:

| Capability | HenXSocial | Legacy SocialProfile |
| :--- | :---: | :---: |
| **HD Avatars + Built-in Canvas Cropper** | ✅ `512 / 256 / 128px` WebP/PNG + drag/zoom | ❌ `75px` fixed uploads |
| **2K Retina Custom Cover Banners** | ✅ Up to `2400×600` + 7 gradient presets | ❌ Not supported |
| **Wikitext Bio Bidirectional Sync** | ✅ Native `User:` sync (`diff`/`oldid` preserved) | ❌ Separate plain-text fields |
| **Custom Social Links & Contacts** | ✅ Up to 12 freeform URLs or contact badges | ❌ Hardcoded legacy fields |
| **365-Day Contribution Heatmap** | ✅ GitHub-style SVG heatmap + leaderboard | ❌ Not included |
| **Dark Mode & Multi-Skin Ready** | ✅ Vector 2022, Citizen, MinervaNeue, HenXSkin | ❌ Legacy table styling |
| **Wiki Farm / Cloud Storage (`FileBackend`)** | ✅ Local, Swift, S3, `img_auth.php`, Miraheze | ❌ Local filesystem only |
| **Server-Side Moderation / AI Audit Hook** | ✅ `HenXSocialBeforeContentSave` hook | ❌ Not built in |
| **Zero External JS Frameworks** | ✅ Pure vanilla JS & CSS (~0 external deps) | ⚠️ Heavy legacy scripts |

---

## 5-in-1 Features

### 1. HD Avatars & 2K Retina Cover Banners (`FileBackend`)
- Zero-dependency HTML5 Canvas cropper (drag, zoom, touch) with high-quality sampling and single-pass WebP/PNG encoding.
- Stores `512 / 256 / 128px` avatars and up to **`2400×600` (4:1 2K Retina)** cover banners via MediaWiki's native **`LocalRepo` / `FileBackend`** (works out of the box on single servers, Swift/S3 wiki farms like Miraheze, and `img_auth.php` private wikis).
- Refined minimalist line-art SVG silhouette default avatars (neutral slate for guests, deterministic modern gradients for registered users).
- Collision-safe `\wAvatar` compatibility shim (`getAvatarURL`, `getAvatarImage`, `isDefault`) for skins & extensions like `CommentStreams`, plus `{{#henxavatar:Username|m|48}}` parser function.

### 2. Modern Wikitext User Profile Pages
- Takes over root `User:Username` views while leaving user subpages (`User:Username/common.css`, sandboxes) and native `?diff=` / `?oldid=` / `?action=history` views completely untouched.
- Bidirectional sync between the **About** card and the user's native `User:Username` wikitext source (`action=edit` preloads existing bio; saving wikitext updates the card with full MediaWiki parser output).
- Dynamic **Custom Links & Contacts** editor supporting up to **12** user-defined items (clickable `https://` links or static handle/ID badges, strictly sanitized against XSS and protocol spoofing).

### 3. Threaded 2-Level Message Board
- Top-level posts, 2-level threaded replies, pin/unpin, soft-delete, per-user mute/blocklist, board toggle, cooldown throttling, and optional **Echo** notifications.
- Built-in `HenXSocialBeforeContentSave` hook lets moderation or AI audit extensions inspect and reject posts/bios server-side.

### 4. Achievements & Badges
- 12 built-in localized milestone achievements (`en`, `zh-hans`, `zh-hant`, `qqq`) evaluated automatically on edits, new pages, avatar uploads, board posts, and account tenure.
- `Special:HenXSocialBadges` admin console (`henxsocial-manage` right) to define custom auto-rule or manual event badges and grant/revoke them anytime.
- Pin up to 5 unlocked badges right onto the profile header.

### 5. Contribution Analytics & Leaderboard
- Queries MediaWiki's native `revision` and `actor` tables directly (cached via `WANObjectCache`, invalidated on `PageSaveComplete`) — zero drift.
- Interactive 365-day GitHub-style contribution heatmap with month/weekday axes and live hover/tap daily readout.
- `Special:HenXSocialLeaderboard` with **All-Time**, **30-Day**, **7-Day**, and **Most Badges** rankings.

---

## Quick Start

1. **Clone** into `extensions/HenXSocial`:
   ```bash
   git clone https://github.com/SevenLu3276/HenXSocial.git extensions/HenXSocial
   ```
2. **Enable** in `LocalSettings.php`:
   ```php
   wfLoadExtension( 'HenXSocial' );
   ```
3. **Run** the database updater (supports MySQL/MariaDB, PostgreSQL, and SQLite):
   ```bash
   php maintenance/run.php update --quick
   ```

> **Note for Wiki Farms / Miraheze:** Works out of the box with zero extra ACL setup by delegating to `LocalRepo`'s existing `public` zone. Optionally set `$wgHenXSocialFileBackend` to a dedicated `FileBackend` name.

---

## Configuration

| Variable | Default | Description |
| :--- | :--- | :--- |
| `$wgHenXSocialFileBackend` | `''` | Optional dedicated MediaWiki `FileBackend` name. Empty string (recommended) automatically uses `LocalRepo`'s `public` zone (local FS, Swift/S3, or `img_auth.php`). |
| `$wgHenXSocialAvatarMaxBytes` | `5242880` (5 MB) | Maximum upload size in bytes for avatars (covers allow up to 12 MB). |
| `$wgHenXSocialAvatarSizes` | `[ 'l' => 512, 'm' => 256, 's' => 128 ]` | Output square avatar sizes in pixels. |
| `$wgHenXSocialBoardMaxLength` | `1000` | Max characters per board message or reply. |
| `$wgHenXSocialBoardCooldownSeconds` | `10` | Minimum seconds between posts for non-moderators. |
| `$wgHenXSocialMaxPinnedBadges` | `5` | Max showcase badges pinned on the profile header. |
| `$wgHenXSocialBoardPageSize` | `15` | Top-level board messages per page. |

---

<details>
<summary><strong>🔌 Content Moderation Hook (<code>HenXSocialBeforeContentSave</code>)</strong></summary>

Hook into `HenXSocialBeforeContentSave` to run custom spam filters or AI moderation before any board message, reply, or profile bio/links update is saved:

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

</details>

<details>
<summary><strong>🚚 Migrating from Legacy SocialProfile</strong></summary>

A CLI maintenance script is included to migrate legacy avatars, profiles, public board messages (private DMs are skipped for privacy), and system gifts:

```bash
php maintenance/run.php HenXSocial:migrateFromSocialProfile --dry-run
php maintenance/run.php HenXSocial:migrateFromSocialProfile --avatars-dir=/path/to/images/avatars
```

</details>

<details>
<summary><strong>🛡️ Security Architecture</strong></summary>

- **Zero raw SQL**: 100% MediaWiki `QueryBuilder` parameterized queries across MySQL, PostgreSQL, and SQLite.
- **Strict Anti-XSS & Scheme Guards**: All server/client outputs escaped, Wikitext rendered through MediaWiki's core `Parser`, custom links & badge icons strictly validated against `javascript:` / `data:` / protocol-relative / control-char / bidi spoofing payloads, and uploaded images re-encoded through PHP GD to strip EXIF/polyglots.
- **CSRF & Access Control**: All mutating endpoints enforce `POST`, MediaWiki CSRF `editToken`, block checks, and owner/moderator rights.

</details>

---

## Documentation & Support

- **MediaWiki.org Manual**: [Extension:HenXSocial](https://www.mediawiki.org/wiki/Extension:HenXSocial) ([中文文档](https://www.mediawiki.org/wiki/Extension:HenXSocial/zh))
- **Bug Reports & Feature Requests**: [GitHub Issues](https://github.com/SevenLu3276/HenXSocial/issues)

If **HenXSocial** helps modernize your MediaWiki community, please consider giving this repository a **⭐ Star**!

---

## License

Licensed under the **GNU General Public License v2.0 or later** (`GPL-2.0-or-later`). See [LICENSE](LICENSE).
