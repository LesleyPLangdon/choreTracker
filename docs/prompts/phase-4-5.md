# Phase 4.5 Prompt — Custom Units (for Claude Code)

## 0. First: bring the docs up to date
1. Lesley has attached the latest decisions log (`decisions.md`). **Replace `docs/decisions.md` with it exactly** — don't edit or reformat it. It is the source of truth and is newer than the repo copy.
2. Save this prompt as `docs/prompts/phase-4-5.md`.
3. Commit both ("Update decisions log; add Phase 4.5 prompt") before any code changes.

Then read `CLAUDE.md` and the new `docs/decisions.md` (section 2, "Custom units", is this phase). Phases 1–4 are built, merged, and deployed to the Bluehost test site with migrations 001–008 run.

This is **Phase 4.5: Custom units** — parents can create their own units (e.g., "Robux", "screen-time minutes") alongside points and money. It's a change to the core: today currency is a fixed `ENUM('points','money')` in 7 columns (migrations 002 and 003) and hard-coded in about 20 PHP/JS files and the tests.

**Not in this phase:** gamification (avatars, gear, game points, rank), PWA install, themes. But see "Keep gamification in mind" below.

## What a custom unit is
- **A household-level unit with a name only** (no emoji, no icon, no symbol). Max ~30 characters, trimmed, unique within the household (case-insensitive), can't be "points" or "money".
- **It works like money**, because it's distributed and used outside the app:
  - **Payouts are allowed** (parent records "she used 30 minutes" / "gave her 400 Robux"), out of Spending, never more than the balance.
  - Everything else money does works too: chores, pending → unlock → Savings/Giving split → Spending, goals, rewards, "Save for this", parent adjustments, overrides, back-fill, forfeits, the activity list.
- **Differences from money:** whole numbers (like points, no cents), and its own name.
- **Display:** the number then the name — "30 minutes", "400 Robux". Don't try to make singular forms ("1 minutes" is acceptable for now). Never show a $ sign.
- **Buckets:** Savings % and Giving % exist per kid per unit like the others, default 0%. No new settings.
- **Visibility:** the existing rule still holds — a kid sees a unit only if they use it (chore, ledger entry, goal, or non-zero bucket setting). Display order: points, money, then custom units in the order they were created.
- Challenges don't involve currency; nothing changes there.

## Parent screens
- **Settings → Units:** list custom units, **Add unit** (name), **Rename**, **Remove**.
- **Rename any time.** History, activity, and balances show the new name (store a reference to the unit, never a copy of its name, in chores, ledger entries, snapshots, goals, rewards, and requests).
- **Remove works like removing a chore:** deactivate it, keep all history.
  - **Block removal while it's in use** by an active chore, an active reward, or a live goal (requested, active, or reached); tell the parent what's using it.
  - A removed unit **disappears from the choices** on chore, goal, and reward forms and from bucket settings.
  - **Leftover balances stay visible** on the kid's and parent's screens so a parent can still pay them out (and adjust them). Once a removed unit's balances are all zero, it stops showing.
- **Plan limit:** `Money\Plans` gets a max-custom-units rule. **Free = 1** for now (placeholder until free vs. paid is decided), other plans = 10. Friendly message when the limit is reached. Removed units don't count toward the limit.
- Wherever a form currently offers "Points / Money" (chore form, goal forms, reward form, bucket settings dialog), offer points, money, and the household's active custom units. The bucket settings dialog in `web/js/money-parts.js` is hard-coded to points/money — make it list whatever units the kid can use.
- Payout button/wording: show **Record payout** for money and custom units, never for points.

## Data — propose before building
Start your plan with the schema change and ask me before writing it. What I care about:
- **Existing data must keep working unchanged** (the test site has demo data; my family's real data will follow). No rewriting history.
- Ledger rules stay exactly as they are: append-only, signed integers, balances computed per kid + currency + bucket.
- A custom unit needs a stable identity that survives renames.
- MySQL 5.7–compatible; one new numbered migration (don't edit shipped ones).
- One idea (choose differently if you have a better reason): a `custom_units` table (`id`, `household_id`, `name`, `active`, `created_at`), and currency columns changed from the ENUM to a short `VARCHAR` key — `'points'`, `'money'`, or `'unit:<id>'` — so existing rows stay valid as-is. Whatever you choose, centralize it: one PHP place that knows the list of valid currencies for a household, whether a currency allows payouts, whether it uses cents, and its display name; one JS helper for formatting and parsing amounts (`formatValue`, `parseAmount`, `amountToInput` in `web/js/ui.js`).
- Validate on every write that a custom unit belongs to the kid's household and is active (removed units still allow payouts and adjustments of leftover balances).

## Keep gamification in mind
Gamification will give money chores (and so custom-unit chores) an optional **Game points** field, while points chores earn game points equal to their points. Make "is this currency points?" a single check in the central currency code, so that rule is easy to add later. Don't build any of it now.

## Seed data (test site)
Keep the Phase 4 seed and add:
- Custom units **"minutes"** and **"Robux"** on the demo household (it's on the `plus` plan, so two are allowed).
- Alex: a daily chore "Read 20 minutes" worth **20 minutes**, and a one-time chore "Clean out the car" worth **400 Robux**. A goal "Robux bundle" priced in Robux.
- Sam stays points-only (must never see minutes, Robux, or money).
- A removed custom unit with a small leftover balance for Alex, so the "leftover balance stays visible" case can be tried.

## Tests (PHPUnit) — use the shared clock
- Create / rename / remove units; name rules (length, uniqueness, not "points"/"money"); plan limit (free = 1, removed units don't count).
- Removal blocked while an active chore, reward, or live goal uses the unit.
- Renaming changes the name everywhere: activity list, balances, approvals, past snapshots.
- A custom-unit chore goes through the whole flow: pending → unlock → Savings/Giving split (rounding, remainder to Spending) → Spending; forfeit; back-fill/override unlock later.
- Payouts allowed for money and custom units, refused for points; never more than Spending.
- Goals and rewards priced in a custom unit, including "Save for this"; moving between goals only within the same unit.
- Removed unit: hidden from form choices and bucket settings, leftover balance still visible and can be paid out or adjusted; disappears at zero.
- A unit from another household is rejected everywhere.
- Visibility: a kid sees a custom unit only if they use it; points-only kid sees nothing new.
- Existing points/money tests still pass unchanged (or say exactly why one had to change).
- Ledger check in every money test: sums by kid, currency, and bucket match the expected balances.

## Finish
- Update `docs/schema.md`, `README.md` if anything I do changes, and the "Where we left off" note in `CLAUDE.md`.
- Tell me the migration and reset commands for the test site.
- Commit in logical steps, push, and open a pull request into `main`.

## How to work with me
- Start with a short plan, including the schema change, and wait for my OK before building.
- Ask before deviating from the decisions or this prompt; flag anything ambiguous instead of guessing.
