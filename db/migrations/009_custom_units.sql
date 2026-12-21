-- Phase 4.5 (Custom units): households can create their own units (e.g. "Robux", "screen-time minutes") next to
-- points and money.
--
-- A unit is identified by its currency key: 'points', 'money', or 'unit:<id>' (the id of a custom_units row). The key
-- never changes when a unit is renamed, and no unit name is ever copied into another table, so a rename shows everywhere.
-- Existing rows keep their 'points' / 'money' values exactly as they are (an ENUM -> VARCHAR change keeps the text).

CREATE TABLE custom_units (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  household_id  BIGINT UNSIGNED NOT NULL,
  name          VARCHAR(30) NOT NULL,
  active        TINYINT(1)  NOT NULL DEFAULT 1,       -- 0 = removed: hidden from new chores/goals/rewards, history kept
  created_at    DATETIME    NOT NULL,
  removed_at    DATETIME    NULL,
  PRIMARY KEY (id),
  KEY idx_custom_units_household (household_id, active),
  CONSTRAINT fk_custom_units_household FOREIGN KEY (household_id) REFERENCES households (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE chores           MODIFY COLUMN currency VARCHAR(20) NULL;
ALTER TABLE chore_instances  MODIFY COLUMN currency VARCHAR(20) NULL;
ALTER TABLE goals            MODIFY COLUMN currency VARCHAR(20) NOT NULL;
ALTER TABLE rewards          MODIFY COLUMN currency VARCHAR(20) NOT NULL;
ALTER TABLE reward_requests  MODIFY COLUMN currency VARCHAR(20) NOT NULL;
ALTER TABLE ledger_entries   MODIFY COLUMN currency VARCHAR(20) NOT NULL;
ALTER TABLE bucket_settings  MODIFY COLUMN currency VARCHAR(20) NOT NULL;
