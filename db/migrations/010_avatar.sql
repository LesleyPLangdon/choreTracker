-- Avatar and shop (Phase 6, part 1).
-- Game points are their own add-only history, kept out of ledger_entries so they never reach buckets, goals,
-- rewards, payouts, or the rule about which currencies a kid sees. Nothing existing is changed or removed.

-- The parent's per-kid switch. DEFAULT 0 = every kid already in the database starts OFF; the app turns it on for
-- new kids. avatar_enabled_at is when it was FIRST turned on (never cleared): only approvals after that count.
ALTER TABLE kids
  ADD COLUMN avatar_enabled    TINYINT(1) NOT NULL DEFAULT 0 AFTER avatar,
  ADD COLUMN avatar_enabled_at DATETIME   NULL AFTER avatar_enabled;

-- NULL = follow the default (a points chore gives its points; other chores give none). A number = a parent typed it.
ALTER TABLE chores ADD COLUMN game_points INT UNSIGNED NULL AFTER currency;

-- game_points: snapshot when the to-do was made. counts_for_day: the household day this approval counts toward rank.
ALTER TABLE chore_instances
  ADD COLUMN game_points    INT UNSIGNED NULL AFTER currency,
  ADD COLUMN counts_for_day DATE NULL AFTER game_points,
  ADD KEY idx_instances_kid_counts (kid_id, counts_for_day);

-- Fill in the new column on to-dos that already exist, so an open points chore gives its points.
UPDATE chore_instances SET game_points = value WHERE currency = 'points';

CREATE TABLE kid_purchases (
  id                    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  kid_id                BIGINT UNSIGNED NOT NULL,
  item_key              VARCHAR(60) NOT NULL,          -- a catalog key, or 'fantasy'
  price                 INT UNSIGNED NOT NULL,         -- what was paid, so a later price change never affects a refund
  purchased_at          DATETIME NOT NULL,
  refunded_at           DATETIME NULL,
  refunded_by_parent_id BIGINT UNSIGNED NULL,
  PRIMARY KEY (id),
  KEY idx_purchases_kid (kid_id, refunded_at),
  CONSTRAINT fk_purchases_kid FOREIGN KEY (kid_id) REFERENCES kids (id) ON DELETE CASCADE,
  CONSTRAINT fk_purchases_parent FOREIGN KEY (refunded_by_parent_id) REFERENCES parents (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE game_point_entries (
  id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  kid_id            BIGINT UNSIGNED NOT NULL,
  amount            INT NOT NULL,                      -- signed
  entry_type        VARCHAR(20) NOT NULL,              -- earn, earn_undone, purchase, refund, adjust
  chore_instance_id BIGINT UNSIGNED NULL,
  purchase_id       BIGINT UNSIGNED NULL,
  note              VARCHAR(200) NULL,
  parent_id         BIGINT UNSIGNED NULL,
  created_at        DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_game_points_kid (kid_id, id),
  KEY idx_game_points_instance (chore_instance_id),
  CONSTRAINT fk_game_points_kid FOREIGN KEY (kid_id) REFERENCES kids (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Things a kid has reached: 'avatar', 'gift:<item>', 'rank:<n>', 'star:<n>'. revoked_at: a parent lowered the rank.
CREATE TABLE kid_milestones (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  kid_id     BIGINT UNSIGNED NOT NULL,
  milestone  VARCHAR(70) NOT NULL,
  reached_at DATETIME NOT NULL,
  seen_at    DATETIME NULL,
  revoked_at DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_milestones (kid_id, milestone),
  CONSTRAINT fk_milestones_kid FOREIGN KEY (kid_id) REFERENCES kids (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE rank_day_adjustments (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  kid_id     BIGINT UNSIGNED NOT NULL,
  days       INT NOT NULL,                             -- signed
  note       VARCHAR(200) NOT NULL,
  parent_id  BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_rank_adjust_kid (kid_id),
  CONSTRAINT fk_rank_adjust_kid FOREIGN KEY (kid_id) REFERENCES kids (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- The saved avatar (JSON as text): body, colors, what is worn, each item's colors.
CREATE TABLE kid_looks (
  kid_id     BIGINT UNSIGNED NOT NULL,
  look       TEXT NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (kid_id),
  CONSTRAINT fk_looks_kid FOREIGN KEY (kid_id) REFERENCES kids (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
