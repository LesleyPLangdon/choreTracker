// The parent's "Avatar & game points" card on a kid's money screen: balance, rank, adjustments, and refunds.
import { api } from '../api.js';
import { h, toast, formDialog, formatSqlMoment } from '../ui.js';
import { loadCatalog } from './catalog.js';

const parent = { as: 'parent' };

/** Returns the card, or null when the avatar is off for this kid. */
export async function gameCard(kidId, reload, fail) {
  const d = await api('GET', `/kids/${kidId}/avatar`, undefined, parent);
  if (!d.on) return null;
  const catalog = await loadCatalog();

  const attempt = (fn) => async () => { try { await fn(); } catch (err) { fail(err); } };
  const signed = (text) => {
    const t = text.trim().replace('−', '-');
    if (!/^[+-]?\d+$/.test(t)) throw new Error('Enter a whole number, like 20 or -20.');
    return Number(t);
  };
  const adjust = (opts) => attempt(async () => {
    const ok = await formDialog({
      title: opts.title, intro: opts.intro, submitLabel: 'Adjust',
      fields: [{ name: 'amount', label: opts.label, placeholder: '5 or -5' }, { name: 'note', label: 'Note (required)', maxlength: 200 }],
      onSubmit: (v) => api('POST', `/kids/${kidId}/avatar/${opts.path}`, { [opts.field]: signed(v.amount), note: v.note }, parent),
    });
    if (ok) { toast('Done'); await reload(); }
  });

  return h('div', { class: 'card' },
    h('h2', {}, 'Avatar & game points'),
    h('div', { class: 'bucket-row' }, h('span', {}, 'Game points'), h('strong', {}, String(d.balance))),
    h('div', { class: 'bucket-row' }, h('span', {}, 'Rank'), h('strong', {}, `${catalog.ranks[d.rank].name} · ${d.days} day${d.days === 1 ? '' : 's'}`)),
    h('p', { class: 'hint', style: 'margin:4px 0 0' }, 'Game points are only for the avatar. They never mix with points or money.'),
    h('div', { class: 'actions-wrap' },
      h('button', { class: 'secondary small', onclick: adjust({ title: 'Adjust game points', intro: 'Add or subtract, with a note.', label: 'Game points (use − to subtract)', path: 'points', field: 'amount' }) }, 'Adjust game points'),
      h('button', { class: 'secondary small', onclick: adjust({ title: 'Adjust rank days', intro: 'Taking days away can lower the rank. Gifts and things already bought stay.', label: 'Days (use − to subtract)', path: 'days', field: 'days' }) }, 'Adjust rank days')),
    ...(d.purchases.length ? [h('div', { class: 'section-title' }, 'Bought'), d.purchases.map((p) => h('div', { class: 'bucket-row' },
      h('span', {}, `${p.name} (${p.price})`),
      h('button', { class: 'secondary small', onclick: attempt(async () => {
        if (!confirm(`Refund ${p.name}? ${p.price} game points go back and the item is removed.`)) return;
        await api('POST', `/kids/${kidId}/avatar/purchases/${p.id}/refund`, {}, parent);
        toast('Refunded');
        await reload();
      }) }, 'Refund')))] : []),
    ...(d.activity.length ? [h('div', { class: 'section-title' }, 'Recent'), d.activity.map((a) => h('div', { class: 'activity' },
      h('div', { class: 'when' }, formatSqlMoment(a.at_local)), h('div', {}, a.text)))] : []));
}
