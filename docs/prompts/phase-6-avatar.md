# Phase 6 Prompt, Part 1: Avatar and Shop (for Claude Code)

## 0. First: bring the files in
Lesley has attached two files:
- **`chore-tracker-decisions.md`**, the latest decisions log. **Replace `docs/decisions.md` with it exactly**; don't edit or reformat it. If it isn't attached, or it doesn't mention `phase-6-avatar.md`, stop and ask for the current one.
- **`First_Mate_Phase6_Package.zip`**. Its folders match the repo:

| In the zip | What it is |
|---|---|
| `docs/prompts/phase-6-avatar.md` | This prompt |
| `docs/avatar-sample.html` | A working sample of the whole avatar screen (vanilla JS). Its drawing code is tested; reuse it. |
| `api/data/avatar-catalog.json` | Every item, price, unlock, color, and pose |
| `web/avatar/img/*.webp` | 219 images, 512 × 768, already cleaned up |

1. Copy everything in and commit ("Avatar art, catalog, decisions, Phase 6 prompt") before any code changes.
2. Read `CLAUDE.md`, then `docs/decisions.md`, section 15 (Gamification). Where section 15's older bullets and this prompt differ, ask.
3. Serve the repo root and open `docs/avatar-sample.html` to see what we're building. The sample's 140 points, its "jump to a day" buttons, its smiley face, and the notes at the bottom are demo-only.

Phases 1–4 and 4.5 are built. **Phase 5 (Polish) comes after this.** Real kids will use this on the test site, so nothing here may lose or change existing data.

**In this phase:** game points, avatar builder, shop (one piece at a time), first-week unlocks, ranks, the parent's on/off switch, refunds and adjustments.

**Not in this phase:** saved fits, "Buy this fit", the earn plan ("walk the dog two times to earn this"), makeup, games, movement, fantasy color picker beyond the catalog's colors, PWA install, themes, billing.

## 1. Turning it on
- Per kid. In **Add a kid** and **Edit kid**: **"Build-an-avatar: earn outfits by doing chores"**, on/off.
- **New kids start on. Kids already in the database start off** (the migration must do this).
- **Every kid keeps their emoji** (`kids.avatar`). It stays in lists, dropdowns, approvals, and the PIN screen. Relabel that field **"Little figure"** so it isn't confused with the new avatar.
- **Off** means the app looks and works exactly as it does today: no game points, avatar, shop, rank, or Game points field for that kid. Nothing is deleted; turning it back on restores everything.
- While off, no game points are earned. Rank days keep counting if the avatar was ever on.
- **Fresh start:** record when it was first turned on. Only approvals after that moment earn game points or count toward gifts and rank.
- Availability goes through one check in `Money\Plans`, which says yes for every plan for now (this will become a paid feature).

## 2. Game points
- A **separate balance**, never mixed with points, money, or units, and never converted. No pending/locked stage, no Savings/Giving split, no effect from forfeits.
- **Each chore has a Game points value:**
  - Points chore: defaults to the chore's points and **keeps following them** if they change, unless a parent typed a different number. 0 is allowed.
  - Money or custom-unit chore, or a chore with no value: blank means none.
  - On the chore form: under **More options** for points chores; shown as an optional **Game points** field for the others. Only show it if a kid the chore is assigned to has the avatar on.
  - Snapshot it on the chore instance the way `value` is.
- **Earned the moment a chore is approved**, by any route: a parent's approval, mark done, auto-approve, or back-fill. Put this in one place. Careful: the existing `earn` code returns early when a chore has no value, but such a chore can still have game points.
- **Once per approval.** Undoing an approval takes them back. If they were already spent the balance goes **below zero**, which is allowed here only; nothing can be bought until it's positive enough. Undoing an approval must never be refused because of game points.
- Append-only, like the ledger. The balance is always computed.
- The kid sees the balance on the avatar screen and what they just earned. A parent sees it with the kid's money.

## 3. Unlocks and rank
Two different triggers:
- **First approved chore** (at that moment): the kid can build their avatar, and the free items and clothing shop open.
- **Rank days:** household days that are **unlocked** and have **at least one approved chore**. Forfeited days don't add. Count days, not streaks.

| Rank days | What happens |
|---|---|
| 3 | Gift: squishy |
| 5 | Gift: beanie |
| 7 | **Able Sailor.** Accessories can be bought (held items, earrings, necklaces, bracelets, sunglasses). Fantasy skin can be bought. |
| 21, 45, 75 | Bosun, Navigator, Quartermaster (no pieces yet: "New pieces to come") |
| 120 | First Mate, then a star every 30 more days |

- **Nothing earned is ever taken away.** If an undone approval or a changed day lowers the count, reached ranks and gifts stay.
- A parent can adjust a kid's rank days up or down (override, with a note). Only a parent can lower a rank.
- Each milestone shows the kid **one** message, the next time they open the app, on whichever device: "Your avatar is ready to build!" / "New gift: a squishy" (Put it on, Later) / "You made Able Sailor!" If several are waiting, show them one at a time, oldest first.
- **Before the avatar is unlocked,** the kid's screen shows their emoji large with "Your first approved chore unlocks your avatar."

## 4. The avatar
- Use the sample's structure: **Profile** (rank, progress bar, first week, rank ladder), **Me** (body, skin, face, eyes, hair), **Wear** (categories, items, colors), with the avatar always visible. Restyle it to match the app.
- **Reuse the sample's drawing code** (`drawAvatar`, `tintBy`, `drawItem`, poses, sleeves, hanging hold). The layer order and the pose and sleeve rules are tested; don't redesign them. Put drawing in its own module (e.g. `web/js/avatar/draw.js`) that takes a look and the catalog and draws to any canvas.
- **Read everything from the catalog.** Adding an item later must need only new images and one catalog entry, no code changes. Notes on it:
  - `access`: `free`, `gift` (with `giftDay`), or `buy` (with `tier`, `price`, `rank`; `rank` is an index into `ranks`).
  - `bodyVersions`: which bodies have their own image (`-b`, `-c`). `details` and `zones` (`accent`) name the extra layers. `sleeve` and `hold` pick the posed images.
  - The catalog lives in `api/data/` because the API must enforce prices and locks. Serve it to the front end through the API, so there's one copy.
- **Load only the images on screen,** then others as categories open. The sample loads all 219 up front, which is too heavy for a phone. If an image fails to load, skip that layer; never blank the avatar.
- On the kid's home screen, once built, the avatar replaces the big emoji and opens the avatar screen.
- **Starting look:** tee, jeans, sneakers, and the first choice of everything else.
- The saved look (body, colors, what's worn, each item's colors) lives on the server so it's the same on every device. Colors belong to the item, so they come back when it's worn again.
- **Hair, skin tones, faces, eye colors, bodies, and recoloring owned items are always free.**

## 5. The shop
- Every item shows in its place: Wearing, Owned, a price, "Gift in 2 more days," or a lock with the rank name. **Items lock one at a time, never a whole category,** so a gift in a mostly locked category can still be recolored or taken off.
- **Anything can be tried on,** including locked and unaffordable items. The bar under the avatar says "Trying on [item]" with one of: Buy for N / N more points needed / Unlocks at Able Sailor, 3 more days. Trying on never saves.
- **No parent approval to buy.** One tap on Buy, then a confirm.
- **Fantasy skin** is one 120-point purchase that opens every fantasy color. Switching back to human skin is always free.
- **The server decides everything:** price, balance, unlocks, no double purchase from a double tap or two devices (lock the kid, as `Money\Locks::kid` does). Prices come from the catalog, never from the request. Saving a look checks that every worn item is owned.
- Free items always count as owned **by rule**, not from a saved list. (A stale list caused a bug in an early sample.)
- Record the price paid with each purchase, so later price changes don't affect refunds.

## 6. For parents
On the parent's screen for a kid, when the avatar is on:
- Game point balance and recent activity in plain words ("Walked the dog, +10", "Bought Hoodie, −40").
- **Adjust game points** and **adjust rank days**, each with a note.
- **Refund** a purchase: points go back, the item is removed, and if it was being worn, the starter piece (or nothing) takes its place.
- One line of guidance near the chore's Game points field: "Items cost 20 to 75 game points. Fantasy skin is 120."

## 7. Data: propose before building
Start with a plan that includes the schema, and wait for my OK. What I care about:
- New numbered migration(s), MySQL 5.7–compatible. Don't edit shipped ones. Existing data is untouched and existing kids are off.
- I suggest **separate tables** for game points (entries), purchases, reached milestones (with when each was seen), and the saved look, instead of a new currency in `ledger_entries`. That keeps game points out of buckets, goals, rewards, payouts, and the rule about which currencies a kid sees. Say so if you have a better reason to do otherwise.
- All time through `Clock` / `HouseholdTime`. Rank days have to be right after settlement and after back-fills and overrides on past days.
- `scripts/deploy-cpanel.sh` must publish `web/avatar/` and `api/data/`, and clear out old avatar files the way it does `js` and `css`. Make sure browsers pick up changed images after a deploy.

## 8. Seed data
Alex: avatar on, 8 rank days, some game points, two purchases, a built avatar. Sam: avatar off. Add a third demo kid with the avatar on and no approved chores yet, to try the first-day flow. Don't change the existing demo links.

## 9. Tests (PHPUnit, shared clock)
- Switch: existing kids off after the migration, new kids on, off hides everything and earns nothing, off then on restores everything, only approvals after first turning on count.
- Game points: every approval route earns once; defaults follow the chore's points until overridden; money, unit, and no-value chores; double-tapped approval; undo; undo after spending goes negative; a forfeited day keeps game points; no game point ever reaches `ledger_entries`.
- Milestones: first approval opens the avatar before the day unlocks; exact days 3, 5, 7, 21; forfeited and empty days don't count; two chores in one day count once; back-fill and overrides on past days; nothing is taken away after an undo; parent adjustments; each message shows once.
- Shop: price from the catalog; not enough points; locked by rank or gift day; already owned; two purchases at once; fantasy skin; refund, including an item being worn; another household's kid is refused; a kid can't call parent actions.
- Look: can't save unowned, locked, or unknown items; gifts can be worn, recolored, and removed while the rest of the category is locked.
- Catalog: every image it implies exists (all body versions, details, accents, hair parts, poses, sleeves, erase masks); every price matches its tier.
- All existing tests still pass unchanged, or say exactly why one had to change.
- Click through in a real browser at phone width: first day, a gift, buying, trying on a locked item, each hold (ball, squishy, bag), all three bodies.

## 10. Finish
- Update `docs/schema.md`, `README.md` or `SETUP.md` if anything I do changes, and "Where we left off" in `CLAUDE.md`. Add a short "How to add an avatar item" to the docs.
- Tell me the deploy steps and the migration command. **Never a reset.**
- Commit in logical steps, push, and open a pull request into `main`.

## How to work with me
- Start with a short plan, including the schema, and wait for my OK before building.
- Ask before deviating from the decisions or this prompt; flag anything ambiguous instead of guessing.
- Plain, readable vanilla JavaScript. I maintain small changes myself.
