import { api } from '../api.js';
import { h, mount, field, errorBox, onSubmit } from '../ui.js';

/** "Forgot your password?": ask for a link by email. */
export function render(root) {
  const error = errorBox();
  const form = h('form', {},
    field('Your email', h('input', { type: 'email', name: 'email', autocomplete: 'username', required: true })),
    error,
    h('button', { type: 'submit', class: 'block' }, 'Email me a link'));
  const card = h('div', { class: 'card' }, form);

  onSubmit(form, error, async (data) => {
    await api('POST', '/password/forgot', { email: data.get('email') });
    mount(card, h('p', { style: 'margin:0' }, 'If that email has an account, a link is on its way. It works for one hour. Check your spam folder too.'));
  });

  mount(root,
    h('h1', {}, 'Forgot your password?'),
    card,
    h('p', { class: 'center' }, h('a', { href: '#/login' }, 'Back to sign in')));
}
