# Admin dashboard, transactions and reporting: design (v3.8)

**Status:** Phases 1 and 2 are built (on `dev` / test.hasq.org). Phases 3 and 4 are proposals awaiting decisions.
**Reference:** the BTS admin dashboard (`bts/dev/views/admin/dashboard`). It supplies the layout, type scale, components and spacing. The temple's gold stays as the accent colour.

---

## 1. What the system is actually used for

Usage on prod, read 2 Dec 2026:

| Module | Records | Notes |
|---|---|---|
| Guest/event donations | 586 (all with ledger rows) | Effectively the whole business. Of these, 283 were entered in the portal, 133 at the POS, 113 on the public site, and 57 have no channel recorded. |
| Card terminal attempts | 196 (183 CBA SCI, 13 Linkly) | — |
| Ticket orders | 6 | — |
| Events | 2 | Kumbabishekam and Vinayagar Chathurthi. |
| Kiosk devices | 1 | — |
| Cash settlements | 1 | — |
| Devotee (login) donations | 0 | — |
| Priests | 0 | — |
| Pooja bookings | 0 | — |
| Attendance | 0 | — |
| Salaries | 0 | — |
| Leave requests | 0 | — |
| Inventory | — | The table does not exist. |

**What this means for the design.** The old dashboard spent every one of its 9 cards on modules with no data: devotees, today's poojas, and five priest-status counts (online, busy, offline, on leave, total). It showed donations only as one rounded "AUD 1.2L" figure with no period, comparison or link.

The people opening the dashboard need four answers:

1. How much came in, and is it up or down?
2. What is still owed?
3. What needs me today?
4. How do I get to the POS or console for the live event?

## 2. Design principles

1. **One source of truth for money.**
   - `App\Services\TransactionReport` is the only place revenue is calculated. The Dashboard, the Transactions page, the Period Report and the Excel/PDF exports all call it, so two screens can never disagree.
   - "Received" and "Still owed" follow `DonationTotals` (from v3.7.0).
2. **Show only what has data or needs action.**
   - The Needs-attention list shows only items with a count above zero.
   - Empty modules are left out of the overview. They stay one click away in the sidebar.
3. **Every number is a link.**
   - Each KPI, bar, legend entry and attention row opens the Transactions page with the matching filter already applied: the same period, source, channel, method or status.
   - Each period row in a report opens the ledger for exactly that period.
4. **Periods are named, not typed.**
   - Presets are calculated on the server: Today, Yesterday, This/Last week (Monday start), This/Last month, Last 30 days, This/Last financial year (1 July).
   - So a bookmarked "This month" link always means the current month.
   - The old browser-side quick-range picker shifted every range by a day before 10 am Brisbane time (it converted dates to UTC), and its weeks started on Sunday.
5. **The same look everywhere.**
   - Font: Plus Jakarta Sans, self-hosted.
   - Spacing: 14–16 px grid gaps, 14 px card radius, soft one-pixel borders.
   - Colour: tone chips for icons, and badges for status.

## 3. Information architecture

The sidebar is the only menu. A page is never repeated in the top bar; the tabs on a page
are views of that one page. Every page that shows money for a period has the same period
picker in the top bar (presets, All time where it makes sense, or custom dates).

```
Dashboard
Operations       Pooja bookings · Events · Inventory
Transactions     Overview · Donations · Tickets
Reports          (one page)
Organisation     Temple members · Committee · Sub-committees · Trustees
People           Devotees · Priests · Staff · Accountants · Leaves · Salaries
Communication    Support chats · Previous chats · Email groups
Settings         System settings · Payment methods · Card terminals · Printers · Registers ·
                 Kiosks · Portals · Users · Roles · QR links · Audit log
```

```
Transactions › Overview (/admin/transactions)          period in the top bar · Export ▾
├─ Insights   KPIs (Received Δ, Payments, Still owed, Card approvals → terminal log)
│             Money received (stacked by method) │ By type (events / general / tickets)
│             How people paid │ Channels │ Top sources │ Insights
│             Daily / Weekly / Monthly breakdown table (click a row → its transactions)
└─ All transactions   Type · Method · Status · Channel (apply on change) · search · 1,000 newest

Transactions › Tickets (/admin/transactions/tickets)   same page, ticket orders only
├─ Insights   Received · Orders paid · Pending orders · Tickets sold │ Best sellers │ Order status
└─ All orders · "Ticket POS" button · link to the ticket catalogue

Transactions › Donations (/admin/manage-donations)     Export · Record donation ▾
├─ All donations · Event donations (summary + per-event option columns) · General donations · e-Hundi
└─ Filters on the list apply instantly: Donor · Event · Status · Method · From / To

Reports (/admin/reports)                                period in the top bar
├─ Transactions   Type (everything / all donations / events / general / tickets / one event)
│                 × Daily / Weekly / Monthly, Excel and PDF — the same figures as Overview
└─ Events · Pooja bookings · Inventory · Staff & payroll — each tab only when its module has data

Settings › Card terminals › Terminal log (/admin/card-terminals/log)
└─ Every Linkly / CBA attempt: approval rate, declined, cancelled; Provider · Where · Operator
```

## 3a. Organisation modules

**Committee (yearly).** One roster per term (e.g. 2026–27): position, photo, contact, about,
joined / left. A new term starts empty (after the election) or carries forward another term.
Only the **current** term signs in: each member with an email gets the Committee role, plus
their position's role (Treasurer → Accountant). Making a new term current takes back exactly
what the old roster granted (never a role the person already had, never the account itself).
Past terms stay as the record of who served. Positions carry an optional role email
(president@…) that passes to the next holder.

**Temple members.** The register (member number, household, type, status) and yearly
subscriptions. The membership year starts 1 July. "Raise subscriptions" creates the year's
Unpaid rows at each type's fee (life members excepted); payments make them Part paid / Paid,
or a fee can be waived. Members do not sign in; a member can be linked to a devotee account.

**Sub-committees.** A lead and members picked from the committee, temple members or
devotees (or anyone by name and email), and a task board (To do · In progress · Done) with
owner, due date and priority. Each sub-committee gets its own email group.

**Email groups.** Built-in: Committee (current term), Temple members (opted in), All devotees,
one per sub-committee — always up to date. Custom groups hold their own list. A group with a
Google Workspace address is emailed once at that address; otherwise each person gets a
separate copy, so no one sees anyone else's address. In Testing Mode with emails off,
messages are saved but held.

Sample data for the test site: `php artisan db:seed --class=OrganisationSampleSeeder --force`
(refuses to run in production; every address is @example.com).

## 4. Needs-attention rules

| Item | Rule | Opens |
|---|---|---|
| Bank transfers to confirm | Pending + Bank / Bank Transfer | Ledger, status Pending, method Bank Transfer |
| Other pending payments | Pending, any other method | Ledger, status Pending |
| Pledges unpaid after 30 days | Pledge or Partially Paid with a donation date older than 30 days | Ledger, status "Still owed" |
| Card declines this period | Linkly status declined/failed, or SCI `result_financial_status` DECLINED | Card terminal log |
| Ticket orders awaiting payment | `ticket_orders` Pending | Ticket orders |
| Support chats waiting | Active session whose last message is from the devotee | Support Chats |

**Card approval rate** = approved ÷ (approved + declined). A cancel at the terminal is the customer or operator stopping, not the card being refused, so cancels are counted separately.

CBA SCI marks every completed attempt `FINALISED` and keeps the real outcome in `result_financial_status`. The terminal table now shows that outcome. Before this change, every SCI row showed as "FINALISED".

## 5. Duplication: removed vs still to decide

**Removed in this release:**
- **Priest and pooja cards on the dashboard.** These were five priest-status cards plus Devotees, Today's Poojas and Recent Devotees.
- **Four Quick Action buttons.** Manage Devotees and Manage Priest pointed at empty modules. The other two now sit in a 10-tile grid that each role sees filtered to what it is allowed to open.
- **The separate hub-link bar and quick-range dropdown on Transactions.** These were folded into the hero section and the period chips.
- **The "Dashboard" heading on every admin page.** The topbar now shows the real page title.

**Removed in v3.8 (second pass):**
- Section pages repeated as tabs under the top bar. The sidebar is now the only menu.
- The Transactions filter wall (Period chips + Type chips + 8 dropdowns + Apply). Insights has no filters; the list has four that apply on change.
- The Card terminals tab inside Transactions. Terminal attempts are not transactions; they moved to Settings › Card terminals › Terminal log.
- Reports › Revenue tab (Paid-only, ignored part payments, repeated Transactions). Replaced by the Transactions report.
- Empty Reports tabs. Each module's tab appears only when it holds data.
- The old flat Committee list and its Add page. Replaced by the yearly committee.

**Still to decide (these change things for other roles):**

| Item | Recommendation |
|---|---|
| People: Priests, Staff, Leaves, Salaries hold no data on prod | Switch the modules off in Settings, which hides them from the menu, until they are used. |
| Donations page vs event console: two places to record and edit event donations | Keep the console for live events; keep Donations as the place for general donations and corrections. |
| Accountant and Committee cannot open Transactions or Reports › Transactions | Give them read-only access through Roles & permissions. |

## 6. Phase 3: Xero connection (proposed, not built)

The code has no Xero integration today. The proposal keeps transaction management and accounting sync **separate**: the ERP stays the operational record, and Xero receives a **settled, summarised** feed. Individual donor rows are not sent.

```
Settings › Integrations › Xero
  Connect (OAuth 2.0, offline_access) → tenant picker → token store (encrypted)
  Mapping
    Payment method → Xero bank/clearing account
        (Cash → Cash on hand, EFT → Merchant clearing, Bank → Operating, Stripe → Stripe clearing)
    Source → Xero account code + tracking category
        (each event = a tracking option; General / Tickets = their own)
    GST: donations are GST-free; tickets as configured
  Sync policy
    What:  one Bank Transaction (RECEIVE) per day × method × source,
           built from the Period Report rows (same numbers as on screen)
    When:  nightly at 2 am, plus a "Sync now" button
    Cash:  only after a cash settlement is closed (CashSettlementService), so Xero matches the bank deposit
    Idempotency: xero_sync_batches (date, method, source, amount, xero_id, status)
           — a changed day is voided and re-posted, never duplicated
  Sync log (Transactions › Accounting tab)
    status per batch · retry · link to the Xero transaction · last error
```

**Why a summarised feed.**
- **Simpler reconciliation:** one Xero line per day, method and source matches how money actually lands in the bank.
- **Donor privacy:** donor personal data stays in the ERP.
- **Matching numbers:** the ERP reports and the Xero ledger reconcile line by line.

**What's needed from you to start:**
- Access to the Xero organisation.
- The account codes for each method and source.
- The cut-over date (sync history or start fresh).
- A decision on whether pledges should appear in Xero as invoices (accrual) or only when paid (cash basis).

## 7. Phase 4: reporting extras (proposed)

- **Scheduled email reports.** Weekly (Monday) and monthly (1st) Period Report PDF and Excel files sent to the treasurer. The data comes from the same `TransactionReport` calls.
- **Donor statements.** A year-to-date receipt per donor for tax time, built from the payment ledger.
- **Read-only Transactions for Accountant and Committee.** Replaces the Revenue tab described in §5.
- **Event targets.** An optional target per event, so "% of target" can sit beside "% of pledged collected" on the dashboard.

## 8. Technical notes

| Item | Detail |
|---|---|
| Services | `App\Services\TransactionReport` (filters, stats, charts, `periodBreakdown`, `terminalHealth`, presets) and `App\Services\AdminDashboard` |
| Controllers | `AdminDashboardController` replaces the route closure. `OrganisationReportController` now delegates to `TransactionReport`. |
| Styles | `public/css/admin-ui.css`. Pages opt in with `@push('admin-ui')`. |
| Font | `public/vendor/fonts/plus-jakarta-sans`, now the admin-wide body font. |
| Tests | `tests/Feature/AdminDashboardAndPeriodReportTest.php`. It checks that report totals for each grain equal the KPIs, that source groups split correctly, the preset dates, dashboard vs Transactions totals, tab rendering and SCI outcome handling. |
| Period buckets | A row falls in the period of its donation or order date. This matches every other filter and total. A pledge paid later is therefore counted in the period it was pledged, not the period it was paid. |
