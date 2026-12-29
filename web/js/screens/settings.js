import { api } from '../api.js';
import { h, mount, field, errorBox, onSubmit, toast, timezoneSelect, copyText, appBaseUrl, showError, formDialog } from '../ui.js';
import { allUnits } from '../units.js';
import { parentShell } from '../layout.js';

export async function render(root) {
  const [house, invites, unitInfo] = await Promise.all([
    api('GET', '/household', undefined, { as: 'parent' }),
    api('GET', '/invites', undefined, { as: 'parent' }),
    api('GET', '/units', undefined, { as: 'parent' }),
  ]);
  const hh = house.household;
  const redraw = () => render(root);

  // ---- household settings ----
  const error = errorBox();
  const form = h('form', {},
    field('Family name', h('input', { name: 'name', required: true, maxlength: 100, value: hh.name })),
    field('Time zone', timezoneSelect('timezone', hh.timezone)),
    h('details', {},
      h('summary', {}, 'More options'),
      field('The day ends at', h('input', { type: 'time', name: 'day_end_time', value: hh.day_end_time })),
      h('p', { class: 'muted' }, 'Midnight is right for most families. If bedtime is late, pick a later time (like 2:00 AM) so chores done after midnight still count for the day before.')),
    error,
    h('button', { type: 'submit', class: 'block' }, 'Save'));
  onSubmit(form, error, async (data) => {
    await api('PUT', '/household', Object.fromEntries(data), { as: 'parent' });
    toast('Saved');
    redraw();
  });

  // ---- parents & invites ----
  const inviteError = errorBox();
  const inviteResult = h('div', {});
  const inviteForm = h('form', {},
    field('Their email (optional)', h('input', { type: 'email', name: 'email', autocomplete: 'off' })),
    inviteError,
    h('button', { type: 'submit', class: 'block secondary' }, 'Create invite link'));
  onSubmit(inviteForm, inviteError, async (data) => {
    const body = data.get('email') ? { email: data.get('email') } : {};
    const result = await api('POST', '/invites', body, { as: 'parent' });
    const url = appBaseUrl() + '#/join/' + result.token;
    inviteResult.replaceChildren(h('div', { class: 'notice' },
      h('div', { class: 'linkbox' }, url),
      h('button', { class: 'small', onclick: () => copyText(url) }, 'Copy invite link'),
      h('p', { class: 'muted', style: 'margin-top:8px' }, 'Send this to your co-parent. It works once and expires in 7 days.')));
  });

  const pending = invites.invites.map((inv) => h('div', { class: 'row', style: 'margin-top:8px' },
    h('div', { class: 'grow muted' }, `Pending invite${inv.email ? ' for ' + inv.email : ''}`),
    h('button', {
      class: 'danger small',
      onclick: async () => {
        try { await api('DELETE', `/invites/${inv.id}`, undefined, { as: 'parent' }); redraw(); } catch (err) { showError(inviteError, err); }
      },
    }, 'Cancel')));

  // ---- units (Points and Money are always there; these are the household's own) ----
  const unitError = errorBox();
  const unitRows = allUnits().filter((u) => u.active).map((u) => h('div', { class: 'row', style: 'margin-bottom:6px' },
    h('div', { class: 'grow' }, h('strong', {}, u.name)),
    h('button', {
      class: 'secondary small',
      onclick: async () => {
        try {
          const saved = await formDialog({
            title: 'Rename unit', intro: 'History and balances will show the new name.',
            fields: [{ name: 'name', label: 'Name', value: u.name, maxlength: 30 }], submitLabel: 'Save',
            onSubmit: (v) => api('PUT', `/units/${u.key.slice(5)}`, { name: v.name }, { as: 'parent' }),
          });
          if (saved) { toast('Saved'); redraw(); }
        } catch (err) { showError(unitError, err); }
      },
    }, 'Rename'),
    h('button', {
      class: 'danger small',
      onclick: async () => {
        if (!confirm(`Remove "${u.name}"? Its history is kept, but you won't be able to use it for new chores, goals, or rewards.`)) return;
        try { await api('DELETE', `/units/${u.key.slice(5)}`, undefined, { as: 'parent' }); toast('Removed'); redraw(); } catch (err) { showError(unitError, err); }
      },
    }, 'Remove')));
  const unitForm = h('form', {},
    field('New unit', h('input', { name: 'name', maxlength: 30, placeholder: 'Robux', autocomplete: 'off', required: true })),
    unitError,
    h('button', { type: 'submit', class: 'block secondary' }, 'Add unit'));
  onSubmit(unitForm, unitError, async (data) => {
    await api('POST', '/units', { name: data.get('name') }, { as: 'parent' });
    toast('Added');
    redraw();
  });

  async function changePassword() {
    const field = (name, label, autocomplete) => ({ name, label, autocomplete, type: 'password' });
    const saved = await formDialog({
      title: 'Change my password', intro: 'Your other phones and computers will be signed out.', submitLabel: 'Change',
      fields: [field('current', 'Current password', 'current-password'), field('next', 'New password (at least 10 characters)', 'new-password'),
        field('again', 'New password again', 'new-password')],
      onSubmit: (v) => {
        if (v.next !== v.again) throw new Error("The two new passwords don't match.");
        return api('POST', '/account/password', { current_password: v.current, new_password: v.next }, { as: 'parent' });
      },
    });
    if (saved) toast('Password changed');
  }

  mount(root, ...parentShell('/settings',
    h('h1', {}, 'Settings'),
    h('div', { class: 'card' }, h('h2', {}, 'Household'), form),
    h('div', { class: 'card' },
      h('h2', {}, 'Units'),
      h('p', { class: 'muted', style: 'margin-top:0' }, 'Points and money are always there. Add your own, like "Robux" or "screen-time minutes". They work like money: earned in whole numbers, and you record a payout when you hand them out.'),
      unitRows.length ? unitRows : h('p', { class: 'muted' }, 'No units of your own yet.'),
      unitInfo.active_units < unitInfo.max_units
        ? unitForm
        : h('p', { class: 'hint' }, `Your plan includes ${unitInfo.max_units} custom unit${unitInfo.max_units === 1 ? '' : 's'}. Remove one to add another.`)),
    h('div', { class: 'card' },
      h('h2', {}, 'Parents'),
      house.parents.map((p) => h('div', { class: 'row', style: 'margin-bottom:6px' },
        h('div', { class: 'grow' }, h('strong', {}, p.display_name), h('div', { class: 'muted' }, p.email)))),
      h('button', { class: 'secondary small', style: 'margin:4px 0 8px', onclick: changePassword }, 'Change my password'),
      pending,
      h('details', {}, h('summary', {}, 'Invite another parent'), inviteForm, inviteResult))));
}
