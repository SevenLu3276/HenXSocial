-- HenXSocial PostgreSQL Schema (MediaWiki >= 1.43)

CREATE TABLE IF NOT EXISTS henx_social_profile (
  hsp_user_id INT NOT NULL PRIMARY KEY,
  hsp_nickname TEXT NOT NULL DEFAULT '',
  hsp_title TEXT NOT NULL DEFAULT '',
  hsp_bio TEXT NULL,
  hsp_location TEXT NOT NULL DEFAULT '',
  hsp_links_json TEXT NULL,
  hsp_cover_preset TEXT NOT NULL DEFAULT 'aurora',
  hsp_avatar_file TEXT NOT NULL DEFAULT '',
  hsp_avatar_updated TEXT NOT NULL DEFAULT '',
  hsp_pinned_badges TEXT NULL,
  hsp_board_enabled SMALLINT NOT NULL DEFAULT 1,
  hsp_muted_users TEXT NULL,
  hsp_updated_at TEXT NOT NULL DEFAULT ''
);

CREATE TABLE IF NOT EXISTS henx_social_board (
  hsb_id SERIAL PRIMARY KEY,
  hsb_owner_id INT NOT NULL,
  hsb_author_id INT NOT NULL,
  hsb_parent_id INT NOT NULL DEFAULT 0,
  hsb_reply_to_user_id INT NOT NULL DEFAULT 0,
  hsb_content TEXT NOT NULL,
  hsb_is_pinned SMALLINT NOT NULL DEFAULT 0,
  hsb_is_deleted SMALLINT NOT NULL DEFAULT 0,
  hsb_created_at TEXT NOT NULL
);

CREATE INDEX IF NOT EXISTS hsb_owner_list ON henx_social_board (hsb_owner_id, hsb_parent_id, hsb_is_deleted, hsb_is_pinned, hsb_id);
CREATE INDEX IF NOT EXISTS hsb_parent_list ON henx_social_board (hsb_parent_id, hsb_is_deleted, hsb_id);
CREATE INDEX IF NOT EXISTS hsb_author_time ON henx_social_board (hsb_author_id, hsb_created_at);

CREATE TABLE IF NOT EXISTS henx_social_badges (
  hsbg_id SERIAL PRIMARY KEY,
  hsbg_code TEXT NOT NULL UNIQUE,
  hsbg_name TEXT NOT NULL,
  hsbg_desc TEXT NOT NULL,
  hsbg_icon TEXT NOT NULL DEFAULT 'star',
  hsbg_color TEXT NOT NULL DEFAULT '#32ABE2',
  hsbg_rarity TEXT NOT NULL DEFAULT 'common',
  hsbg_rule_type TEXT NOT NULL DEFAULT 'manual',
  hsbg_rule_threshold INT NOT NULL DEFAULT 0,
  hsbg_sort INT NOT NULL DEFAULT 100,
  hsbg_created_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS henx_social_user_badges (
  hsub_id SERIAL PRIMARY KEY,
  hsub_user_id INT NOT NULL,
  hsub_badge_code TEXT NOT NULL,
  hsub_granted_by INT NOT NULL DEFAULT 0,
  hsub_reason TEXT NOT NULL DEFAULT '',
  hsub_awarded_at TEXT NOT NULL,
  UNIQUE (hsub_user_id, hsub_badge_code)
);

CREATE INDEX IF NOT EXISTS hsub_badge_code_idx ON henx_social_user_badges (hsub_badge_code);
