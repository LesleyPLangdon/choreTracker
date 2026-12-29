import { api, session } from '../api.js';
import { h, mount, field, errorBox, onSubmit, toast } from '../ui.js';

/** Opened from the emailed link: choose a new password. */
export function render(root, token) {
  const error = errorBox();
  const password = () => h('input', { type: 'password', autocomplete: 'new-password', required: true, minlength: 10 });
  const first = password();
  const again = password();
  const form = h('form', {},
    field('New password (at least 10 characters)', first),
    field('New password again', again),
    error,
    h('button', { type: 'submit', class: 'block' }, 'Save new password'));

  onSubmit(form, error, async () => {
    if (first.value !== again.value) throw new Error("The two passwords don't match.");
    await api('POST', '/password/reset', { token, password: first.value });
    session.setParentToken(null); // every sign-in was ended, including this device's
    toast('Password changed. Sign in with the new one.');
    location.hash = '#/login';
  });

  mount(root,
    h('h1', {}, 'Choose a new password'),
    h('div', { class: 'card' }, form),
    h('p', { class: 'center' }, h('a', { href: '#/forgot' }, 'Ask for a new link')));
}
