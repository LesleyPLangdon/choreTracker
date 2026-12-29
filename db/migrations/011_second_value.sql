-- A chore may give a second value in another currency (e.g. a little money and some Robux).
-- New nullable columns only: existing chores and to-dos are unchanged.
ALTER TABLE chores
  ADD COLUMN value2    INT UNSIGNED NULL AFTER currency,
  ADD COLUMN currency2 VARCHAR(20)  NULL AFTER value2;

ALTER TABLE chore_instances
  ADD COLUMN value2    INT UNSIGNED NULL AFTER currency,
  ADD COLUMN currency2 VARCHAR(20)  NULL AFTER value2;
