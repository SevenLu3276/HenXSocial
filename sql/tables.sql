-- HenXSocial MySQL / MariaDB Schema (MediaWiki >= 1.43)

CREATE TABLE IF NOT EXISTS /*_*/henx_social_profile (
  hsp_user_id INT UNSIGNED NOT NULL,
  hsp_nickname VARBINARY(100) NOT NULL DEFAULT '',
  hsp_title VARBINARY(100) NOT NULL DEFAULT '',
  hsp_bio BLOB NULL,
  hsp_location VARBINARY(120) NOT NULL DEFAULT '',
  hsp_links_json BLOB NULL,
  hsp_cover_preset VARBINARY(64) NOT NULL DEFAULT 'aurora',
  hsp_avatar_file VARBINARY(255) NOT NULL DEFAULT '',
  hsp_avatar_updated BINARY(14) NOT NULL DEFAULT '',
  hsp_pinned_badges BLOB NULL,
  hsp_board_enabled TINYINT(1) NOT NULL DEFAULT 1,
  hsp_muted_users BLOB NULL,
  hsp_updated_at BINARY(14) NOT NULL DEFAULT '',
  PRIMARY KEY (hsp_user_id)
) /*$wgDBTableOptions*/;

CREATE TABLE IF NOT EXISTS /*_*/henx_social_board (
  hsb_id INT UNSIGNED NOT NULL PRIMARY KEY AUTO_INCREMENT,
  hsb_owner_id INT UNSIGNED NOT NULL,
  hsb_author_id INT UNSIGNED NOT NULL,
  hsb_parent_id INT UNSIGNED NOT NULL DEFAULT 0,
  hsb_reply_to_user_id INT UNSIGNED NOT NULL DEFAULT 0,
  hsb_content BLOB NOT NULL,
  hsb_is_pinned TINYINT(1) NOT NULL DEFAULT 0,
  hsb_is_deleted TINYINT(1) NOT NULL DEFAULT 0,
  hsb_created_at BINARY(14) NOT NULL
) /*$wgDBTableOptions*/;

CREATE INDEX /*i*/hsb_owner_list ON /*_*/henx_social_board (hsb_owner_id, hsb_parent_id, hsb_is_deleted, hsb_is_pinned, hsb_id);
CREATE INDEX /*i*/hsb_parent_list ON /*_*/henx_social_board (hsb_parent_id, hsb_is_deleted, hsb_id);
CREATE INDEX /*i*/hsb_author_time ON /*_*/henx_social_board (hsb_author_id, hsb_created_at);

CREATE TABLE IF NOT EXISTS /*_*/henx_social_badges (
  hsbg_id INT UNSIGNED NOT NULL PRIMARY KEY AUTO_INCREMENT,
  hsbg_code VARBINARY(64) NOT NULL,
  hsbg_name VARBINARY(120) NOT NULL,
  hsbg_desc BLOB NOT NULL,
  hsbg_icon VARBINARY(255) NOT NULL DEFAULT 'star',
  hsbg_color VARBINARY(32) NOT NULL DEFAULT '#32ABE2',
  hsbg_rarity VARBINARY(32) NOT NULL DEFAULT 'common',
  hsbg_rule_type VARBINARY(32) NOT NULL DEFAULT 'manual',
  hsbg_rule_threshold INT UNSIGNED NOT NULL DEFAULT 0,
  hsbg_sort INT NOT NULL DEFAULT 100,
  hsbg_created_at BINARY(14) NOT NULL
) /*$wgDBTableOptions*/;

CREATE UNIQUE INDEX /*i*/hsbg_code_uniq ON /*_*/henx_social_badges (hsbg_code);

CREATE TABLE IF NOT EXISTS /*_*/henx_social_user_badges (
  hsub_id INT UNSIGNED NOT NULL PRIMARY KEY AUTO_INCREMENT,
  hsub_user_id INT UNSIGNED NOT NULL,
  hsub_badge_code VARBINARY(64) NOT NULL,
  hsub_granted_by INT UNSIGNED NOT NULL DEFAULT 0,
  hsub_reason VARBINARY(255) NOT NULL DEFAULT '',
  hsub_awarded_at BINARY(14) NOT NULL
) /*$wgDBTableOptions*/;

CREATE UNIQUE INDEX /*i*/hsub_user_badge_uniq ON /*_*/henx_social_user_badges (hsub_user_id, hsub_badge_code);
CREATE INDEX /*i*/hsub_badge_code_idx ON /*_*/henx_social_user_badges (hsub_badge_code);
