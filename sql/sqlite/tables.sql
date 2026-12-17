-- HenXSocial SQLite Schema (MediaWiki >= 1.43)

CREATE TABLE IF NOT EXISTS /*_*/henx_social_profile (
  hsp_user_id INTEGER NOT NULL PRIMARY KEY,
  hsp_nickname BLOB NOT NULL DEFAULT '',
  hsp_title BLOB NOT NULL DEFAULT '',
  hsp_bio BLOB NULL,
  hsp_location BLOB NOT NULL DEFAULT '',
  hsp_links_json BLOB NULL,
  hsp_cover_preset BLOB NOT NULL DEFAULT 'aurora',
  hsp_avatar_file BLOB NOT NULL DEFAULT '',
  hsp_avatar_updated BLOB NOT NULL DEFAULT '',
  hsp_pinned_badges BLOB NULL,
  hsp_board_enabled INTEGER NOT NULL DEFAULT 1,
  hsp_muted_users BLOB NULL,
  hsp_updated_at BLOB NOT NULL DEFAULT ''
);

CREATE TABLE IF NOT EXISTS /*_*/henx_social_board (
  hsb_id INTEGER PRIMARY KEY AUTOINCREMENT,
  hsb_owner_id INTEGER NOT NULL,
  hsb_author_id INTEGER NOT NULL,
  hsb_parent_id INTEGER NOT NULL DEFAULT 0,
  hsb_reply_to_user_id INTEGER NOT NULL DEFAULT 0,
  hsb_content BLOB NOT NULL,
  hsb_is_pinned INTEGER NOT NULL DEFAULT 0,
  hsb_is_deleted INTEGER NOT NULL DEFAULT 0,
  hsb_created_at BLOB NOT NULL
);

CREATE INDEX IF NOT EXISTS /*i*/hsb_owner_list ON /*_*/henx_social_board (hsb_owner_id, hsb_parent_id, hsb_is_deleted, hsb_is_pinned, hsb_id);
CREATE INDEX IF NOT EXISTS /*i*/hsb_parent_list ON /*_*/henx_social_board (hsb_parent_id, hsb_is_deleted, hsb_id);
CREATE INDEX IF NOT EXISTS /*i*/hsb_author_time ON /*_*/henx_social_board (hsb_author_id, hsb_created_at);

CREATE TABLE IF NOT EXISTS /*_*/henx_social_badges (
  hsbg_id INTEGER PRIMARY KEY AUTOINCREMENT,
  hsbg_code BLOB NOT NULL,
  hsbg_name BLOB NOT NULL,
  hsbg_desc BLOB NOT NULL,
  hsbg_icon BLOB NOT NULL DEFAULT 'star',
  hsbg_color BLOB NOT NULL DEFAULT '#32ABE2',
  hsbg_rarity BLOB NOT NULL DEFAULT 'common',
  hsbg_rule_type BLOB NOT NULL DEFAULT 'manual',
  hsbg_rule_threshold INTEGER NOT NULL DEFAULT 0,
  hsbg_sort INTEGER NOT NULL DEFAULT 100,
  hsbg_created_at BLOB NOT NULL
);

CREATE UNIQUE INDEX IF NOT EXISTS /*i*/hsbg_code_uniq ON /*_*/henx_social_badges (hsbg_code);

CREATE TABLE IF NOT EXISTS /*_*/henx_social_user_badges (
  hsub_id INTEGER PRIMARY KEY AUTOINCREMENT,
  hsub_user_id INTEGER NOT NULL,
  hsub_badge_code BLOB NOT NULL,
  hsub_granted_by INTEGER NOT NULL DEFAULT 0,
  hsub_reason BLOB NOT NULL DEFAULT '',
  hsub_awarded_at BLOB NOT NULL
);

CREATE UNIQUE INDEX IF NOT EXISTS /*i*/hsub_user_badge_uniq ON /*_*/henx_social_user_badges (hsub_user_id, hsub_badge_code);
CREATE INDEX IF NOT EXISTS /*i*/hsub_badge_code_idx ON /*_*/henx_social_user_badges (hsub_badge_code);
