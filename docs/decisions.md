# Chore Tracker — Decisions Log

*Started Oct 28, 2026. Family chore tracker built first for Lesley's family, designed to be monetized later. Hosting: Bluehost, PHP + MySQL (like Recall Studio), new domain, NOT on stayingatthehelm.com. Name: TBD (working name "Chore Tracker"). Candidate tagline: "Earn it, then unlock it."*

---

## Design principle (applies to every phase)
**Few settings, smart defaults, and parent override as the safety valve.**
- Before adding a setting, ask: would a typical family actually change this regularly? If not, give it a sensible default and let the parent override the result when life happens.
- Optional settings go behind a "More options" link so the basic forms stay short.
- Don't build for an exception until real use shows it happens often.
- *Later/paid idea:* "More options" can also hold special-use-case settings a family can turn on — a natural paid upgrade. Not part of Phase 1.

## 0. Build process & architecture (decided Oct 28; updated Nov 23)
- **Planning and decisions happen in the claude.ai Chore Tracker Project** (easier to navigate; works from phone). This log stays the source of truth; the repo keeps a copy at `docs/decisions.md`.
- **Repository:** `LesleyPLangdon/choreTracker` on GitHub (public).
- **Building happens with Claude Code** (not Google AI Studio). **Big builds** (new projects, whole phases) run in the Claude desktop app, outside Codespaces, to save Codespaces hours. **Later edits and updates** will often happen in a GitHub Codespace; the repo includes a `.devcontainer` so a Codespace opens ready to go (decided Nov 23). Reasons for Claude Code:
  - The core of this app is ledger logic that must be exact.
  - Claude can run PHP + MySQL and test scenarios directly.
  - Every change is a git commit.
- **Testing (decided Nov 23):**
  - Claude Code runs the automated tests in its own environment before each commit.
  - Lesley's hands-on testing happens on a **test site on Bluehost** (its own test address and database, demo family only, never real data).
  - The test site **pulls from GitHub through cPanel's Git Version Control**, so there's no manual download/upload.
- **Public repo:** no secrets in git; settings live in a git-ignored `config.php` on Bluehost.
- **Where things live (Nov 25):** the claude.ai project holds only this log, to keep new chats light. Phase prompts, README, SETUP, and schema live in the GitHub repo (`docs/prompts/`, etc.). Planning happens in project chats; deployment questions go to a separate chat pointed at `SETUP.md`; Claude Code starts a fresh session per phase or fix.
- **Repo docs:** `README.md` (how Lesley works), `CLAUDE.md` (working rules for Claude), `SETUP.md` (Bluehost setup and deploy), `docs/schema.md`, `docs/decisions.md`, `docs/prompts/` (one prompt per phase).
- **Server versions (Bluehost):** PHP 8.4; Percona Server 5.7.44 (MySQL 5.7). Use only MySQL 5.7–compatible SQL (no CTEs, no window functions; CHECK constraints not enforced). No runtime Composer packages (don't assume Composer on the server).
- **Architecture: API-first.**
  - A **plain PHP JSON API** (no heavy framework) holds all rules and data.
  - A **separate single-page front end in vanilla JavaScript, HTML, and CSS — no framework, no build step** (native ES modules). Chosen so Lesley can maintain small changes and bugs herself.
  - **Bearer-token auth** (not PHP session cookies) so the same API works from a phone app.
  - Reason: the same front end can later be wrapped as a phone app (e.g., Capacitor, which works with plain web front ends) without rebuilding rules or data. Keep phone-app conversion in mind throughout the build.
- **Ledger design:** money and points live in an append-only ledger with signed whole-number amounts (points whole; money in cents). Balances are always computed from the ledger, never stored as editable numbers.
- **Time:** timestamps stored in UTC; "today" is calculated from the household's time zone and end-of-day time, through one shared clock so end-of-day rules can be tested by simulating a different time.
- **Build in phases**, testing each with Lesley's family before the next:
  1. Foundation — parent accounts, household (incl. time zone), kid profiles + links + PIN, full database schema, plan field, test site on Bluehost. *(Prompt: docs/prompts/phase-1.md)*
  2. Chores — create/schedule (incl. slots and times), kid "done," undo, approve / send back (with note) / auto-approve, approvals list, available-from, late flag, earnings recorded as pending. *(Prompt: docs/prompts/phase-2.md)*
  3. Rules — required chores, lock/unlock, end-of-day forfeit, overdue/expire, back-fill, override.
  4. Money flow — buckets, Spending, goals, rewards, challenges.
  4.5. Custom units — replace the fixed points/money list with household currencies (see 2). Planned Dec 21; build before gamification.
  5. Polish — PWA install, theme.

## 1. Platform & access
- Web app, accessed mainly from phones via links. Plan to make it installable to the home screen (PWA) so it opens full-screen like an app.
- **Household is the top-level unit.** A household holds multiple parents and multiple kids (both parents can approve, assign, override). A second parent joins by invite.
- Each household has a **time zone** (used for end of day, chore times, and challenge windows).
- **Parents** have accounts: email + password (same conventions as her other apps).
- **Kids have profiles, not accounts:** nickname, avatar, simple PIN. No email, no PII. Keeps the only account holder an adult (COPPA-friendly for later commercial use).
- **Kid access:** a parent puts the kid's link on the kid's device; the kid enters their PIN to open it. The link uses a long, unguessable token; wrong PIN attempts are limited; parents can reset a link if it gets shared.
- Each household carries a **plan field** from day one so features can be switched on per tier later.

## 2. Currencies (points and money)
- Two currencies: **points** and **money**. **They work identically and have the same features** — "money" is just a label for points that a family may choose to use. A family can use one or both.
- Each chore earns one currency.
- Currencies stay separate (no conversion between them).
- **Money is a ledger only.** The app tracks earned / owed / paid out; real money changes hands in real life. No payment processing.
- The kid sees a **running total of what they've earned**, separate from goals.
- **Rounding:** points are whole numbers. Money is stored in cents. When bucket percentages don't divide evenly, the remainder goes to Spending.
- **How families use them (Nov 24):** a common pattern is **points for everyday expectations** (make bed, brush teeth, homework), spent on rewards, and **money for extra jobs** (raking leaves, cleaning cabinets), saved, put toward goals, or paid out.
- **Different kids can use different currencies** (a 5-year-old on points only, a 12-year-old earning money). No per-kid currency setting: a kid's screens show a currency only if that kid has a chore, balance, goal, or bucket setting in it.
- *Gamification adds a separate game-points balance — see 15.*
- **Custom units (decided Dec 21):** parents can create their own unit (e.g., Robux, screen-time minutes).
  - **A custom unit works like money:** it's distributed and used outside the app, so it has **payouts**, and its chores get the optional **Game points** field. Differences from money: **whole numbers** and **its own name**. **Name only, no emoji** (decided Dec 21) — we can't pick an emoji when we don't know what the unit will be.
  - Example: screen-time minutes earned minute-for-minute for reading, paid out when used, instead of being a reward.
  - Buckets still exist per kid per unit but default to 0%, so no extra settings.
  - **Households can have more than one custom unit;** the number allowed is a paid-tier factor (free count decided with free vs. paid).
  - Build note: currency is currently a fixed `ENUM('points','money')` in 7 columns and ~20 code files, so this is a core ledger change → its own phase (4.5).
  - **Rename and remove (decided Dec 21):** renaming is allowed any time (history shows the new name). Removing works like removing a chore: the unit is hidden from new chores, goals, and rewards, and its history is kept.
  - **Build defaults (Dec 21, can change):** free plan allows 1 custom unit until free vs. paid is decided; a unit can't be removed while an active chore, reward, or live goal uses it; kids' leftover balances in a removed unit stay visible so a parent can pay them out.
  - Phase 4.5 prompt: `docs/prompts/phase-4-5.md`.

## 3. Where earnings go
**Order of operations:**
1. Chore approved → earnings sit **pending/locked** until the day's required chores are done.
2. On unlock, **parent-set buckets come off the top automatically** (e.g., 10% Savings, 10% Giving). Kid can't touch them.
   - A parent **Savings** bucket represents money moving into a real savings account (the parent marks it transferred).
   - **Giving** bucket for charitable giving.
   - **Bucket percentages are set per kid, per currency** (confirmed Nov 24). Default 0%.
   - **Savings = long-term savings.** The kid sees it but can't move it; the parent marks amounts transferred to a real account. **Giving:** the parent marks amounts given.
3. The remainder lands in the kid's **Spending** balance.
4. The kid **moves from Spending into goals** when they choose (envelope-style). This decides "what goes in which pile" when there are multiple goals.
- **Forfeited days never reach the buckets.**
- **Payouts (decided Nov 24; custom units added Dec 21):** money and custom units only. The parent records a payout ("I gave her $5", "she used 30 minutes"), which comes out of Spending. Points leave through rewards, goals, or parent adjustments.
- Parents can adjust any bucket with a note, never below zero.
- Both parents and kids see a plain-language **activity list** built from the ledger.
- *Later/paid idea:* kid-set auto-split into goals.

## 4. Savings goals
- Kid saves toward something with a **progress bar**; works for points or money (e.g., "new game = 400 points").
- A goal is priced in one currency.
- **Kid creates the goal, parent approves.**
- **Free: one active goal per kid. Paid: several.**
- **Parent is notified when a goal is reached** (in-app for v1; see Notifications).
- **Goals vs. Savings (Nov 24):** Savings is long-term; a goal is saving for something specific. Goal money is the kid's own money set aside from Spending, and the purchase comes out of the goal.
- The kid can move money back from a goal into Spending (visible in the activity list). Cancelling a goal returns its balance to Spending.
- When a goal is reached, the parent marks it **Used**; that takes the goal's balance out (any extra goes back to Spending). A parent can mark it used early (override).
- Parents can also create a goal for a kid directly.
- **Goal links (Nov 24):** a goal can have an optional link to the item (e.g., the baseball bat the kid picked out) along with the price. The parent sees it when approving; a kid's later change to the link or price goes back to the parent. Links open in a new tab and are never previewed.
- **Moving between goals (Nov 24):** the kid can move money directly from one goal to another (same currency). With one active goal on the free plan, this matters on plans that allow several.

## 5. Rewards (v1 — base feature)
- **Parent creates rewards** the kid can earn, each with a name and a value.
- A reward is priced in one currency (same as goals). **Usually points**; money pricing is there for families that work only in dollars (Nov 24).
- Parents can limit a reward to certain kids (default: all kids).
- A kid can request only if Spending covers the price; the price comes out on approval. Kids can cancel a request before approval.
- **"Save for this":** for a reward that costs more than the kid has, the kid can start a goal for it (auto-approved, since the parent created the reward). When reached, the reward is paid from the goal first.
- **Flow:** kid picks a reward → request → parent approves → value comes out of the kid's **Spending** → parent delivers it in real life.
- *Later/paid ideas:* a fuller rewards store (categories, images, kid wish lists).

## 6. Challenges (v1 — earned rewards, decided Oct 28)
- A **challenge** is a reward earned by completing chores a set number of times within a time window. It **costs nothing** (no ledger entries).
- Parent sets: the reward, which chore(s) count (**one or more**), the target number, and the **window**.
- **Windows start and end at times the parent sets**, and can repeat or happen once:
  - **One time only:** a start date-time and an end date-time.
  - **Daily:** a start time and an end time, with the same day-of-week picker as chores (e.g., weekdays only).
  - **Weekly:** a start day + time and an end day + time.
- **What counts:** a completion counts if the kid **reported it within the window** and a parent approves it (approval can come after the window closes; parents verify all chores anyway).
- **Independent of forfeits:** completions still count toward a challenge even if that day's earnings were forfeited.
- Kid sees a **progress bar** ("5 of 7 walks"). When the target is reached, it appears in the parent's approval list; parent marks it delivered.
- Per-day limits come from chore slots (see Chores).
- **Examples:**
  - Walk the dog 7 times by Friday 5:00 PM → open gym. One chore (Morning + Evening slots, so at most 2 a day), target 7, weekly window Friday 5:00 PM to Friday 5:00 PM.
  - Ready for school by 7:30 → 30 minutes of TV after school. Three chores (dressed, teeth, backpack), target 3, daily on weekdays, 6:00–7:30 AM.
- Challenges are also how the app rewards being **on time** — a positive framing instead of penalizing lateness.

- **Phase 4 build details (accepted Nov 24):** a challenge created while its window is already open counts everything reported in that window; a daily window must end the same day it starts; challenges can be created and removed but not yet edited (later improvement); the bucket split rounds each share down on each unlock, with the rest to Spending, so very small amounts can give 0 to Savings or Giving; a kid's Goals link always shows, Rewards and Challenges only when there are any.

## 7. Chores
- **Daily (recurring)** and **occasional (one-off)** chores.
- **Scheduling (v1):** daily chores have a day-of-week picker (covers "weekdays only" and "weekly on Saturday"). One-off chores have an optional due date.
- **One-off chores with a due date (decided Nov 23):** they show on the kid's list **from the day they're created, every day until done**, with the due date shown ("Due Sun"). The kid can work on it a little at a time and taps Done when finished (e.g., rake the front yard by Sunday). One instance, never duplicate copies. Earnings belong to the day it's reported done.
- **What the kid sees:** today only — today's repeating chores plus open one-off chores. No preview of future days.
- **New or changed chores show up the same day**, the next time the kid's list loads. Today's chores are created on demand when a view loads (no server cron job for this). Screens refresh when the app is opened, with a refresh control and light polling.
- **Editing a chore** applies from today forward; past days and anything already reported or approved keep their original details. **Removing** a chore deactivates it and keeps its history.
- **Slots (decided Oct 28):** a chore can happen more than once a day. Each chore has one or more **slots** (e.g., Morning and Evening); each slot can be completed once per day.
- **Times (decided Oct 28):** any slot can have an optional **due-by time** and an optional **available-from time** (household-local). Examples: brush teeth — Morning due by 8:00, Evening available from 6:00 PM; walk the dog — Morning and Evening slots.
- **Due-by is soft (decided Oct 28):** after the due-by time, the kid can still mark the chore done; it is flagged **late** so the parent can see it. **The end of the day is the hard cutoff** — no second time to set.
- **Multiple kids:** assigning a chore to several kids creates a separate copy per kid; each completes and earns on their own. Shared "whoever does it first" chores are a later idea.
- A chore may or may not carry a value.
- **Completion flow:** assigned → kid reports done → parent approves or sends back. Parent can also mark complete directly.
- **Phase 2 build details (accepted Nov 23):**
  - Editing can't switch a chore between repeating and one-time, or change which kids it's assigned to; remove it and add a new one (history is kept).
  - "Late" means strictly after the due-by time. A parent's Mark done is never flagged late.
  - Chores appear from the day they're created; nothing is created for past days.
  - Slot times follow the household day (with a 2:00 AM day end, an "evening from 6 PM" slot is still open at 1 AM).
- **Undo (decided Nov 23):** the kid can undo "Done" until a parent approves it.
- **Send back note (decided Nov 23):** the parent can add an optional short note, shown to the kid.
- **Auto-approve:** per-chore on/off toggle (v1).
- **Changing schedules (e.g., bus days vs. drive days):** no setting for now. Due-by is soft, so a drive day doesn't affect earnings; if it affects a timed challenge, the parent marks the challenge earned. A "today only" time change can come later if real use shows it's needed.

## 8. Required chores
- A chore can be marked **required**. It may or may not be worth anything itself.
- Until the day's required chores are done, that day's earnings show **grayed out / locked** (visible but not counted).
- Completing the required chore(s) **unlocks** them. **A late required chore still unlocks the day** — forfeiting is for chores that never got done.
- If the day ends with a required chore undone, that day's earnings are **forfeited** (unless a parent overrides).
- **End of day:** midnight in the household's time zone by default, adjustable per household.
- **Phase 3 rules (decided Nov 23):**
  - **Every slot** of a required chore is required (required brush teeth = morning and evening).
  - **Reported counts against forfeit; approval moves the money.** If every required chore was reported by end of day, the day isn't forfeited. Earnings move from pending to Spending when every required chore is **approved**. If a required chore is reported but not yet approved when the day ends, the day **waits on a parent**: approving unlocks it; sending it back after the day ended forfeits it (overridable).
  - A **required one-time chore** only gates its due date (or its creation day if there's no due date).
  - Making a chore required, or adding a required chore, **takes effect the next day**; an unlocked day never re-locks from a mid-day edit.
  - A **day with no required chores** is unlocked from the start; earnings go to Spending as they're approved.
  - **Days nobody opened** are settled the next time anyone opens the app (no cron needed; an optional settle script exists for a cPanel cron later).
  - **Back-fill and day overrides reach up to 7 days back.** Balance adjustments can happen any time but can't take Spending below zero.
  - **Phase 3 build details (accepted Nov 23):** a required chore finished after its day ended doesn't restore a forfeited day (back-fill or an override does); a manual unlock or forfeit sticks and automatic rules never undo it; days waiting on a parent show in the approvals list but not the badge; a day that already unlocked stays unlocked if an approval is later undone (the parent can forfeit it manually).
  - The test site's **simulated time** lets Lesley test end-of-day rules without waiting for midnight.

## 9. Overdue behavior
- Per-chore setting: **Expires** (drops off after its due day) or **Carries over** (stays, listed as overdue).
- Defaults: daily chores expire; one-off chores carry over.
- **No stacking:** a carry-over chore shows once as overdue, never as multiple copies (avoids "three overdue morning tooth-brushings"). Only the most recent undone instance carries over; older ones become missed.
- Completing an overdue chore earns on the day it's reported.
- Expired chores leave the kid's view but stay in the parent's history as **missed**.
- Parents can **back-fill** past days ("it was done, we just didn't tap it"); back-filling a required chore unlocks that day's earnings.

## 10. Parent override — universal rule
- **A parent can override anything**, always (approvals, forfeits, missed chores, late flags, balances, goals, rewards, challenges, game points, rank).

## 11. Notifications
- **No push notifications in v1.** When they come, web push for the installed web app may cover it without a store app (see 14).
- v1 uses an in-app "needs your approval" list / badge for parents (approvals, goal requests, reward requests, goals reached, challenges earned).

## 12. Themes & age range
- Should feel right for all ages — not babyish for older kids.
- Treat **themes** (visual skins; cheap to add over time; natural paid feature) separately from **age-appropriate layout/tone** (big picture buttons vs. clean list).
- v1 ships with **one theme**.

## 13. Free vs. paid (sketch — not final)
- Principle: Free is genuinely useful for one family; paid adds scale, convenience, and fun.
- **Lesley's instinct (Nov 24): don't limit the number of kids; limit features.**
- Decided: goals (1 active free / several paid). Basic rewards list and challenges are in v1.
- **Extras sorted into three groups (decided Nov 25)** — use these when deciding tiers:
  1. **Unfinished pieces (all plans; not really extras):** editing challenges; "today only" schedule changes (only if real use shows the need); push notifications for the installed web app.
  2. **Scale & convenience (natural paid):** multiple goals, more than one custom unit, kid auto-split, longer history, more active challenges, shared "whoever does it first" chores, special-use-case settings under "More options."
  3. **Fun (paid layer families want rather than need):** gamification (see 15), extra themes, a fuller rewards store, age-based layouts.
- Planning order: gamification first (Lesley thinks it will make a difference with her daughter), then the other groups, then free vs. paid.
- Existing tier names from her other apps (Free → Plus → Plenty) may or may not carry over.

## 14. Extras & business (planning after Phase 4)
- **Web first; app stores not decided (Nov 24).** Lesley isn't sold on a store app; the web must stay central. Plan: an installable web app (PWA) is the primary way onto phones — same site, no app store.
  - **Installing:** on Android and desktop Chrome/Edge, the app shows its own **Install** button (one tap, then the browser's confirm). On iPhone, Apple doesn't let a site install itself; the app shows a short visual guide (Share → Add to Home Screen) only on iPhone, only in the browser, and hides it once installed. Since iOS 26, home-screen sites open as web apps by default.
  - **A kid's icon should open straight to that kid's PIN screen** (install from the kid's link). Test on a real iPhone.
  - **Notifications don't require a store app:** iPhone supports web push for home-screen web apps (iOS 16.4+). Revisit when notifications come up.
  - A store app (e.g., Capacitor wrapper) stays possible later for discovery; the API-first design keeps that door open.
- **Sites:** keep the current Bluehost test site as **Lesley's family's own site** (also used to try improvements); make a **new site for distribution**.
- **Name (chosen Nov 24): First Mate.** Working subtitle: **"Chores you steer together"** (fits the App Store's 30-character limit).
  - Why: the parent is captain (sets the course, can override anything); the kid is first mate (real responsibility, steers their own day, more of the wheel over time). Ties to the Staying at the Helm philosophy: "Being in the loop means you check. Being at the helm means you decide."
  - Candidate tagline: "You set the course. They learn to steer." Earlier candidate: "Earn it, then unlock it."
  - **Before committing:** existing App Store apps already use "First Mate" (two boating apps, and Mercury Marine's "1st-Mate" boat system), so the store listing needs a longer unique name (e.g., "First Mate: Family Chores"). Check the domain, App Store/Google Play, and a USPTO trademark search.

## 15. Gamification (planning started Nov 25; paid feature)
- **Concept:** avatar as a crew member, gear/skins as uniforms and equipment, ranks that grow with responsibility (Deckhand → Able Seaman → First Mate), challenges as voyages, goals as treasure. Shapes the Phase 5 visual theme.
- **No mini-games for now (Nov 25):** expensive to build and maintain, and they compete with rewards that are often screen time. Ranks, voyages, and treasure are the game layer until real use says otherwise.
- **Gear (decided Nov 25):** rank unlocks which gear is available; the kid buys unlocked gear with **game points**. Money never buys gear.
- **Game points (decided Nov 25):**
  - A **separate balance.** Spending game points never touches regular points, and vice versa.
  - **Points chores:** game points always equal the chore's points (no extra field).
  - **Money chores:** an optional **Game points** field, shown only when gamification is on; blank = none (e.g., walk the dog = $1 + 10 game points). This replaces the earlier "game points for finishing all chores" idea.
  - **Added when the chore is approved**, not on unlock, so a kid sees right away that one more chore buys something ("if I walk the dog, I can buy it").
  - Full amount; buckets don't apply.
  - **Independent of forfeits** (like challenges): a forfeited day loses real earnings but keeps game points. Rank is what rewards responsibility.
  - **Undoing an approval takes the game points back.** If already spent, the game balance can go below zero, and no gear can be bought until it's positive again.
- **Rank (decided Nov 25):**
  - Counts **total unlocked days**, not streaks (no cliff for sick days, vacations, or time at another household).
  - A day counts only if **at least one of the kid's chores was approved** that day (so automatically unlocked empty days don't count).
  - **Rank never goes down.** A forfeited day just doesn't add. Parents can adjust (override).
  - **Fixed ladder, no settings:** about 5–6 ranks; first promotion in about a week, later ones take longer. **First Mate is the top rank** (the parent is always Captain). After First Mate, the kid keeps earning small extras (e.g., stars on the rank).
  - Exact rank names and spacing get decided with the gear design, since rank decides which gear unlocks.
- **Later (after the build):** parent guidance — not rules — suggesting a weekly range of points that keeps the game fun.
- **Avatar (decided Dec 21):** **built from parts** (what Lesley's daughter wants, worth the extra work). **Start still (no movement)**, but design the parts so movement can be added later. It shows in the **kid's profile** for sure; more places are possible add-ons later (e.g., a dog-walking reminder showing her avatar walking the family dog).
- **Open (next up):**
  - Gear design (its own conversation): catalog, prices, which rank unlocks what; rank names and spacing; how avatar parts are made so gear fits every combination.

## v1 scope
**In:** household with multiple parents + time zone; kid profiles with link + PIN; chores (daily with day picker, one-off with due date, slots with optional available-from and soft due-by times, points or money); completion/approval flow with per-chore auto-approve; late flag; required chores with lock/unlock and forfeit; overdue behavior; back-fill; parent override; buckets; Spending; one goal per kid; rewards (parent-defined, kid requests, parent approves); challenges (one-time, daily, or weekly windows); in-app approval list; one theme; plan field.

**Later:** multiple goals, extra themes, age-based layouts, kid auto-split, fuller rewards store, shared chores, "today only" schedule changes, special-use-case settings, push notifications (with phone app), longer history, billing, gamification.

## Open / next up
- **Name:** First Mate (chosen Nov 24); subtitle and availability checks pending.
- **Phases 1–3:** built, merged, and deployed to the test site (Phase 3 merged Nov 23).
- **Phase 4:** built, merged (PR #4, Nov 24), and deployed to the test site with migrations 007 and 008 run (confirmed Dec 21). Next: test with the family.
- **Custom units (Phase 4.5):** decided Dec 21 (see 2); prompt written. Next: run it in Claude Code.
- **Gamification:** gear design conversation next (see 15).
- **Extras planning (started Nov 25):** gamification first — gear, game points, and rank decided; see 15 for what's next. Then the other extras groups (13), then free vs. paid.
