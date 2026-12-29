// The one-at-a-time message ("New gift: a squishy!") shown on the kid's home and avatar screens.
import { api } from '../api.js';
import { h } from '../ui.js';
import { copyLook, itemByKey, loadCatalog, putOn, startingLook } from './catalog.js';

const kid = { as: 'kid' };

export const markSeen = (key) => api('POST', '/kid/avatar/seen', { milestone: key }, kid);

/**
 * news: from the API. look: the saved look (or null). build(): what "Build my avatar" does.
 * after(): redraw once the message has been dealt with. fail(err): show an error.
 */
export function newsCard(news, { look, build, after, fail }) {
  if (!news) return null;
  const run = (fn) => async (event) => {
    event.currentTarget.disabled = true;
    try { await fn(); } catch (err) { fail(err); }
  };
  const button = (label, fn, cls = 'small') => h('button', { class: cls, onclick: run(fn) }, label);
  let buttons;
  if (news.type === 'avatar') {
    buttons = [button('Build my avatar', build)];
  } else if (news.type === 'gift') {
    buttons = [
      button('Put it on', async () => {
        const catalog = await loadCatalog();
        const next = copyLook(look ?? startingLook(catalog));
        next.wear = putOn(catalog, next.wear, itemByKey(catalog, news.item));
        await api('PUT', '/kid/avatar/look', { look: next }, kid);
        await markSeen(news.key);
        await after();
      }),
      button('Later', async () => { await markSeen(news.key); await after(); }, 'small secondary'),
    ];
  } else {
    buttons = [button('OK', async () => { await markSeen(news.key); await after(); })];
  }
  return h('div', { class: 'card news', role: 'status' }, h('strong', {}, news.text), h('div', { class: 'row wrap news-actions' }, buttons));
}
