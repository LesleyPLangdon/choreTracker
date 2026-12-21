// What the app knows about a household's custom units (e.g. "Robux", "minutes"), and the few facts about each kind
// of currency. Every signed-in server response carries a `units` list; api.js passes it to setUnits(), so a rename
// shows up on the next screen. Currencies are named by KEY: 'points', 'money', or 'unit:<id>'.
// This mirrors App\Money\Currency on the server (the server is the one that enforces the rules).

let units = new Map(); // key -> { name, active }

export function setUnits(list) {
  units = new Map(list.map((u) => [u.key, { name: u.name, active: u.active }]));
}

export const isCustom = (key) => typeof key === 'string' && key.startsWith('unit:');
export const isPoints = (key) => key === 'points';
/** Only money is counted in cents; points and custom units are whole numbers. */
export const usesCents = (key) => key === 'money';
/** Payouts are for money and custom units, never points. */
export const allowsPayout = (key) => key !== 'points';

/** "Robux", or "units" if the server never told us (it only tells a kid about units that kid uses). */
export function unitName(key) {
  return units.get(key)?.name ?? 'units';
}

/** The name for a menu: "Points", "Money ($)", or the unit's own name. */
export function currencyLabel(key) {
  if (key === 'points') return 'Points';
  if (key === 'money') return 'Money ($)';
  return unitName(key);
}

/** Points, then money, then custom units in the order they were created (the key's number grows as units are made). */
export function sortCurrencies(keys) {
  const rank = (k) => (k === 'points' ? 0 : k === 'money' ? 1 : 1 + Number(k.slice(5)));
  return [...keys].sort((a, b) => rank(a) - rank(b));
}

/** Keys of the household's active custom units, in creation order. */
export function activeUnitKeys() {
  return sortCurrencies([...units].filter(([, u]) => u.active).map(([key]) => key));
}

/** Everything a parent can pick for a new chore, goal, or reward: points, money, then the active units. */
export function currencyChoices() {
  return ['points', 'money', ...activeUnitKeys()];
}

/** Menu options ([value, label]) for a list of currency keys. */
export function currencyOptions(keys) {
  return keys.map((k) => [k, currencyLabel(k)]);
}

/** A short hint for an amount field: "dollars like 5.00", "a whole number of points". */
export function amountHint(key) {
  if (key === 'money') return 'dollars like 5.00';
  if (key === 'points') return 'a whole number of points';
  return `a whole number of ${unitName(key)}`;
}

/** Every unit the server told us about, in creation order: [{ key, name, active }]. */
export function allUnits() {
  return sortCurrencies([...units.keys()]).map((key) => ({ key, name: units.get(key).name, active: units.get(key).active }));
}
