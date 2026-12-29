import { api } from '../api.js';
import { h, mount, errorBox, showError, clearError } from '../ui.js';
import { loadCatalog, itemByKey, startingLook, copyLook, putOn } from '../avatar/catalog.js';
import { drawAvatar, drawItemPicture } from '../avatar/draw.js';
import { newsCard } from '../avatar/news.js';

const kid = { as: 'kid' };

// Kept while the app is open, so a refresh doesn't jump back to the first tab.
let tab = 'me';
let slot = 'top';

/** The kid's avatar: Profile (rank), Me (body and face), Wear (the wardrobe and shop). The avatar stays in view. */
export async function render(root) {
  const catalog = await loadCatalog();
  let data = await api('GET', '/kid/avatar', undefined, kid);
  let me = await api('GET', '/kid/me', undefined, kid);
  let look = data.look ? copyLook(data.look) : null;
  let preview = null; // an item key being tried on (never saved)
  let fantasyPreview = null; // a fantasy color being tried on before it is bought
  let saving = Promise.resolve();
  let unsaved = 0;

  const error = errorBox();
  const points = h('b', {});
  const latest = h('span', { class: 'latest' });
  const canvas = h('canvas', { width: 512, height: 768, class: 'avatar-canvas', role: 'img', 'aria-label': 'Your avatar' });
  const emoji = h('div', { class: 'avatar big' });
  const tryBar = h('div', { class: 'trybar', role: 'status' });
  const stage = h('div', { class: 'stage' },
    h('div', { class: 'hud' }, h('span', { class: 'pill' }, 'Game points ', points), latest), canvas, emoji, tryBar);
  const newsBox = h('div', {});
  const tabs = h('div', { class: 'tabs', role: 'tablist' });
  const pane = h('div', { class: 'card' });

  const fail = (err) => showError(error, err);
  const plural = (n) => `${n} more day${n === 1 ? '' : 's'}`;
  const owns = (key) => data.owned.includes(key);
  const rankLocked = (rank) => data.rank < rank;
  const rankText = (rank) => `Unlocks at ${catalog.ranks[rank].name}, ${plural(Math.max(1, catalog.ranks[rank].days - data.days))}`;
  const lockedItem = (it) => !owns(it.key) && (it.access === 'gift' || rankLocked(it.rank ?? 0));
  const lockText = (it) => (it.access === 'gift' ? `Gift in ${plural(Math.max(1, it.giftDay - data.days))}` : rankText(it.rank));

  /** What is showing: the saved look, plus whatever is being tried on. */
  function shown() {
    const s = copyLook(look ?? startingLook(catalog));
    if (preview) {
      const it = itemByKey(catalog, preview);
      s.wear = putOn(catalog, s.wear, it);
    }
    if (fantasyPreview !== null) s.fantasy = fantasyPreview;
    return s;
  }

  function save() {
    const copy = copyLook(look);
    unsaved += 1;
    saving = saving.then(async () => {
      try {
        await api('PUT', '/kid/avatar/look', { look: copy }, kid);
        clearError(error);
      } catch (err) { fail(err); }
      unsaved -= 1;
    });
    return saving;
  }

  async function reload() {
    await saving;
    data = await api('GET', '/kid/avatar', undefined, kid);
    if (!unsaved) look = data.look ? copyLook(data.look) : null;
    paintAll();
  }

  async function build() {
    look = startingLook(catalog);
    tab = 'me';
    await save();
    await reload();
  }

  async function buy(key, name, price) {
    if (!confirm(`Buy ${name} for ${price} game points?`)) return;
    try {
      await saving;
      await api('POST', '/kid/avatar/buy', { item: key }, kid);
      if (key === 'fantasy') { look.fantasy = fantasyPreview; fantasyPreview = null; }
      else { look.wear = putOn(catalog, look.wear, itemByKey(catalog, key)); preview = null; }
      await save();
      await reload();
    } catch (err) { fail(err); await reload(); }
  }

  // ---- the stage -----------------------------------------------------------------------------------

  function paintStage() {
    points.textContent = String(data.balance);
    const last = data.latest[0];
    latest.textContent = last ? last.text : '';
    canvas.hidden = !look;
    emoji.hidden = Boolean(look);
    emoji.textContent = me.kid.avatar;
    if (look) drawAvatar(canvas, catalog, shown());

    let text = null;
    let buyButton = null;
    const offer = (key, name, price, lock) => {
      if (lock) return `. ${lock}.`;
      const short = price - data.balance;
      if (short > 0) return `. ${short} more points needed.`;
      buyButton = h('button', { class: 'small', onclick: () => buy(key, name, price) }, `Buy for ${price}`);
      return '.';
    };
    if (preview) {
      const it = itemByKey(catalog, preview);
      text = [`Trying on ${it.name}`, offer(it.key, it.name, it.price, lockedItem(it) ? lockText(it) : null)];
    } else if (fantasyPreview !== null) {
      const f = catalog.fantasy;
      text = ['Trying on fantasy skin', offer('fantasy', 'fantasy skin', f.price, rankLocked(f.rank) ? rankText(f.rank) : null)];
    }
    tryBar.hidden = !text;
    mount(tryBar, text ? [h('span', {}, text.join('')), h('span', { class: 'row' }, buyButton,
      h('button', { class: 'small secondary', onclick: () => { preview = null; fantasyPreview = null; paintAll(); } }, 'Take off'))] : null);
  }

  function paintNews() {
    const card = !look && data.unlocked && !data.news
      ? h('div', { class: 'card news' }, h('strong', {}, 'Your avatar is ready to build!'),
          h('div', { class: 'row wrap news-actions' }, h('button', { class: 'small', onclick: () => build().catch(fail) }, 'Build my avatar')))
      : newsCard(data.news, { look: data.look, build, after: reload, fail });
    mount(newsBox, card);
  }

  // ---- the three tabs ------------------------------------------------------------------------------

  const card = (pressed, onclick, picture, name, status, cls = '') => {
    const c = h('canvas', { width: 160, height: 160 });
    picture(c);
    return h('button', { class: 'pick', 'aria-pressed': String(pressed), onclick }, c, h('span', { class: 'nm' }, name),
      status ? h('span', { class: `st ${cls}` }, status) : null);
  };
  const swatches = (colors, selected, pick, label) => h('div', { class: 'swatches' },
    colors.map((color, i) => h('button', { style: `background:${color}`, 'aria-label': `${label} ${i + 1}`, 'aria-pressed': String(selected === i), onclick: () => pick(i) })));
  const title = (text) => h('h2', { class: 'pane-title' }, text);
  const change = (values) => { Object.assign(look, values); save(); paintAll(); };

  function profile() {
    const ranks = catalog.ranks;
    const rank = data.rank;
    const next = ranks[rank + 1];
    const pct = next ? Math.max(0, Math.min(100, Math.round(((data.days - ranks[rank].days) / (next.days - ranks[rank].days)) * 100))) : 100;
    const accessories = ['held', 'earrings', 'necklace', 'bracelet', 'glasses'];
    const unlocks = (n) => {
      if (n === 0) return 'Where everyone starts';
      if (n === ranks.length - 1) return 'Top rank, then a star every 30 days';
      const items = catalog.items.filter((i) => i.access === 'buy' && i.rank === n);
      const names = items.length && items.every((i) => accessories.includes(i.slot)) ? ['Accessories']
        : [...new Set(items.map((i) => catalog.slots.find((s) => s.key === i.slot).name))];
      if (catalog.fantasy.rank === n) names.push('fantasy skin');
      return names.length ? `Opens ${names.join(' and ')}` : 'New pieces to come';
    };
    const firstWeek = [
      { text: 'Build your avatar', done: data.unlocked, wait: 'After the first approved chore' },
      ...catalog.items.filter((i) => i.access === 'gift').sort((a, b) => a.giftDay - b.giftDay)
        .map((i) => ({ text: `${i.name}, free`, done: owns(i.key), wait: plural(Math.max(1, i.giftDay - data.days)) })),
      { text: `${ranks[1].name}: ${unlocks(1).toLowerCase()}`, done: rank >= 1, wait: plural(Math.max(1, ranks[1].days - data.days)) },
    ];
    return [
      h('div', { class: 'rankbox' },
        h('h2', {}, ranks[rank].name, data.stars ? ` ${'★'.repeat(Math.min(data.stars, 10))}` : ''),
        next ? h('div', { class: 'progress' }, h('div', { class: 'bar', style: `width:${pct}%` })) : null,
        h('p', {}, next ? `${plural(Math.max(1, next.days - data.days))} to ${next.name}` : 'Top rank')),
      title('First week'),
      h('ul', { class: 'ladder' }, firstWeek.map((w) => h('li', {}, h('b', {}, w.text), h('span', {}, w.done ? 'Unlocked' : w.wait)))),
      title('Ranks'),
      h('ul', { class: 'ladder' }, ranks.map((r, n) => h('li', { class: n === rank ? 'now' : '' },
        h('b', {}, r.name), h('span', {}, (r.days ? `${r.days} days. ` : '') + unlocks(n))))),
      h('p', { class: 'hint' }, 'A day counts when at least one chore is approved and the day unlocks.'),
    ];
  }

  function meTab() {
    const bare = (over) => ({ ...shown(), wear: {}, ...over });
    const f = catalog.fantasy;
    const fantasyOwned = owns('fantasy');
    const current = shown().fantasy;
    return [
      title('Body'),
      h('div', { class: 'picks' }, catalog.bodies.map((b, i) => card(look.body === i, () => change({ body: i }),
        (c) => drawAvatar(c, catalog, bare({ body: i }), [96, 96, 320]), b.name))),
      title('Skin tone'),
      h('div', { class: 'swatches' }, catalog.skins.map((s, i) => h('button', {
        style: `background:${s.swatch}`, 'aria-label': `Skin tone ${i + 1}`, 'aria-pressed': String(current === null && look.skin === s.key),
        onclick: () => { fantasyPreview = null; change({ skin: s.key, fantasy: null }); },
      }))),
      title('Fantasy skin'),
      swatches(f.colors, current, (i) => {
        preview = null;
        if (fantasyOwned) change({ fantasy: i });
        else { fantasyPreview = i; paintAll(); }
      }, 'Fantasy color'),
      h('p', { class: 'hint' }, fantasyOwned ? 'Every color is yours. Switching back is always free.'
        : rankLocked(f.rank) ? `🔒 ${rankText(f.rank)}. Tap a color to try it on.` : `${f.price} points opens every color.`),
      title('Face'),
      h('div', { class: 'picks' }, catalog.faces.map((face, i) => card(look.face === face, () => change({ face }),
        (c) => drawAvatar(c, catalog, bare({ face }), [196, 80, 120]), `Face ${i + 1}`))),
      title('Eye color'),
      swatches(catalog.eyeColors, look.eye, (i) => change({ eye: i }), 'Eye color'),
      title('Hairstyle'),
      h('div', { class: 'picks' }, catalog.hairstyles.map((s) => card(look.hair === s.key, () => change({ hair: s.key }),
        (c) => drawAvatar(c, catalog, bare({ hair: s.key }), [150, 20, 212]), s.name, 'Free'))),
      title('Hair color'),
      swatches(catalog.hairColors, look.hairColor, (i) => change({ hairColor: i }), 'Hair color'),
    ];
  }

  function wearTab() {
    const s = shown();
    const info = catalog.slots.find((x) => x.key === slot);
    const selected = s.wear[slot] ? itemByKey(catalog, s.wear[slot]) : null;
    const tap = (it) => {
      fantasyPreview = null;
      if (owns(it.key)) { preview = null; look.wear = putOn(catalog, look.wear, it); save(); }
      else preview = preview === it.key ? null : it.key;
      paintAll();
    };
    const takeOff = () => {
      if (preview && itemByKey(catalog, preview).slot === slot) preview = null;
      else change({ wear: { ...look.wear, [slot]: null } });
      paintAll();
    };
    const items = catalog.items.filter((i) => i.slot === slot).map((it) => {
      const on = s.wear[slot] === it.key;
      let status = it.price ? `${it.price} pts` : '';
      let cls = 'buy';
      if (owns(it.key)) { status = on ? 'Wearing' : 'Owned'; cls = ''; }
      else if (lockedItem(it)) { status = it.access === 'gift' ? `🔒 ${lockText(it)}` : `🔒 ${catalog.ranks[it.rank].name}`; cls = ''; }
      return card(on, () => tap(it), (c) => drawItemPicture(c, catalog, s, it.key), it.name, status, cls);
    });
    return [
      h('div', { class: 'slots' }, catalog.slots.map((x) => h('button', { 'aria-pressed': String(x.key === slot), onclick: () => { slot = x.key; paintAll(); } }, x.name))),
      h('div', { class: 'picks' },
        info.canBeEmpty ? card(!s.wear[slot], takeOff, () => {}, 'None', 'Take off') : null, items),
      ...(selected?.zones.length ? selected.zones.flatMap((zone) => [
        title(selected.palette === 'metal' ? 'Metal' : zone === 'main' ? 'Color' : selected.key === 'top-fleece' ? 'Lettering color' : 'Accent color'),
        swatches(catalog.palettes[selected.palette], look.colors[selected.key]?.[zone] ?? 0, (i) => {
          look.colors[selected.key] = { ...look.colors[selected.key], [zone]: i };
          if (owns(selected.key)) save();
          paintAll();
        }, selected.palette === 'metal' ? 'Metal' : 'Color'),
      ]) : [selected ? h('p', { class: 'hint' }, 'This one keeps its own colors.') : null]),
      h('p', { class: 'hint' }, 'You can try on anything before you own it.'),
    ];
  }

  function paintPane() {
    mount(tabs, [['profile', 'Profile'], ['me', 'Me'], ['wear', 'Wear']].map(([key, name]) =>
      h('button', { role: 'tab', 'aria-selected': String(tab === key), onclick: () => { tab = key; paintAll(); } }, name)));
    if (tab === 'profile') return mount(pane, profile());
    if (!look) return mount(pane, h('p', { style: 'margin:0' }, data.unlocked ? 'Tap "Build my avatar" to begin.' : '🔒 Your first approved chore unlocks your avatar.'));
    return mount(pane, tab === 'me' ? meTab() : wearTab());
  }

  function paintAll() {
    const y = window.scrollY;
    paintStage();
    paintNews();
    paintPane();
    window.scrollTo(0, y);
  }

  mount(root, h('p', { style: 'margin:0 0 8px' }, h('a', { href: '#/kid' }, '‹ Back to my chores')), error, newsBox, stage, tabs, pane);
  paintAll();
  // Coming here once it is unlocked starts the builder: no second button to press.
  if (!look && data.unlocked) await build().catch(fail);
  // Refresh quietly: only redraw if something changed on the server (an approval, a refund, another device).
  return async () => {
    if (unsaved) return;
    const next = await api('GET', '/kid/avatar', undefined, kid);
    if (JSON.stringify(next) !== JSON.stringify(data)) await reload();
  };
}
