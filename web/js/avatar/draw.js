// Draws an avatar look onto a canvas from layered images. The layer order and the pose and sleeve rules were
// tested in docs/avatar-sample.html: don't reorder them. Only the images a picture needs are loaded, and an
// image that fails to load just leaves its layer out.
import { itemByKey } from './catalog.js';

const W = 512;
const H = 768;
const images = new Map(); // name -> Promise of an Image (or null if it couldn't load)
const loaded = new Map(); // name -> Image or null

function load(catalog, name) {
  if (!images.has(name)) {
    images.set(name, new Promise((resolve) => {
      const img = new Image();
      img.onload = () => { loaded.set(name, img); resolve(img); };
      img.onerror = () => { images.delete(name); resolve(null); }; // try again next time it is needed
      img.src = `${catalog.imagePath}${name}.webp`;
    }));
  }
  return images.get(name);
}

const layer = () => Object.assign(document.createElement('canvas'), { width: W, height: H });
const tintLayer = layer();
const bodyLayer = layer();
const pieceLayer = layer();
const handLayer = layer();
const fullLayer = layer();

function clear(canvas) {
  const c = canvas.getContext('2d');
  c.globalCompositeOperation = 'source-over';
  c.clearRect(0, 0, W, H);
  return c;
}

// Color a gray image. put draws it; shape (if given) limits where the color lands.
function tintBy(put, color, shape = put) {
  const c = clear(tintLayer);
  put(c);
  c.globalCompositeOperation = 'multiply';
  c.fillStyle = color;
  c.fillRect(0, 0, W, H);
  c.globalCompositeOperation = 'destination-in';
  shape(c);
  c.globalCompositeOperation = 'source-over';
  return tintLayer;
}

function cut(canvas, mask, mode = 'destination-out') {
  const c = canvas.getContext('2d');
  c.globalCompositeOperation = mode;
  c.drawImage(mask, 0, 0);
  c.globalCompositeOperation = 'source-over';
}

/**
 * The painting itself. img(name) gives a loaded image or nothing. With bare = true only the body, face, hair,
 * and what is in look.wear is drawn (used for small pictures).
 */
function paint(ctx, catalog, look, img) {
  const item = (key) => (key ? itemByKey(catalog, key) : null);
  const draw = (target, name) => { const i = img(name); if (i) target.drawImage(i, 0, 0); };
  const drawTinted = (target, name, color) => { const i = img(name); if (i) target.drawImage(tintBy((c) => c.drawImage(i, 0, 0), color), 0, 0); };
  const suffix = (v) => (v ? `-${v}` : '');

  const wear = { ...look.wear };
  if (wear.dress) { wear.top = null; wear.bottoms = null; }
  const bodyIndex = look.body ?? 0;
  const v = catalog.bodies[bodyIndex].key;
  const skinIndex = Math.max(0, catalog.skins.findIndex((s) => s.key === look.skin));
  const fantasy = look.fantasy === null || look.fantasy === undefined ? null : catalog.fantasy.colors[look.fantasy];
  const hairColor = catalog.hairColors[look.hairColor ?? 0];
  const parts = catalog.hairstyles.find((h) => h.key === look.hair)?.parts ?? [];
  const hair = (part) => { if (parts.includes(part)) drawTinted(ctx, `hair-${part}-${look.hair}`, hairColor); };

  const color = (it, zone) => catalog.palettes[it.palette][look.colors[it.key]?.[zone] ?? 0];
  const drawItem = (target, key) => {
    const it = item(key);
    if (!it) return;
    const name = v && it.bodyVersions.includes(v) ? `${key}-${v}` : key;
    if (it.zones.includes('main')) drawTinted(target, name, color(it, 'main'));
    else draw(target, name);
    if (it.zones.includes('accent')) drawTinted(target, `${key}-accent`, color(it, 'accent'));
    if (it.details) draw(target, `${name}-details`);
  };

  ctx.clearRect(0, 0, W, H);
  hair('back');

  const held = item(wear.held);
  const pose = held && catalog.poses[held.hold] ? held.hold : null;

  // Body (arms removed when posed)
  const body = clear(bodyLayer);
  const bodyName = `body-${v ? `${v}-` : ''}`;
  if (fantasy) {
    const gray = img(`${bodyName}fantasy`);
    const mask = img(`${bodyName}fantasy-mask`);
    if (gray) body.drawImage(gray, 0, 0);
    if (gray && mask) body.drawImage(tintBy((c) => c.drawImage(gray, 0, 0), fantasy, (c) => c.drawImage(mask, 0, 0)), 0, 0);
  } else {
    draw(body, `${bodyName}${catalog.skins[skinIndex].key}`);
  }
  if (pose) {
    const erase = img(`${pose}-erase${suffix(v)}`);
    if (erase) cut(bodyLayer, erase);
  }
  ctx.drawImage(bodyLayer, 0, 0);

  // Clothes (hanging sleeves removed when posed)
  for (const slot of ['bottoms', 'shoes', 'top', 'dress', 'jacket']) {
    if (!wear[slot]) continue;
    const sleeve = pose && item(wear[slot])?.sleeve;
    if (!sleeve) { drawItem(ctx, wear[slot]); continue; }
    drawItem(clear(pieceLayer), wear[slot]);
    const own = catalog.ownEraseSleeves.includes(sleeve) ? `${sleeve}-` : '';
    const erase = img(`${pose}-sleeve-${own}erase${suffix(v)}`);
    if (erase) cut(pieceLayer, erase);
    ctx.drawImage(pieceLayer, 0, 0);
  }
  drawItem(ctx, wear.necklace);
  if (pose !== 'two-hand') drawItem(ctx, wear.bracelet);

  // Posed arms, then the sleeve of the outermost long-sleeved piece
  const arms = (column) => {
    const p = catalog.poses[pose];
    const sheet = img(`${pose}-skin`);
    if (!sheet) return;
    const row = fantasy ? catalog.skins.length : skinIndex; // the last row is gray, for fantasy colors
    const put = (c) => c.drawImage(sheet, column * p.w, row * p.h, p.w, p.h, p.x, p.y, p.w, p.h);
    if (fantasy) ctx.drawImage(tintBy(put, fantasy), 0, 0);
    else put(ctx);
  };
  if (pose) {
    arms(bodyIndex);
    const outer = [wear.jacket, wear.top].map(item).find((i) => i?.sleeve);
    if (outer) {
      const name = `${pose}-sleeve-${outer.sleeve}${suffix(v)}`;
      if (catalog.tintedSleeves.includes(outer.sleeve)) drawTinted(ctx, name, catalog.palettes.cloth[look.colors[outer.key]?.main ?? 0]);
      else draw(ctx, name);
    }
  }

  draw(ctx, look.face);
  drawTinted(ctx, `${look.face}-iris`, catalog.eyeColors[look.eye ?? 0]);
  drawTinted(ctx, 'brows-1', hairColor);
  drawItem(ctx, wear.earrings);
  drawItem(ctx, wear.glasses);
  hair('front');
  hair(wear.hat ? 'hat' : 'crown');
  drawItem(ctx, wear.hat);

  if (held) {
    drawItem(ctx, held.key);
    if (pose) arms(bodyIndex + catalog.bodies.length); // the grip
    else { // hanging hold: the hand again, only where the item covers it
      clear(handLayer).drawImage(bodyLayer, 320, 385, 65, 80, 320, 385, 65, 80);
      drawItem(clear(pieceLayer), held.key);
      cut(handLayer, pieceLayer, 'destination-in');
      ctx.drawImage(handLayer, 0, 0);
    }
  }
}

// Which images a picture needs: paint once, noting the names, without drawing anything that matters.
async function loadFor(catalog, run) {
  const names = new Set();
  run((name) => { names.add(name); return loaded.get(name); });
  await Promise.all([...names].map((name) => load(catalog, name)));
}

const newest = new WeakMap(); // canvas -> the latest drawing asked for

async function render(canvas, catalog, run, finish) {
  const token = {};
  newest.set(canvas, token);
  await loadFor(catalog, (img) => run(fullLayer.getContext('2d'), img));
  if (newest.get(canvas) !== token) return; // a newer picture was asked for while loading
  run(fullLayer.getContext('2d'), (name) => loaded.get(name));
  finish(canvas.getContext('2d'));
}

/** Draw the whole avatar (the canvas is 512 x 768), or a square crop [x, y, size] of it. */
export function drawAvatar(canvas, catalog, look, crop) {
  return render(canvas, catalog, (ctx, img) => paint(ctx, catalog, look, img), (out) => {
    out.clearRect(0, 0, canvas.width, canvas.height);
    if (crop) out.drawImage(fullLayer, crop[0], crop[1], crop[2], crop[2], 0, 0, canvas.width, canvas.height);
    else out.drawImage(fullLayer, 0, 0);
  });
}

/** A small picture of one item for the shop. Small accessories are shown close up, on the avatar. */
export function drawItemPicture(canvas, catalog, look, key) {
  const it = itemByKey(catalog, key);
  const closeUp = catalog.closeUps[it.slot];
  if (closeUp) {
    const bare = { ...look, hair: 'none', wear: { [it.slot]: key } };
    return drawAvatar(canvas, catalog, bare, closeUp);
  }
  const [x, y, w, h] = it.crop;
  const size = Math.max(w, h);
  return render(canvas, catalog, (ctx, img) => {
    ctx.clearRect(0, 0, W, H);
    const v = catalog.bodies[look.body ?? 0].key;
    const name = v && it.bodyVersions.includes(v) ? `${key}-${v}` : key;
    const color = (zone) => catalog.palettes[it.palette][look.colors[key]?.[zone] ?? 0];
    const put = (n, c) => { const i = img(n); if (i) ctx.drawImage(c ? tintBy((t) => t.drawImage(i, 0, 0), c) : i, 0, 0); };
    put(name, it.zones.includes('main') ? color('main') : null);
    if (it.zones.includes('accent')) put(`${key}-accent`, color('accent'));
    if (it.details) put(`${name}-details`, null);
  }, (out) => {
    out.clearRect(0, 0, canvas.width, canvas.height);
    out.drawImage(fullLayer, x - (size - w) / 2, y - (size - h) / 2, size, size, 0, 0, canvas.width, canvas.height);
  });
}
