// The avatar catalog (items, prices, unlocks, colors), fetched once from the API. Also the small rules
// about a "look" that both the screens and the drawing need.
import { api } from '../api.js';

let loading = null;

export function loadCatalog() {
  loading ??= api('GET', '/avatar/catalog').catch((err) => { loading = null; throw err; });
  return loading;
}

export const itemByKey = (catalog, key) => catalog.items.find((i) => i.key === key);

/** Tee, jeans, sneakers, and the first choice of everything else. */
export function startingLook(catalog) {
  const wear = Object.fromEntries(catalog.slots.map((s) => [s.key, catalog.starterOutfit[s.key] ?? null]));
  return {
    body: 0, skin: catalog.skins[0].key, fantasy: null, face: catalog.faces[0], eye: 0,
    hair: (catalog.hairstyles.find((h) => h.parts.length) ?? catalog.hairstyles[0]).key, hairColor: 0,
    wear, colors: {},
  };
}

/** A copy of a saved look that is safe to change. (An empty "colors" comes back from the server as a list.) */
export function copyLook(look) {
  return { ...look, wear: { ...look.wear }, colors: { ...look.colors } };
}

/** The wear list with one item put on: a dress replaces top and bottoms; a top or bottoms takes the dress off. */
export function putOn(catalog, wear, item) {
  const next = { ...wear, [item.slot]: item.key };
  if (item.slot === 'top' || item.slot === 'bottoms') {
    next.dress = null;
    next.top ??= catalog.starterOutfit.top;
    next.bottoms ??= catalog.starterOutfit.bottoms;
  }
  return next;
}
