<div align="center">

# HenXSocial

**面向现代 MediaWiki（1.43+）的轻量级、零外部依赖五合一社交扩展。**

[![MediaWiki](https://img.shields.io/badge/MediaWiki-1.43%2B-006699?logo=mediawiki&logoColor=white)](https://www.mediawiki.org/wiki/Extension:HenXSocial/zh)
[![PHP](https://img.shields.io/badge/PHP-8.1%2B-777BB4?logo=php&logoColor=white)](https://www.php.net/)
[![License](https://img.shields.io/badge/License-GPL--2.0--or--later-22c55e)](LICENSE)
[![CI](https://github.com/SevenLu3276/HenXSocial/actions/workflows/ci.yml/badge.svg)](https://github.com/SevenLu3276/HenXSocial/actions/workflows/ci.yml)
[![MediaWiki.org](https://img.shields.io/badge/文档-MediaWiki.org-3366cc?logo=wikipedia&logoColor=white)](https://www.mediawiki.org/wiki/Extension:HenXSocial/zh)

[English](README.md) | **简体中文**

<br>

<img src="docs/preview-zh.jpg" alt="HenXSocial 用户主页预览" width="920">

*集高清头像裁剪、2K 超清头图、Wikitext 双向同步简介、自由自定义外链、楼中楼留言板、成就勋章与 365 天贡献热力图于一体。*

</div>

---

## 模块一览

**HenXSocial** 以零外部前端框架依赖，在一个扩展内提供统一视觉风格的高清头像、2K 头图、Wikitext 主页、楼中楼留言板、成就勋章与贡献热力图：

| 模块 / 特性 | 核心能力 |
| :--- | :--- |
| **高清头像 + 在线裁剪** | `512 / 256 / 128px` WebP/PNG + HTML5 Canvas 拖拽/缩放/触屏裁剪 + 极简线条默认人像 SVG |
| **2K Retina 自定义头图** | 自适应最高 `2400×600`（4:1）单次高画质编码 + 7 款内置渐变背景 |
| **Wikitext 个人主页** | 与原生 `User:` 源码双向同步；完整保留用户子页面与 `?diff=` / `?oldid=` / `?action=history` 视图 |
| **自由自定义社交链接** | 支持动态增删最多 12 项外链或联系方式静态标签 |
| **楼中楼双层留言板** | 二级回复、置顶、软删除、拉黑列表、发言冷却、可选 Echo 通知与服务端审核钩子 |
| **成就勋章与百级分档体系** | 内置 12 枚多语言勋章 + 非线性 Lv.1–100+ 曲线与 7 档亮/暗色阶 + `Special:HenXSocialBadges` 在线管理后台 |
| **365 天贡献热力图 & 榜单** | GitHub 风格交互热力图 + 多周期 `Special:HenXSocialLeaderboard`（直查 `revision`/`actor` 表） |
| **暗黑模式 & 多皮肤适配** | 原生适配 Vector 2022、Citizen、MinervaNeue 及自定义皮肤的亮/暗主题 |
| **Wiki 农场友好 (`FileBackend`)** | 默认复用 `LocalRepo` 的 `public` 区，单机、Swift/S3 农场（如 Miraheze）与 `img_auth.php` 均开箱即用 |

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
- **动态自定义社交链接编辑器**：支持自由增删最多 **12** 项链接或联系方式（`https://` 自动识别为可点击外链，QQ/微信号/群号自动渲染为静态标签，严格防 XSS 与协议绕过）；主页点「编辑资料」直达一站式 `Special:HenXSocialSettings` 设置页。

### 3. 楼中楼双层留言板
- 支持主楼留言、二级楼中楼回复、置顶/取消置顶、软删除、个人拉黑列表、关闭留言板、发言冷却限频，并可选接入 **Echo 通知**。
- 暴露 `HenXSocialBeforeContentSave` 服务端审核钩子，可零侵入对接敏感词库或 AI 自动审核扩展。

### 4. 成就勋章与百级分档系统
- 内置 12 枚全本地化里程碑勋章（支持 `zh-hans`、`zh-hant`、`en`），在编辑、建页、换头像、留言、注册天数达标时自动解锁；主页头部可自由展示最多 5 枚已解锁勋章。
- 内置平滑非线性 **Lv.1–100+ 升级曲线**与 **7 档克制的亮/暗色阶**（自动联动等级胶囊、经验条与社区排行榜）。
- 一体化 `Special:HenXSocialBadges` 管理员后台（`henxsocial-manage` 权限）：既可自定义勋章规则与手动颁发/撤销，也支持**直接在特殊页可视化定制等级曲线与最多 50 档自定义等级头衔**（自动写入 `MediaWiki:HenXSocial-levels.json` 并全站即时生效，无需修改 `LocalSettings.php`）。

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
| `$wgHenXSocialLevelTitles` | `[]` | 可选 `LocalSettings.php` 兜底等级头衔映射（优先使用管理员在 `Special:HenXSocialBadges` 特殊页保存的在线配置）。 |
| `$wgHenXSocialLevelStepIncrement` | `300` | 可选 `LocalSettings.php` 兜底的 10 级以上每级递增经验（亦可在 `Special:HenXSocialBadges` 在线调整，设 `0` 为线性）。 |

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
<summary><strong>🚚 从 SocialProfile 迁移数据</strong></summary>

内置命令行迁移脚本，可导入已有的 SocialProfile 头像、基础资料、公开留言板（出于隐私保护自动跳过私信）及系统礼物：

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
