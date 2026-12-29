import { api } from '../api.js';
import { h, mount, field, errorBox, showError, clearError, toast, parseAmount, amountToInput, DAY_NAMES } from '../ui.js';
import { currencyChoices, currencyLabel, usesCents } from '../units.js';
import { parentShell } from '../layout.js';
import { loadCatalog } from '../avatar/catalog.js';

/** Add a chore (no id) or edit one (id of the chore as listed on the Chores screen). */
export async function render(root, id) {
  const editing = id !== undefined;
  let group = null;
  let kids = [];
  if (editing) {
    const data = await api('GET', '/chores', undefined, { as: 'parent' });
    group = data.chores.find((c) => String(c.id) === id);
    if (!group) throw new Error('That chore is not on your list anymore.');
  } else {
    kids = (await api('GET', '/kids', undefined, { as: 'parent' })).kids.filter((k) => k.active);
    if (!kids.length) {
      return mount(root, ...parentShell('/chores',
        h('div', { class: 'card' }, h('h2', {}, 'Add a kid first'), h('p', {}, 'Chores are assigned to kids, so add a kid before adding chores.'),
          h('a', { class: 'btn', href: '#/kids' }, 'Go to Kids'))));
    }
  }

  const error = errorBox();

  // ---- name ----
  const title = h('input', { name: 'title', required: true, maxlength: 100, value: group?.title ?? '', autocomplete: 'off' });

  // ---- value: one, plus an optional second one in another currency ----
  function valueFields(first, currency, value, label) {
    const kind = h('select', { 'aria-label': `${label} type` },
      first ? h('option', { value: 'none' }, 'No value') : null,
      currencyChoices().map((c) => h('option', { value: c }, currencyLabel(c))));
    const amount = h('input', { inputmode: 'decimal', autocomplete: 'off', 'aria-label': `${label} amount` });
    if (currency) {
      kind.value = currency;
      amount.value = amountToInput(value, currency);
    }
    const sync = () => {
      amount.hidden = kind.value === 'none';
      amount.placeholder = usesCents(kind.value) ? '0.50' : '10';
    };
    kind.addEventListener('change', sync);
    sync();
    return { kind, amount, sync, row: h('div', { class: 'inline' }, kind, amount) };
  }
  const main = valueFields(true, group?.currency, group?.value, 'Value');
  const second = valueFields(false, group?.currency2, group?.value2, 'Second value');
  let hasSecond = Boolean(group?.currency2);
  const addSecond = h('button', { type: 'button', class: 'link' }, '+ Add a second value');
  const removeSecond = h('button', { type: 'button', class: 'link' }, 'Remove second value');
  const secondBox = h('div', { style: 'margin-top:8px' }, second.row, removeSecond);
  const syncSecond = () => {
    addSecond.hidden = hasSecond || main.kind.value === 'none';
    secondBox.hidden = !hasSecond || main.kind.value === 'none';
  };
  addSecond.addEventListener('click', () => {
    hasSecond = true;
    second.kind.value = currencyChoices().find((c) => c !== main.kind.value);
    second.sync();
    syncSecond();
    syncGamePoints();
  });
  removeSecond.addEventListener('click', () => {
    hasSecond = false;
    second.amount.value = '';
    syncSecond();
    syncGamePoints();
  });
  main.kind.addEventListener('change', syncSecond);
  syncSecond();

  // ---- game points (only when a kid with the avatar on has this chore) ----
  const gamePoints = h('input', { inputmode: 'numeric', autocomplete: 'off', value: group?.game_points ?? '' });
  const priceHint = h('p', { class: 'hint', style: 'margin:6px 0 0' });
  loadCatalog().then((catalog) => {
    const prices = catalog.items.filter((i) => i.access === 'buy').map((i) => i.price);
    priceHint.textContent = `Items cost ${Math.min(...prices)} to ${Math.max(...prices)} game points. Fantasy skin is ${catalog.fantasy.price}.`;
  }).catch(() => { /* the hint is just a help */ });
  const gameBox = h('div', {}, h('label', {}, 'Game points'), gamePoints, priceHint);
  const gameSpot = h('div', {}); // below the value, for chores that aren't in points
  const gameSpotMore = h('div', {}); // under More options, for points chores

  // ---- schedule ----
  const startsOneOff = group?.schedule_type === 'one_off';
  const radio = (value, label, checked) => h('label', { class: 'check' },
    h('input', { type: 'radio', name: 'sched', value, checked, disabled: editing }), label);
  const repeats = radio('daily', 'Repeats', !startsOneOff);
  const oneTime = radio('one_off', 'One time', startsOneOff);
  const schedType = () => (oneTime.querySelector('input').checked ? 'one_off' : 'daily');

  const dayBoxes = DAY_NAMES.map((name, i) => h('label', {},
    h('input', { type: 'checkbox', value: String(i + 1), checked: group && !startsOneOff ? group.days.includes(i + 1) : true }), h('span', {}, name)));
  const setDays = (list) => dayBoxes.forEach((l, i) => { l.querySelector('input').checked = list.includes(i + 1); });
  const daysBox = h('div', {},
    h('div', { class: 'chips' }, dayBoxes),
    h('div', { class: 'row', style: 'margin-top:8px' },
      h('button', { type: 'button', class: 'link', onclick: () => setDays([1, 2, 3, 4, 5, 6, 7]) }, 'Every day'),
      h('button', { type: 'button', class: 'link', onclick: () => setDays([1, 2, 3, 4, 5]) }, 'Weekdays'),
      h('button', { type: 'button', class: 'link', onclick: () => setDays([6, 7]) }, 'Weekends')));
  const dueDate = h('input', { type: 'date', value: group?.due_date ?? '' });
  const dueBox = h('div', {}, h('label', {}, 'Due date (optional)'), dueDate,
    h('p', { class: 'hint', style: 'margin:6px 0 0' }, 'The kid sees it on their list every day until it is done.'));

  // ---- more options: times of day, auto-approve, if not done ----
  const slotRows = [];
  const slotsBox = h('div', {});
  const addSlotButton = h('button', { type: 'button', class: 'secondary small', onclick: () => { addSlot({}); paintSlots(); } }, '+ Add another time of day');
  function addSlot(slot) {
    const label = h('input', { maxlength: 40, value: slot.label && slot.label !== 'Anytime' ? slot.label : '', placeholder: 'Anytime', autocomplete: 'off' });
    const from = h('input', { type: 'time', value: slot.available_from ?? '' });
    const due = h('input', { type: 'time', value: slot.due_by ?? '' });
    const row = { id: slot.id ?? null, label, from, due, el: null };
    row.el = h('div', { class: 'slot' },
      h('label', {}, 'Name (like Morning or Evening)'), label,
      h('div', { class: 'times' },
        h('div', {}, h('label', {}, 'Available from'), from), h('div', {}, h('label', {}, 'Due by'), due)),
      h('button', {
        type: 'button', class: 'danger small', style: 'margin-top:8px',
        onclick: () => { slotRows.splice(slotRows.indexOf(row), 1); paintSlots(); },
      }, 'Remove this time'));
    slotRows.push(row);
  }
  function paintSlots() {
    slotRows.forEach((r) => { r.el.querySelector('button.danger').hidden = slotRows.length === 1; });
    slotsBox.replaceChildren(...slotRows.map((r) => r.el));
    addSlotButton.hidden = slotRows.length >= 6;
  }
  (group?.slots?.length ? group.slots : [{}]).forEach(addSlot);
  paintSlots();

  const autoApprove = h('input', { type: 'checkbox', checked: group?.auto_approve ?? false });
  const required = h('input', { type: 'checkbox', checked: group?.required ?? false });
  const overdue = h('select', {},
    h('option', { value: 'expire' }, 'Goes away (expires)'), h('option', { value: 'carry_over' }, 'Stays on the list (carries over)'));
  let overdueTouched = Boolean(group);
  overdue.value = group?.overdue_behavior ?? 'expire';
  overdue.addEventListener('change', () => { overdueTouched = true; });
  const syncDefaults = () => {
    daysBox.hidden = schedType() !== 'daily';
    dueBox.hidden = schedType() !== 'one_off';
    if (!overdueTouched) overdue.value = schedType() === 'daily' ? 'expire' : 'carry_over';
  };
  repeats.addEventListener('change', syncDefaults);
  oneTime.addEventListener('change', syncDefaults);
  syncDefaults();

  // ---- who: kids to assign to (new) or which copies to change (edit) ----
  let kidChecks = [];
  let whoBox;
  let applyTo = 'all';
  if (editing) {
    if (group.kids.length > 1) {
      const choice = h('select', {},
        h('option', { value: 'all' }, `All kids (${group.kids.map((k) => k.nickname).join(', ')})`),
        group.kids.map((k) => h('option', { value: String(k.chore_id) }, `Just ${k.nickname}`)));
      choice.addEventListener('change', () => { applyTo = choice.value; });
      whoBox = field('Change this chore for', choice);
    } else {
      whoBox = h('p', { class: 'muted' }, `Assigned to ${group.kids[0].avatar} ${group.kids[0].nickname}`);
    }
  } else {
    kidChecks = kids.map((k) => h('label', {}, h('input', { type: 'checkbox', value: String(k.id), checked: kids.length === 1 }), h('span', {}, `${k.avatar} ${k.nickname}`)));
    whoBox = h('div', {}, h('label', {}, 'Assign to'), h('div', { class: 'chips' }, kidChecks));
  }

  function syncGamePoints() {
    const chosen = () => {
      if (!editing) return kidChecks.filter((l) => l.querySelector('input').checked).map((l) => kids.find((k) => String(k.id) === l.querySelector('input').value).avatar_enabled);
      return group.kids.filter((k) => applyTo === 'all' || String(k.chore_id) === applyTo).map((k) => k.avatar_on);
    };
    const points = main.kind.value === 'points' || (hasSecond && second.kind.value === 'points');
    (points ? gameSpotMore : gameSpot).append(gameBox);
    gameBox.hidden = !chosen().some(Boolean);
    gamePoints.placeholder = points ? 'Same as the points' : 'None';
  }

  // ---- build the request ----
  function collect() {
    const body = { title: title.value.trim(), schedule_type: schedType(), auto_approve: autoApprove.checked, required: required.checked, overdue_behavior: overdue.value };
    if (!gameBox.hidden) { // left out when hidden, so an edit keeps what the chore had
      const text = gamePoints.value.trim();
      if (text !== '' && !/^\d+$/.test(text)) throw new Error('Enter game points as a whole number, or leave them blank.');
      body.game_points = text === '' ? null : Number(text);
    }
    const read = ({ kind, amount }) => {
      const value = parseAmount(amount.value.trim(), kind.value);
      if (value === null || value < 1) throw new Error(usesCents(kind.value) ? 'Enter the amount like 0.50 or 5.' : 'Enter the value as a whole number, like 10.');
      return value;
    };
    if (main.kind.value !== 'none') {
      body.value = read(main);
      body.currency = main.kind.value;
      if (hasSecond) {
        body.value2 = read(second);
        body.currency2 = second.kind.value;
      }
    }
    if (body.schedule_type === 'daily') {
      body.days = dayBoxes.map((l) => l.querySelector('input')).filter((i) => i.checked).map((i) => Number(i.value));
      if (!body.days.length) throw new Error('Pick at least one day.');
    } else if (dueDate.value) {
      body.due_date = dueDate.value;
    }
    const target = group && applyTo !== 'all' ? group.kids.find((k) => String(k.chore_id) === applyTo) : null;
    body.slots = slotRows.map((r) => {
      const slot = { label: r.label.value.trim(), available_from: r.from.value || null, due_by: r.due.value || null };
      if (r.id !== null) {
        // Ids are those of the first copy; when changing just one kid's copy, use that copy's own slot ids.
        const position = group.slots.findIndex((s) => s.id === r.id);
        slot.id = target ? target.slot_ids[position] : r.id;
      }
      return slot;
    });
    return body;
  }

  const form = h('form', {},
    field('Chore', title),
    h('label', {}, 'Value'),
    main.row,
    h('div', {}, addSecond),
    secondBox,
    gameSpot,
    h('label', {}, 'When'),
    h('div', { class: 'row wrap' }, repeats, oneTime),
    daysBox, dueBox,
    h('div', { style: 'margin-top:12px' }, whoBox),
    h('label', { class: 'check' }, required, 'Required'),
    h('p', { class: 'hint', style: 'margin:0' }, 'Earnings stay locked until every required chore is done and approved. If a day ends with one not done, that day\'s earnings are forfeited. Changes start tomorrow.'),
    h('details', {},
      h('summary', {}, 'More options'),
      gameSpotMore,
      h('label', {}, 'Times of day'),
      h('p', { class: 'hint', style: 'margin:0' }, 'Most chores happen once a day. Add more for things like Morning and Evening. "Due by" is just a heads-up: kids can still finish later and it gets a "late" tag.'),
      slotsBox, addSlotButton,
      h('label', { class: 'check' }, autoApprove, 'Approve automatically when the kid taps Done'),
      field('If it isn\'t done', overdue)),
    error,
    h('button', { type: 'submit', class: 'block' }, editing ? 'Save changes' : 'Add chore'));

  form.addEventListener('change', syncGamePoints);
  syncGamePoints();

  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    clearError(error);
    const button = form.querySelector('button[type=submit]');
    button.disabled = true;
    try {
      const body = collect();
      if (editing) {
        const targetId = applyTo === 'all' ? group.id : Number(applyTo);
        await api('PUT', `/chores/${targetId}`, { ...body, apply_to: applyTo === 'all' ? 'all' : 'one' }, { as: 'parent' });
      } else {
        body.kid_ids = kidChecks.map((l) => l.querySelector('input')).filter((i) => i.checked).map((i) => Number(i.value));
        if (!body.kid_ids.length) throw new Error('Choose at least one kid.');
        await api('POST', '/chores', body, { as: 'parent' });
      }
      toast('Saved');
      location.hash = '#/chores';
    } catch (err) {
      showError(error, err);
    } finally {
      button.disabled = false;
    }
  });

  const removeButton = editing ? h('button', {
    type: 'button', class: 'danger block',
    onclick: async () => {
      const who = applyTo === 'all' ? (group.kids.length > 1 ? 'for all kids' : '') : 'for that kid';
      if (!confirm(`Remove "${group.title}" ${who}? Past history is kept.`)) return;
      try {
        const targetId = applyTo === 'all' ? group.id : Number(applyTo);
        await api('DELETE', `/chores/${targetId}`, { apply_to: applyTo === 'all' ? 'all' : 'one' }, { as: 'parent' });
        toast('Removed');
        location.hash = '#/chores';
      } catch (err) { showError(error, err); }
    },
  }, 'Remove chore') : null;

  mount(root, ...parentShell('/chores',
    h('p', { style: 'margin:0 0 8px' }, h('a', { href: '#/chores' }, '‹ Back')),
    h('h1', {}, editing ? 'Edit chore' : 'Add a chore'),
    editing ? h('p', { class: 'hint' }, 'Changes apply from today on. Chores already done or approved keep their original details.') : null,
    h('div', { class: 'card' }, form),
    removeButton));
}
