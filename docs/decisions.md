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
- **A parent can override anything**, always (approvals, forfeits, missed chores, late flags, balances, goals, rewards, challenges, game points, rank, shop purchases).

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
- **Concept:** avatar as a crew member, gear/skins as uniforms and equipment, ranks that grow with responsibility (Deckhand → … → First Mate; full ladder under Rank), challenges as voyages, goals as treasure. Shapes the Phase 5 visual theme.
- **Games (updated Dec 27):** no mini-games are being built now (expensive to build and maintain). **Lesley plans to add games a kid can purchase later**, as another category in the same shop, priced in game points like everything else.
- **Gear (decided Nov 25):** rank unlocks which gear is available; the kid buys unlocked gear with **game points**. Money never buys gear.
- **Parent controls (decided Dec 27; reaffirmed Dec 29):** a parent can **turn off the avatar and/or games**. Some families want a plain chore tracker without the distraction; others will see the avatar as an incentive. The site already gives each kid a little figure (an emoji the parent picks), used on about a dozen screens. The switches are **per kid** (a 5-year-old and a tween can differ).
  - **How the avatar switch works (decided Dec 29):** asked when a parent **adds a kid** and shown in Edit kid ("Build-an-avatar: earn outfits by doing chores"), not hidden under More options, because it shapes the kid's first day. **New kids start on; kids already on the site start off** until a parent turns it on.
  - **The little figure stays for every kid**, avatar on or off, and is still used in lists and menus. Off = the app looks and works as it does today.
  - **Fresh start:** only chores approved after the avatar is first turned on count toward game points, gifts, and rank.
  - While the avatar is off, the kid's avatar shop and builder are hidden; games likewise once they exist. If **both** are off, game points stop being earned and the Game points field is hidden for that kid, but the existing balance and owned items are kept for when it's turned back on. Rank keeps counting regardless.
- **Game points (decided Nov 25; updated Dec 27):**
  - A **separate balance.** Spending game points never touches regular points, and vice versa.
  - **Every chore has a Game points value (Dec 27).** For **points chores**, it **defaults to the chore's points** and sits under More options; most parents never touch it, but a parent can change it per chore (e.g., "make bed" = 5 points, 1 game point). For **money and custom-unit chores**, it's the optional **Game points** field (blank = none, e.g., walk the dog = $1 + 10 game points). Shown only when gamification is on. No household-wide rate (considered and rejected: it adds work for families who want to set avatar points themselves).
  - **Added when the chore is approved**, not on unlock, so a kid sees right away that one more chore buys something ("if I walk the dog, I can buy it").
  - Full amount; buckets don't apply.
  - **Independent of forfeits** (like challenges): a forfeited day loses real earnings but keeps game points. Rank is what rewards responsibility.
  - **Undoing an approval takes the game points back.** If already spent, the game balance can go below zero, and no gear can be bought until it's positive again.
- **Shop pricing (decided Dec 27):**
  - **One fixed price list** for everything in the shop (clothes, hair, makeup, fantasy skin, later games) — prices mean the same thing in every family.
  - **Price tiers** instead of pricing items one by one: **Basic 20** (tee, leggings, beanie) · **Standard 40** (hoodie, jeans, skirt, sneakers, cap) · **Statement 75** (Lucky L fleece, puffer, boots, slippers) · **Special 120+** (rank-locked pieces, fantasy skin). Lesley: "the point ranges sound about right." (Items in the free starter set below are free regardless of tier.)
  - **Item values (accepted as a starting point, Dec 29):** the examples in the tier list above are replaced by this list.
    - **Free from the start:** tee, wide-leg jeans, chunky sneakers, sundress, round glasses.
    - **Free gifts:** squishy (day 3), beanie (day 5).
    - **Basic 20:** leggings, denim shorts, slip-ons, studs, friendship bracelet. (Shorts and slip-ons are here so kids with few points have more than one cheap clothing item.)
    - **Standard 40:** hoodie, striped long-sleeve, ruffle blouse, cardigan, cargo pants, pleated skirt, fleece joggers, baseball cap, bucket hat, hoops, star drops, choker, beads, heart pendant, bangles, sunglasses, basketball, soccer ball, volleyball.
    - **Statement 75:** Lucky L fleece, denim jacket, puffer, boots, slippers, mini bag.
    - **Special 120:** fantasy skin.
    - Total to buy everything: 1,430 points (about 14 weeks at 100 a week). The parent guidance numbers below need recalculating from this list when that screen is written.
  - **Parent guidance, not rules:** the app tells parents what outfits cost so they can set chore values, e.g., "An outfit costs between **40 points** (a basic top and bottom) and about **340 points** (hat, top, bottom, jacket, and shoes, all statement pieces)." A kid earning ~100 game points a week can add a piece every few days and build a full statement outfit in a few weeks.
- **Free vs. bought (decided Dec 27):**
  - **Free set is fixed, not "pick 5"** (pick-N rejected: kids change their minds, it needs swap rules, and every new style raises "is this one of my free ones?"). The free set can be **substantial** — big enough that every kid is seen.
  - **Free now:** all three bodies, all 12 human skin tones, all 3 current faces, eye colors, **all current hairstyles**, recoloring any item the kid owns, and a **starter outfit: tee, jeans, sneakers, and the sundress** (Lesley: a family where girls don't wear pants shouldn't have to pay).
  - **Rule — no one pays to be themselves or dress by their family's norms:** every hair texture always has at least one free style; paid hair is the *fancier version* (locs in a high bun, braids with beads), never the texture itself. Likewise a free option for modest/cultural dress (the sundress now; head coverings like hijab, when added, should be free).
  - **Bought:** everything else — other clothes, hats, jackets, new hairstyles beyond the free set, **makeup**, fantasy skin, later games.
  - **Makeup (decided Dec 27):** earned, not free (Lesley wants her daughter to earn long lashes and eye makeup). Built as **separate layers on top of the face** (long lashes, eyeliner, eyeshadow, lip color), not new face drawings — every makeup item works on every face, current and future; shadow and lip color can be recolorable; each is a shop item with a tier price. The 3 current faces stay free and plain. Layer goes after the face (before iris/brows as the art requires).
  - **Fantasy skin (decided Dec 27):** **unlocks at the second rank** (about a week in — a promotion perk), then **one purchase (Special tier, 120)** opens the full fantasy color picker (zombie, alien, any color). No per-color charges, since each color is just a tint. **Switching back to human skin is always free.**
- **Rank (decided Nov 25):**
  - Counts **total unlocked days**, not streaks (no cliff for sick days, vacations, or time at another household).
  - A day counts only if **at least one of the kid's chores was approved** that day (so automatically unlocked empty days don't count).
  - **Rank never goes down.** A forfeited day just doesn't add. Parents can adjust (override).
  - **Fixed ladder, no settings:** about 5–6 ranks; first promotion in about a week, later ones take longer. **First Mate is the top rank** (the parent is always Captain). After First Mate, the kid keeps earning small extras (e.g., stars on the rank).
  - **Ladder (decided Dec 27):** **Deckhand** (start) → **Able Sailor** (7 days; unlocks fantasy skin) → **Bosun** (21 days) → **Navigator** (45 days) → **Quartermaster** (75 days) → **First Mate** (120 days; top-rank exclusives, then a star every 30 days). "Days" = unlocked days with at least one approved chore, so a kid doing chores most days reaches First Mate in about 4–5 months. "Able Sailor" replaces "Able Seaman" so every name is gender-neutral.
  - **What rank unlocks:** **accessories at Able Sailor** (exception added Dec 29, see First-week unlocks) and **Special-tier** pieces. Basic, Standard, and Statement **clothes** are always buyable with points, so a new kid has plenty to want; each promotion opens new exclusives.
  - **Locked pieces are visible** in the shop with a lock and "Unlocks at [rank]" (seeing what's coming is part of the motivation).
  - **Where rank shows (decided Dec 29):** on the **kid's profile** (rank, progress bar, days to the next rank) and on **locked items** ("Unlocks at Bosun, 9 more days"). No rank label on the avatar/shop screen, where it does nothing. The sample shows this, with fantasy skin locked; locked colors can still be tried on.
  - **First-week unlocks (decided Dec 29):** days 3, 5, and 7 are counted the same way as rank (unlocked days with at least one approved chore); building the avatar opens at the very first approval, without waiting for the day to unlock. No parent setting. Reason for the gifts (Lesley): we can't control how many points parents give, so every kid should get some of the fun regardless.
    - **Start:** the kid's **little figure** stands in for the avatar (replaces the smiley-face idea, Dec 29; the sample still shows a smiley).
    - **First approved chore:** the kid is invited to **build their avatar** (the next time they open the app after the approval). The free set and the clothing shop open.
    - **Day 3:** the **squishy**, free. **Day 5:** the **beanie**, free.
    - **Day 7 (Able Sailor):** **accessories open for buying** (held items, earrings, necklaces, bracelets, sunglasses), and fantasy skin can be bought.
    - **Round glasses are in the free set from the start** (a kid who wears glasses shouldn't have to earn or buy them).
    - **Items lock one by one, never a whole category,** so a gift in a mostly locked category can still be worn, recolored, or taken off. Locked items show in place with a lock and can be tried on.
  - **New releases** (each new art round) appear for every kid, each item either buyable now or tied to a rank.
- **Outfit builder and earn plan (Lesley, Dec 27):**
  - The kid can **build an outfit** (try on any piece, owned or not, for free) and **see what it would cost**; unowned pieces show a price tag.
  - **Buying (decided Dec 27):** **"Buy this fit"** buys every unowned piece in the outfit with one confirm; single pieces can also be bought on their own. **No parent approval** — game points are the kid's once chores are approved, and buying is the payoff. Parents can still override/refund (see 10). Rewards and goals still go through parents.
  - **Not enough points:** the buy button becomes the **earn plan**, and the kid can **save the fit** to come back to.
  - The earn plan looks at that kid's chore list and **says what they could do to earn it**, e.g., "Walking the dog two times and unloading the dishwasher would earn you enough points to buy this fit."
  - **How it picks (decided Dec 27):** the **fewest chores balanced with the fewest days**. Repeats are fine (suggesting "walk the dog 5 times" is okay if that's what it takes). Only chores assigned to that kid that earn game points, within what their slots and schedule allow. Points already approved count toward the total.
- **Build note (Dec 27):** an item's "owned" status must not depend on a saved list that can go stale; free/starter items always count as owned (a stale saved list caused a "Buy for undefined" bug in the sample).
- **Avatar (decided Dec 21):** **built from parts** (what Lesley's daughter wants, worth the extra work). **Start still (no movement)**, but design the parts so movement can be added later. It shows in the **kid's profile** for sure; more places are possible add-ons later (e.g., a dog-walking reminder showing her avatar walking the family dog).
- **Look and art (Dec 27):**
  - **The bar:** Lesley's daughter is a tween who spends real time on her Roblox avatar and loves Dress to Impress. The avatar must **not look childish**: tween/teen fashion-doll proportions, current fashion, face options (light makeup). The nautical theme is the world (ranks, voyages, treasure), not a limit on the wardrobe — affects the gear catalog.
  - **Art is layered transparent images (PNG, served as WebP at 512 × 768), made in ChatGPT.** Earlier SVG plan dropped: chatbot-written SVG looked too simple.
  - **Image rules:** every image 1024 × 1536, transparent, one part per image, drawn in place on the full canvas; a **master body image** sets pose and position for everything; fixed front-facing pose; same style and lighting throughout.
  - **Three bodies (decided Dec 27), labeled neutrally in the app as "Body 1, 2, 3":** body A (the original), body B (a boy's build), body C (gender-neutral, a little heavier/softer). **Every face, hairstyle, and outfit is available on every body**; nothing is "boys'" or "girls'." **All three share the exact same head, ears, neck, feet, and hand positions** (pixel for pixel), so every face, brow, iris, hairstyle, hat, and shoe works on every body with no redrawing. Body C's first draft was too wide in the hips; the revised version passes Lesley's test (it can look like a traditional girl or boy with clothes).
  - **Skin tones (round 6, Dec 27): 12 hand-drawn human tones on all three bodies,** covering undertones as well as lightness (the first six were all warm/peachy): fair rosy, light, light golden, light olive, light medium, medium, medium olive, tan, golden brown, brown, deep, deep espresso. Shown as swatches, never labeled by ethnicity. Fair rosy came out quite pink — Lesley to check; it can be fine-tuned by color mapping.
  - **Fantasy skin (round 6):** one **gray body per body shape** (`body-fantasy`, `body-b-fantasy`, `body-c-fantasy`) plus a **skin mask** for each (`…-fantasy-mask`, marking only the skin), so the app colors the skin any color while the base tank/shorts stay gray. Kid-friendly: color only, no wounds or scary details.
  - **Future skin tones by color mapping (decided Dec 27):** Claude tested mapping the gray fantasy body (with its mask) to shadow/midtone/highlight colors taken from hand-drawn tones — the results were nearly identical to the drawings. So: **keep the 12 hand-drawn tones; any new tones come from color mapping** (no new ChatGPT drawings), and Claude can fine-tune a tone directly. The same method could support a free skin slider later.
  - **Clothing versions per body (decided Dec 27):** **body A never loses its shape to fit the others.** A body gets its own version (`-b` / `-c` suffix, with matching `-details`/`-accent`, e.g. `bottoms-cargo-b-details`) only where the original doesn't fit it. **Fitted items** get B and C versions; **roomier items are decided item by item.** In the app, a body uses its own version if one exists, otherwise the shared one; **one shop item, and color choices carry over when switching bodies.** "Fits" = no skin or gray base tank/shorts showing past the garment's edges. Claude tests every item on every body when a new body or item arrives (base tank/shorts colored red in the test, so any red showing is a miss).
  - **Current per-body status:** shared by all three bodies — hoodie (redrawn slightly roomier as one shared version), pleated skirt, all jackets, the Lucky L fleece sweatshirt, all shoes (incl. slippers), all hats. Three versions — **wide-leg jeans and fleece joggers (changed Dec 29:** the shared pairs were too loose in the waist on bodies A and B under a fitted top, which the hoodie had hidden; Claude took the waist in to match the cargo pants, no new art; body A uses the plain file name**)**, cargo pants and denim shorts (Lesley's call), tee, ruffle blouse, striped long-sleeve, sundress, leggings. All tested Dec 27: every version covers its body completely.
  - **Lettering on clothes (Dec 27):** text goes on its own gray `-accent` image so the kid picks the lettering color separately from the garment (app label: "Lettering color"). First example: **"Lucky L"** across the fleece sweatshirt in a puffy, embroidered-look script (spelling checked). Trend note (Lesley): influencer names or world cities on tops. If a lettered top ever needs a body version, its text image is redrawn to match.
  - **Face split:** the **nose is drawn into each body** (shaded per skin tone); **eyebrows are their own gray image** tinted to the hair color; **irises are their own gray image per face** (`face-N-iris`) so eye color is a choice; the face image holds eye whites, pupils, highlights, lashes, and mouth, so it works on every skin tone. Makeup will be its own layers (see Free vs. bought).
  - **Recoloring:** hair, brows, irises, and fantasy skin are drawn in neutral gray and tinted by the app. **Human skin** = hand-drawn body image per tone (see above). **Clothing is recolorable too (tested Dec 27, shading survives):** each item is one of — **recolorable** (all gray), **recolorable with fixed details** (gray + a full-color `-details` image for drawstrings, soles, zippers, sherpa cuffs), **two color zones** (extra gray `-accent` image, also used for lettering), or **fixed color** (denim, patterns, prints). Pure black reads as charcoal and neons come out a little muted. One recolorable item feels like many, which multiplies the wardrobe. The sample's clothing palette has 12 colors, including a light sand tan and a darker cognac tan (Lesley asked for tans, Dec 27).
  - **Layers (bottom to top):** hair-back → body (with a plain neutral tank and shorts, so the avatar is never undressed) → bottoms → shoes → top (or **dress**, a slot that hides top and bottoms) → **jacket** (worn open over the top or dress) → face → (makeup, later) → iris → brows → hair-front → hair-crown (hidden when a hat is on) **or hair-hat** (when a hat is on, for styles that have one) → hat. Held items and pets come later. (Long hair falls over tops, so it can cover the ends of lettering — expected.)
  - **Hair rules (round 5, Dec 27):** hair **sits on the scalp** down to a natural hairline all around (no gap); **natural shapes** that fall with gravity (no stiff wings, flat helmet tops, or triangles); **fades and shaved sides use transparency**, not lighter gray, so the real skin tone shows through; **every style longer than the ears has a `hair-back-…` image that fills behind the neck**, between the neck and the side hair (Lesley spotted the gap; it was why the curls looked off). Claude checks hair on a bright solid background.
  - **Hair under hats:** a style's crown hides under any hat. A style whose key feature would vanish (e.g., the ponytail) gets an optional **`hair-hat-{style}`** image, shown only when a hat is on, in place of the crown. One image works with every hat. Likely needed for buns, puffs, and Bantu knots in the hair review.
  - **Accessories (round 7, planned Dec 27; Lesley's daughter has seen the sample and likes it):** slots for **earrings, necklace, bracelet, glasses, and one held item**. All sit only on areas the three bodies share (ears, face, neck, wrists, hands), so **no per-body versions**. Necklaces stay short (collarbone up); jewelry metal is gray so the app tints it gold/silver/rose gold. Bracelets go on the avatar's right wrist.
    - **Held items (decided Dec 27):** **one held item at a time, always in the avatar's left hand** (a second hand later if wanted). The item is drawn on top, then **the app redraws the hand over it**, cut from whichever body/skin image is showing (one hand-shaped cutout works for every body, skin tone, and fantasy skin, since the hand positions are shared). ChatGPT draws only the item, placed so the gripped part sits under the fingers (hand at about x 670–730, y 780–905). Claude tests this on the first images.
    - **Holding poses (tested Dec 27):** Lesley also had ChatGPT make **two holding poses**, **two-hand** (basketball) and **palm-up** (squishy). Each pose = a body erase mask + posed arms (medium skin) + the item + a grip layer on top. **Passed on body A with the short-sleeve tee.** Claude **recolors the medium arms to any skin tone, including fantasy, by color mapping**, so arms are drawn in medium only. Bodies B/C need their own erase + arms per pose (body A's left slivers and looked too thin); hands and items stay in the same place so items and grips are shared.
    - **Long sleeves (plan, Dec 27):** Lesley wants long sleeves to work in poses. Plan: a few **shared posed sleeve styles in gray**, tinted to the top's color (fitted, relaxed with ribbed cuff, puffy, denim), plus a **sleeve-erase mask** per pose that removes the top's hanging sleeves. Each top/jacket names its sleeve style; patterned sleeves (striped) get their own version or fall back to the hanging hold. Roughly 4 styles × 2 poses × 3 bodies, drawn once. **Testing first** with the relaxed style on body A (hoodie, fleece). Prompt: `docs/prompts/avatar-assets-round-7b-poses.md` (also has the B/C arms).
    - **Round 7b results (Dec 27):** B/C arms pass in both poses, on light and deep tones (items and the body A grip are shared by all bodies). The shared relaxed sleeve **passes**: hoodie looks right; the cardigan (tested too) looks right; the fleece works but its smooth sleeve is noticeably less fuzzy than the sweatshirt. The striped top can't use a plain sleeve (as expected). **Fuzzy sleeve style added (Dec 27):** `[pose]-sleeve-fleece` (body A) matches the fleece texture and passes in both poses and on light/deep tones; it becomes the shared "fuzzy" style for fleece/sherpa/teddy pieces. Its plain sleeve end matches the sweatshirt (the fleece set has no ribbed cuffs, dropped in the first build). **Striped top (Dec 27):** its own posed sleeves (`[pose]-sleeve-striped`, fixed navy/cream) plus its own sleeve-erase masks (`[pose]-sleeve-striped-erase`, used instead of the shared one); passes in both poses on light and deep tones, stripes follow the bent arm. Rule going forward: patterned sleeves get their own posed sleeves (or fall back to the hanging hold), item by item.
    - **Sleeve status (Dec 27):** body A done for relaxed (hoodie, cardigan), fuzzy (fleece), and striped. Still needed: all of these for bodies B and C (the striped top already has B/C garment versions), plus puffy (puffer) and denim (denim jacket). The **ruffle blouse is short-sleeved**, so it needs no posed sleeve, and no fitted style is needed for now. Tested: the relaxed sleeve looks flat on the puffer and can't match the fixed-color denim, so each jacket gets its own posed sleeves and erase masks. Prompt: `docs/prompts/avatar-assets-round-7c-sleeves.md` (B/C sleeve sets, plus a body A puffer/denim test).
    - **Round 7c results (Dec 27): all pass.** B/C relaxed, fleece, and striped sleeves in both poses (tested on six skin tones); body A puffer (quilting compresses at the elbow, tints correctly) and denim (fixed color, buttoned cuffs) in both poses, worn open over the tee with the tee untouched. Small cleanup for Claude at build time: on the B/C striped top in palm-up, a few leftover pixels of the old sleeve show near the hem (erase mask a few pixels short). Still needed for full coverage: puffer and denim posed sleeves + erase masks for bodies B and C (prompt: `docs/prompts/avatar-assets-round-7d-jackets-bc.md`, 16 images). **Round 7d passed (Dec 27):** puffer and denim on bodies B/C in both poses, light-medium and deep espresso skin. **Pose coverage is complete:** every current top and jacket works in both holding poses on all three bodies and every skin tone. Build notes: arms and sleeves go **under** hair-front (otherwise the arm's flat top edge cuts across long hair); held item and grip go above hair; skin mapping must use each body's own skin mask.
    - **Round 7 accessories results (Dec 27):** all 15 images arrived and were tested on all three bodies and several skin tones. **Earrings, necklaces, bracelets, and glasses pass** on every body with no versions (metal tints gold/silver; sunglasses lenses show the eyes faintly). **Hanging hold (hand redraw) works for the mini bag** — it reads as carried. **It does not work for balls and the squishy**: a relaxed hand beside a ball looks like the ball is floating. So: **bags use the hanging hold; balls go in the two-hand pose; squishies and small items go in palm-up.** Claude moved the soccer ball and volleyball into the two-hand position (same size circle as the basketball) and the existing grip fits them — **any round ball can reuse the two-hand pose with no new drawing.**
    - **Added to the sample (Dec 29):** all 15 accessories, both holding poses, and posed sleeves are in the claude.ai avatar sample. The pose is picked by the held item; arms match all 12 skin tones and the fantasy colors. All accessories are free to try there (no prices shown yet). Build findings:
      - **Striped top, bodies B/C:** the leftover pixels were mostly a stray 2 px line under the hem in the shirt art itself (visible in every pose), not just a short mask. Both shirts and their masks are fixed.
      - **Relaxed sleeve is no longer one shared image:** it was visibly darker than the cardigan, so the hoodie and cardigan each get a brightness-matched copy (`[pose]-sleeve-hoodie`, `[pose]-sleeve-cardigan`). Do the same for any new relaxed-sleeve garment.
      - **Erase masks widened slightly** (a faint outline of the old arms showed on body A), and posed arms/sleeves now overlap and fade in at the elbow to hide the join.
      - **Long-sleeved top under a jacket:** both lose their hanging sleeves; only the jacket's posed sleeve is drawn.
      - **Bracelets** hide only in the two-hand pose. In palm-up the right arm still hangs, so the bracelet stays on.
      - **Posed arms are pre-colored** per skin tone (one image sheet per pose) instead of recolored in the browser.
      - Corrected full-size art: "First_Mate_Avatar_Round7_Fixes.zip"; copy over the avatar kit before saving art to the repo.
    - **Held for later:** crossbody/shoulder bags (straps cross body-specific areas → 3 versions each) and hair accessories (depend on each hairstyle → hair review).
    - **Prices** follow the tiers (studs and squishies Basic; most jewelry and balls Standard; statement bags Statement).
    - **Layers:** earrings above the face, under hair-front; necklace over the top, under the jacket; glasses above the brows, under hair-front; bracelet over sleeves; held item → hand redraw near the top. Exact order is confirmed when the art is tested.
    - Prompt: `docs/prompts/avatar-assets-round-7-accessories.md` (15 items: 3 earrings, 3 necklaces, 2 bracelets, 2 glasses, mini bag, squishy, 3 balls).
  - **Rules for every hat and shoe:** drawn as worn, with the inside never visible; hats sit snugly on the head and cover the crown area; shoes are centered on the master's feet, toes straight or very slightly out, ankle filling the opening. Small alignment fixes (a few pixels) can be done on Claude's side instead of another ChatGPT round.
  - Content: modest and age-appropriate, light makeup only, original designs (nothing resembling Roblox/DTI or other brands), no weapons, no captain's hat.
  - **Copyright note:** purely AI-generated images can't be copyrighted in the US; hand cleanup/editing adds human authorship. Matters when the app is sold.
  - **Fallbacks if ChatGPT consistency becomes a fight:** a licensed character-creator kit (check commercial app license) or an illustrator.
  - **Progress (Dec 27):** rounds 1–6 done; Lesley reviewed all bodies, hairstyles, and clothes with no further changes. Current set: 3 bodies × 12 skin tones plus fantasy skin; 3 faces with eye color; 12 hairstyles (bun, long straight, box braids, natural curls, high ponytail with under-hat version, wavy bob, short crop, swoop, long wavy, mohawk, fade); tops (hoodie, tee, striped long-sleeve, ruffle blouse, Lucky L fleece); jackets (denim, cropped puffer, cardigan); bottoms (wide-leg jeans, pleated skirt, leggings, cargo pants, denim shorts, fleece joggers); sundress; shoes (chunky sneakers, boots, slip-ons, slippers); hats (beanie, baseball cap, bucket hat). 126 approved full-size images (incl. masks), bundled by Claude as "First_Mate_Avatar_Approved.zip" (latest versions only). All shown in the claude.ai artifact "First Mate avatar sample." Prompts: `docs/prompts/avatar-assets.md`, `-round-2.md`, `-round-3.md`, `-body-b.md`, `-body-c.md`, `-step-2.md`, `-round-4.md`, `-round-5-hair.md`, `-round-6-skin.md`.
- **Availability (decided Dec 27):** **nothing is marked draft.** All avatar options go on the test site for family testing and friends' feedback. **Before anyone else actually uses the app** (even free, e.g., Lesley's sister), we decide which options move to draft/on hold.
- **Hair is its own big discussion — full hair review later (Lesley, Dec 27).** Each pass adds one or two hairstyles along with more outfits until then.
  - Free hairstyles must cover hair textures and cultural styles (see the free-set rule above).
  - Box braids looked good from the start; the natural curls were reshaped in round 5 (rounded, neat, back fill). Lesley still wants feedback on cultural sensitivity from people who wear these styles, and to compare with other apps.
  - **Research notes for the review (Dec 27):** Dress to Impress has ~137 hairstyles, mostly free, with filter tabs (Feminine, Masculine, Bangs, Curly, Straight, Wavy, Updo, Locs, Braids, Afro) and several afro styles (puff bun, double puff, vintage). Memoji added curly styles, tight curls, box braids, boxer braids, and a bonnet. Bitmoji added braids, twists, and locs (hair was its most-requested change). The Sims 4 added Bantu knots and two-strand twists with Black creators and hired a celebrity stylist as consultant; it had to fix afros whose texture looked flat. Common criticisms: only afros and loose curls (missing locs, cornrows, twists, coils, knotless braids, Bantu knots), flat or cartoonish texture, the "comical giant afro." Dove's free "Code My Crown" guide: let people lead in representing their own hair.
  - **Starter checklist to compare against:** long straight, shoulder-length wavy, bun, ponytail; defined looser curls, rounded afro (tight coils, neat outline), one puff, two puffs; box braids, cornrows, two-strand twists, locs, Bantu knots; head coverings (hijab, headwrap, bonnet — hijab replaces hair, so decide whether coverings count as a hairstyle or a hat; either way free). Puffs and Bantu knots are mostly crown, so they'll need under-hat versions. Name styles by what they are; every style available to every kid. The review also decides which styles join the free set.
- **Open (next up):**
  - **Launch with the current collection, then keep adding (Lesley, Dec 29):** the collection is never closed. First get the avatar onto the test site and set up her daughter's chores; then add more items and colors. Bosun, Navigator, and Quartermaster have no pieces of their own yet, so the ladder says "New pieces to come." Bosun is at 21 days, so aim to have its first pieces ready by about three weeks after her daughter starts. Adding an item later should need only new images and one catalog entry, not code changes.
  - The long straight hair's faint line across the crown waits for the hair review.
  - **Pricing and item values are decided (Dec 27 and 29).** Rank gets assigned to new Special items as they're made.
  - Round 7 accessories, holding poses, and posed sleeves: **all done, passed (Dec 27), and added to the claude.ai avatar sample (Dec 29).** Next: Lesley and her daughter try them. Then shift focus back to the core app (Phase 4 testing, Phase 4.5).
  - More rounds: outfits (incl. lettered tops — influencer names / cities), one or two hairstyles per pass, first makeup layers.
  - Then: full asset list (marking each item's color type, price tier or free, and which bodies need versions), full hair review.
  - Gear design: fashion-forward catalog; whether some colors are unlocks; rank names and spacing.

## v1 scope
**In:** household with multiple parents + time zone; kid profiles with link + PIN; chores (daily with day picker, one-off with due date, slots with optional available-from and soft due-by times, points or money); completion/approval flow with per-chore auto-approve; late flag; required chores with lock/unlock and forfeit; overdue behavior; back-fill; parent override; buckets; Spending; one goal per kid; rewards (parent-defined, kid requests, parent approves); challenges (one-time, daily, or weekly windows); in-app approval list; one theme; plan field.

**Later:** multiple goals, extra themes, age-based layouts, kid auto-split, fuller rewards store, shared chores, "today only" schedule changes, special-use-case settings, push notifications (with phone app), longer history, billing, gamification (incl. purchasable games).

## Open / next up
- **Name:** First Mate (chosen Nov 24); subtitle and availability checks pending.
- **Phases 1–3:** built, merged, and deployed to the test site (Phase 3 merged Nov 23).
- **Phase 4:** built, merged (PR #4, Nov 24), and deployed to the test site with migrations 007 and 008 run (confirmed Dec 21). Next: test with the family.
- **Build order (decided Dec 29): custom units (Phase 4.5) first, then the avatar and shop.** Custom units turned out to be built already (see next item), so **the avatar is the next build, ahead of Phase 5 (Polish).** Split in two: **part 1** = game points, avatar builder, shop (one piece at a time), first-week unlocks, ranks, parent switch and refunds; **part 2** = saved fits, "Buy this fit," earn plan. Part 1 prompt: `docs/prompts/phase-6-avatar.md` (written Dec 29).
- **Lesley's daughter will be the first real user, once the avatar is on the site** (Dec 29). Her earlier chores were lost in a past update; that problem is fixed. Phase 4 and custom units get their family tryout then too.
- **Custom units (Phase 4.5):** built and merged Dec 21 (PR #5; confirmed in the repo Dec 29). Don't run the prompt again. Units shows in Settings on the test site (Lesley, Dec 29). Next: test with the family. Don't reset the site.
- **Claude Code projects (Dec 27):** considering moving this project to the new Claude Code projects (threads, repo built in). Suggested timing: before running Phase 4.5. Not decided.
- **Gamification:** avatar art rounds 1–6 done; pricing basics decided (fixed price list, tiers, per-chore game points defaulting to chore points, fixed free set incl. starter outfit, makeup as earned layers, buying with no parent approval, parent on/off switches, fantasy skin at rank 2 + 120 points, six-rank ladder with visible locked pieces). Pricing conversation complete. Lesley's daughter has seen the sample and likes it. Round 7 accessories, poses, and posed sleeves are in the sample (Dec 29). Next: family tries them; later, more art rounds, full asset list, full hair review (see 15).
- **Repo housekeeping:** add the avatar prompts (`docs/prompts/avatar-assets*.md`), save the approved art files in the repo (with the Dec 29 round 7 fixes copied over them), and sync `docs/decisions.md` with this log.
- **Extras planning (started Nov 25):** gamification first — see 15 for what's next. Then the other extras groups (13), then free vs. paid.
