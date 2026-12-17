<div align="center">

# HenXSocial

**面向现代 MediaWiki 的轻量级、零外部依赖五合一社交扩展 — 告别 2008 年画风的 SocialProfile。**

[![MediaWiki](https://img.shields.io/badge/MediaWiki-1.43%2B-006699?logo=mediawiki&logoColor=white)](https://www.mediawiki.org/wiki/Extension:HenXSocial/zh)
[![PHP](https://img.shields.io/badge/PHP-8.1%2B-777BB4?logo=php&logoColor=white)](https://www.php.net/)
[![License](https://img.shields.io/badge/License-GPL--2.0--or--later-22c55e)](LICENSE)
[![CI](https://github.com/SevenLu3276/HenXSocial/actions/workflows/ci.yml/badge.svg)](https://github.com/SevenLu3276/HenXSocial/actions/workflows/ci.yml)
[![MediaWiki.org](https://img.shields.io/badge/文档-MediaWiki.org-3366cc?logo=wikipedia&logoColor=white)](https://www.mediawiki.org/wiki/Extension:HenXSocial/zh)

[English](README.md) | **简体中文**

<br>

<img src="docs/preview-profile-zh.jpg" alt="HenXSocial 用户主页预览" width="920">

*集高清头像裁剪、2K 超清头图、Wikitext 双向同步简介、自由自定义外链、楼中楼留言板、成就勋章与 365 天贡献热力图于一体。*

</div>

---

## 为什么选择 HenXSocial？

传统的 `SocialProfile` 停留在十多年前的界面与架构：75px 糊头像、不支持自定义头图与暗黑模式、安装繁琐、写死本地磁盘。**HenXSocial** 用一个干净的扩展全部现代化重构：

| 核心能力 | HenXSocial | 传统 SocialProfile |
| :--- | :---: | :---: |
| **高清头像 + 在线拖拽裁剪** | ✅ `512 / 256 / 128px` WebP/PNG | ❌ 固定 `75px` 糊图 |
| **2K Retina 自定义主页头图** | ✅ 最高 `2400×600` + 7 款内置渐变 | ❌ 不支持 |
| **Wikitext 简介双向同步** | ✅ 原生 `User:` 源码互通（保留差异/历史） | ❌ 割裂且不支持 Wikitext |
| **自由自定义社交链接** | ✅ 最多 12 项外链或联系方式标签 | ❌ 写死几个旧平台框 |
| **365 天贡献热力图 & 榜单** | ✅ GitHub 风格交互热力图 + 多维度榜单 | ❌ 无 |
| **暗黑模式 & 多皮肤兼容** | ✅ Vector 2022 / Citizen / Minerva / HenXSkin | ❌ 样式错乱 |
| **Wiki 农场 / 云存储 (`FileBackend`)** | ✅ 本地磁盘、Swift、S3、`img_auth.php`、Miraheze | ❌ 仅限本地磁盘 |
| **服务端内容审核 / AI 鉴黄钩子** | ✅ `HenXSocialBeforeContentSave` 钩子 | ❌ 无 |
| **零外部前端框架依赖** | ✅ 纯原生 JS & CSS，极速加载 | ⚠️ 历史包袱重 |

---

## 五大核心功能

### 1. 高清头像与 2K Retina 主页头图（`FileBackend`）
- 内置零依赖 HTML5 Canvas 在线裁剪器（拖拽、缩放、触屏友好），开启高质量重采样与单次 WebP/PNG 编码。
- 头像输出 `512 / 256 / 128px`，主页头图自适应最高 **`2400×600`（4:1 2K 超清）**；统一经由 MediaWiki 原生 **`LocalRepo` / `FileBackend`** 存取，单机与 Swift/S3 农场（如 Miraheze）开箱即用。
- 极简柔顺线条风格默认人像 SVG（访客柔和冷灰，已登录用户按用户名生成 8 组现代渐变）。
- 无冲突兼容全局 `\wAvatar` 接口（零改动适配 `CommentStreams` 与 `HenXSkin` 顶栏头像），并提供 `{{#henxavatar:用户名|m|48}}` 解析器函数。

### 2. 现代 Wikitext 个人主页
- 自动接管 `User:用户名` 根页面，同时完整保留用户子页面（如 `User:用户名/common.css`）及原生的 `?diff=` 差异对比、`?oldid=` 历史版本、`?action=history` 视图。
- 个人简介与用户页原生 Wikitext 源码**双向同步**（点编辑源代码自动预填简介，保存源码自动回写并以 MediaWiki 原生解析器渲染）。
- **动态自定义社交链接编辑器**：支持自由增删最多 **12** 项链接或联系方式（`https://` 自动识别为可点击外链，QQ/微信号/群号自动渲染为静态标签，严格防 XSS 与协议绕过）。

### 3. 楼中楼双层留言板
- 支持主楼留言、二级楼中楼回复、置顶/取消置顶、软删除、个人拉黑列表、关闭留言板、发言冷却限频，并可选接入 **Echo 通知**。
- 暴露 `HenXSocialBeforeContentSave` 服务端审核钩子，可零侵入对接敏感词库或 AI 自动审核扩展。

### 4. 成就与勋章系统
- 内置 12 枚全本地化里程碑勋章（支持 `zh-hans`、`zh-hant`、`en`），在编辑、建页、换头像、留言、注册天数达标时自动解锁。
- 提供 `Special:HenXSocialBadges` 管理员后台（`henxsocial-manage` 权限），支持新建自定义规则勋章、活动限定勋章及手动颁发/撤销。
- 用户可在主页头部自由展示最多 5 枚已解锁勋章。

### 5. 贡献热力图与社区排行榜
- 直查 MediaWiki 原生 `revision` / `actor` 表（结合 `WANObjectCache` 缓存与保存自动失效），数据零漂移。
- 交互式 365 天 GitHub 风格编辑热力图，带月份/星期坐标轴与悬停/点击实时明细。
- `Special:HenXSocialLeaderboard` 排行榜，支持总榜、近 30 天、近 7 天、成就榜切换。

---

## 三步快速安装

1. **克隆**到 `extensions/HenXSocial` 目录：
   ```bash
   git clone https://github.com/SevenLu3276/HenXSocial.git extensions/HenXSocial
   ```
2. **启用**：在 `LocalSettings.php` 中加入：
   ```php
   wfLoadExtension( 'HenXSocial' );
   ```
3. **建表**：运行 MediaWiki 数据库更新脚本（支持 MySQL/MariaDB、PostgreSQL、SQLite）：
   ```bash
   php maintenance/run.php update --quick
   ```

---

## 配置项

| 配置变量 | 默认值 | 说明 |
| :--- | :--- | :--- |
| `$wgHenXSocialFileBackend` | `''` | 可选专用 `FileBackend` 名称。留空（推荐）自动复用 `LocalRepo` 的 `public` 区，单机、Swift/S3 农场与 `img_auth.php` 私有站均免配置可用。 |
| `$wgHenXSocialAvatarMaxBytes` | `5242880`（5 MB） | 头像最大上传字节数（头图上限 12 MB）。 |
| `$wgHenXSocialAvatarSizes` | `[ 'l' => 512, 'm' => 256, 's' => 128 ]` | 头像输出尺寸（像素）。 |
| `$wgHenXSocialBoardMaxLength` | `1000` | 单条留言/回复最大字数。 |
| `$wgHenXSocialBoardCooldownSeconds` | `10` | 普通用户发言冷却间隔（秒）。 |
| `$wgHenXSocialMaxPinnedBadges` | `5` | 主页头部最多固定展示的勋章数。 |
| `$wgHenXSocialBoardPageSize` | `15` | 留言板每页加载的主楼条数。 |

---

<details>
<summary><strong>🔌 接入自定义内容审核 / AI 审查（<code>HenXSocialBeforeContentSave</code>）</strong></summary>

在任意外部审核扩展中监听 `HenXSocialBeforeContentSave` 即可在写入数据库前拦截违规留言、回复、简介或链接：

```php
public static function onHenXSocialBeforeContentSave(
	\MediaWiki\User\User $actor,
	string $scene, // 'board_message' | 'board_reply' | 'profile_bio'
	string $text,
	\MediaWiki\Status\Status &$status,
	array $context
): bool {
	if ( /* 命中审核拦截 */ ) {
		$status->fatal( 'rawmessage', '向用户展示的拦截原因' );
		return false;
	}
	return true;
}
```

</details>

<details>
<summary><strong>🚚 从旧版 SocialProfile 一键迁移</strong></summary>

内置命令行迁移脚本，可迁移旧版头像、基础资料、公开留言板（出于隐私保护自动跳过私信）及系统礼物：

```bash
php maintenance/run.php HenXSocial:migrateFromSocialProfile --dry-run
php maintenance/run.php HenXSocial:migrateFromSocialProfile --avatars-dir=/path/to/images/avatars
```

</details>

<details>
<summary><strong>🛡️ 安全与防注入设计</strong></summary>

- **零手拼 SQL**：全量采用 MediaWiki `QueryBuilder` 参数化绑定，杜绝 SQL 注入。
- **纵深防 XSS / 协议绕过**：所有输出严格转义；个人简介走 MediaWiki 核心 `Parser`；自定义链接与勋章图标严格拦截 `javascript:` / `data:` / 控制符 / 双向欺骗字符与协议相对路径；头像与头图经 PHP GD 重绘清除 EXIF 及多态载荷。
- **CSRF 与越权防护**：所有写操作强制 `POST` + MediaWiki CSRF `editToken`、封禁检查与本人/版主权限校验。

</details>

---

## 文档与反馈

- **MediaWiki.org 官方扩展页**：[Extension:HenXSocial/zh](https://www.mediawiki.org/wiki/Extension:HenXSocial/zh)（[English](https://www.mediawiki.org/wiki/Extension:HenXSocial)）
- **问题反馈与建议**：[GitHub Issues](https://github.com/SevenLu3276/HenXSocial/issues)

如果 **HenXSocial** 让你的 MediaWiki 社区更好看、更好用，欢迎点一颗 **⭐ Star** 支持！

---

## 开源协议

基于 **GNU General Public License v2.0 or later** (`GPL-2.0-or-later`) 协议开源，详见 [LICENSE](LICENSE)。
