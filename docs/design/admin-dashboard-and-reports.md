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

```
Dashboard (/admin/dashboard)
├─ Hero: greeting · period picker (presets + custom dates) · "updated" time
├─ Live strip: shown only when an event is Ongoing or has donations today
├─ KPIs: Received (Δ vs previous period) · Still owed · Donors (Δ) · Card approval rate
├─ Money received (stacked by method) │ Needs attention (actionable list)
├─ Where it came from │ How people paid │ Channels │ Insights
├─ Upcoming & live events (Console / POS buttons) │ Quick actions
└─ Latest transactions │ Recent activity (audit log)

Transactions & reports (/admin/transactions)
├─ Filters: Period chips · Type chips · Source / Channel / Method / Status / Operator / Card provider / dates
├─ KPIs: Received · Payments · Still owed · Cancelled
└─ Tabs (all on one page; ?tab= picks the one that opens first)
   ├─ Overview: insights + 4 charts
   ├─ Period report: Daily / Weekly / Monthly × payment method, totals row, Excel export
   ├─ Ledger: every donation and ticket order
   └─ Card terminals: Linkly + CBA SCI attempts (terminal health, never added to revenue)
```

**Type shortcuts.** Each one is a preset combination of the Source and Channel filters:

| Shortcut | Filter applied |
|---|---|
| Everything | No filter |
| Event donations | `event_id=events` |
| General donations | `event_id=general` |
| Tickets | `event_id=tickets` |
| POS counter | `channel=pos` |
| Kiosk | `channel=kiosk` |
| Online (public) | `channel=public` |
| Portal entry | `channel=portal` |

Combined with a period and a grain, any of these gives a weekly, monthly or custom report for that type, and the report exports to Excel.

## 4. Needs-attention rules

| Item | Rule | Opens |
|---|---|---|
| Bank transfers to confirm | Pending + Bank / Bank Transfer | Ledger, status Pending, method Bank Transfer |
| Other pending payments | Pending, any other method | Ledger, status Pending |
| Pledges unpaid after 30 days | Pledge or Partially Paid with a donation date older than 30 days | Ledger, status "Still owed" |
| Card declines this period | Linkly status declined/failed, or SCI `result_financial_status` DECLINED | Card terminals tab |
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

**Recommended next. These need your decision because they change navigation for other roles:**

| Duplicate | Recommendation |
|---|---|
| Sidebar "Ticket Sales" is the Transactions page filtered to tickets | Remove the link. The Type → Tickets chip covers it. |
| System Reports → Revenue tab repeats the Transactions charts | Point Accountant and Committee to a read-only Transactions page, then remove the tab. Today, only Admin can open Transactions. |
| System Reports tabs (Attendance, Payroll, Wallet, Pooja completion, Inventory) all empty | Hide each tab until its module has data, or switch the modules off in Settings. |
| Sidebar People: Priests / Trustees / Staff / Accountants / Committee / Leaves | Merge into one "People" page with role tabs. Hide sections that are empty. |
| Donations page vs event console vs Transactions ledger: three lists of the same donations | Keep the console for actions (approve, record payment). Make Transactions the read-only list. Retire "Manage Donations" once the console covers General donations. |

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
