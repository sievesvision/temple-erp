# Finance module — proposal (for approval before building)

Status: **proposal**, 3 Dec 2026. Nothing in phases 2–5 is built yet. The financial-year
selector (§4) is already on test.

The Finance section is a read-and-report layer over the records the system already keeps.
It changes no POS, kiosk, donation, event or ticket workflow, and it never stores a total of
its own: every figure is a sum over the existing rows, through the one shared calculator
(`App\Services\TransactionReport` + `DonationTotals`).

---

## 1. What exists today (phase 1 assessment)

| Spec item | What the system has | Gap |
|---|---|---|
| Donations | `donations` (devotees), `donations_without_logins` (guests), `ehundis`. Pledges and part-payments through `donation_payments`. Event options through `event_donation_options` + `donation_selections`. | e-Hundi isn't counted in TransactionReport yet. |
| Events & festivals | `event_id` on both donation tables. Per-event console with cash counts. | Ticket orders have no event link, so ticket sales can't be put against an event. |
| Religious services | Tickets with a **category** (Archana, Pooja …) sold at the ticket POS (`ticket_orders` / `ticket_order_items`). `pooja_bookings` + `booking_payments`. | Pooja bookings aren't in TransactionReport. They're also empty on prod. |
| Temple shop | Not in this system. `inventories` holds stock only; nothing is sold through it. | Hide it. |
| Canteen | A **separate** SievesPOS app (its own database). | Hide it in this phase. It could be imported later (decision 3). |
| Other collections | Ticket categories that aren't religious services. | Needs a category map (§5). |
| Funds / purposes | The event donation options act as purposes. General donations have a free-text purpose. | No fund list. I propose none for now and use event + option. |
| Refunds | EFT refunds run on the terminal (`linkly_transactions` / `sci_transactions`, refund type) and cancel the donation. | Refund amounts aren't summed anywhere. They can be derived from the terminal ledger. |
| Fees | Not stored (Stripe/Linkly fees aren't recorded). | Show the fee figures only once they're stored. |
| Reconciliation | Cash counts and banking per event and for tickets (`cash_settlements`, `cash_bankings`). Card-terminal ledger with the settlement backfill. | No bank-statement feed, so EFTPOS settlement totals can't be compared with the bank. |
| Expenses | Only salary payouts. | No income-less-expenses figure; the spec allows leaving it out. |
| Permissions | Role × module permissions (`RolePermission`). Accountant role. Committee position roles. | Add finance modules (§7). |
| Xero | Nothing. | All of §8. |

## 2. Navigation

The sidebar's **Transactions** group becomes **Finance**. It keeps the rule already in
place: the sidebar is the only menu, and tabs on a page are views of that page.

```
Finance
├─ Overview          tabs: Insights · All transactions      (today's Transactions › Overview)
├─ Donations         tabs: All · Event · General · e-Hundi    (unchanged, already FY-scoped)
├─ Tickets & services  tabs: Insights · All orders            (today's Tickets, + religious services)
├─ Reports           tabs: Consolidated · Donations · Events · Religious services · Other
├─ Reconciliation    tabs: Cash · Card terminals · Unmatched
└─ Xero              connection · mappings · sync preview · history   (Admin / Treasurer only)
```

- **"All transactions"** stays a tab on Overview, as you asked earlier, not a second menu item.
- **Temple shop and Canteen** reports appear only when a source for them exists. Each report tab hides when its category has no records, as the Reports tabs already do.
- **Refunds & Adjustments** is a filter on All transactions (Status = Refunded) and a column in the reports, not a page of its own: refunds are processed on the terminal, not in Finance.
- **Card terminal log** moves from Settings to Reconciliation › Card terminals.
- **Operational reports** (Pooja, Inventory, Staff) leave Finance; see decision 1.

## 3. Page layout (every Finance page)

1. Top bar: page title · **financial year selector** · Export.
2. View tabs.
3. KPI row (one line on desktop; each card drills into All transactions).
4. Charts: trend and breakdowns, kept short so the table is in view.
5. Breakdown table (exact figures, right-aligned, 2 dp).
6. All transactions: Month · Dates · Category · Point · Method and a search box up front. The
   rest goes under **More filters** (Status, Event, Purpose, Operator, Terminal, Amount, Xero
   status). Active filters show as removable chips with **Clear all**.

This is the layout Transactions › Overview already uses. Finance pages reuse it as is.

## 4. Period: financial year first (built)

- **Top bar:** `FY 2026–27 (current)`, `FY 2025–26`, … back to the year of the first record, plus `All years`. The current year runs to today; past years run to 30 June. The dates show beside the selector.
- **Where it's live:** Transactions Overview, Tickets, Donations (the list and export) and Reports.
- **Narrower dates are list filters:** Month and Dates sit on All transactions and Donations. They stay inside the selected year, and picking one clears the other.
- **Comparison:** "Received" compares with the same dates last year.
- **Older links still work:** `?period=this_month` and similar open the right year with those dates on the list.
- **Group by:** Daily / Weekly / Monthly today (Monthly is the default for a year). Quarterly (FY quarters Q1 = Jul–Sep) and Financial year (for All years) come in phase 2.
- **Dashboard:** keeps its short presets (Today, This week, This month), because it's the day-to-day view. See decision 5.

The spec's popover of 18 presets is deliberately not used. You asked for the year to be the one
top-level choice, and the month and dates on the list cover the rest without a second picker.

## 5. Reporting rule: each transaction counted once

Every row gets **one primary category** (mutually exclusive). Everything else is a dimension
used to filter or group, never to add up again.

| Primary category | Rows |
|---|---|
| Donations | `donations`, `donations_without_logins`, `ehundis` (with or without an event) |
| Religious services | Ticket order lines whose ticket category is mapped to *service*, plus `pooja_bookings` |
| Ticket sales | Other ticket order lines |
| Other collections | Anything with no mapping (shown as **Uncategorised** so it can be fixed) |

Dimensions: **channel** (counter / kiosk / online / POS, already stored as `source_channel`),
**payment method**, **event**, **purpose** (event option, or the general purpose text),
**operator**, and **terminal**.

So a renovation donation taken at the kiosk during an event is one row: category Donations,
channel Kiosk, event = that festival, purpose = Renovation. The **Events report** is a view
across categories filtered by event; it's never added to the consolidated total.

Consolidated table (columns as the spec asks):
`Category · Transactions · Cash · EFTPOS · Online · Bank transfer · Gross · Refunds · Net`.
Gross = received (DonationTotals rules), Refunds = approved terminal refunds against those
rows, Net = Gross − Refunds. Each row expands into its transactions.

The ticket-category → primary-category map is a small setting (Settings › Payment methods
style), not hard-coded.

## 6. Components (Blade partials and services, not new frameworks)

| Spec name | Here |
|---|---|
| FinancialDateRangeFilter | `admin/partials/fy-picker` + `App\Services\FinancialYear` (**built**) |
| FinancialFilterToolbar | `.adm-toolbar` / `.adm-filter` + a new "More filters" dropdown with chips |
| FinancialSummaryCard / TrendChart | `.dash-kpi` + `AdminCharts.trend / donut / bars` (exist) |
| FinancialBreakdownTable | `TransactionReport::periodBreakdown` + `.dash-table` (exists; adds quarter and year) |
| TransactionHistoryTable | **Server-side paging** replaces the 1,000-row cap; filtered totals in the footer |
| TransactionDetailsDrawer | New offcanvas: the record, its payments, its terminal transaction, receipt link |
| FinancialReportLayout | One Blade layout for the report tabs |
| Xero* | New controller and views (§8) |

New service: `FinanceCategories` (primary category and dimensions per row) beside
`TransactionReport`, so the pages, exports and the Xero sync all share one mapping.

## 7. Permissions

These are additive `role_permissions` modules; nobody gets anything new until it's ticked in
Roles & permissions:

- `finance`: view reports and transactions, and export.
- `finance_donors`: see donor names and contact details. Without it, the lists show "Donor #123".
- `reconciliation`: view and record cash counts (today's event-console permission is kept).
- `xero`: connect and map (Admin), and approve a sync (Admin or the Treasurer's role).

Every export, mapping change and sync goes in the audit log.

## 8. Xero (phase 5)

Additive tables only:

- `xero_connections`: tenant id and name, encrypted tokens, the user who connected, and status.
- `xero_account_mappings`: category / method / clearing / fee / refund → account code + tax type, plus who approved it and when.
- `xero_sync_batches`: date range, kind, status, totals, and approver.
- `xero_sync_items`: `source_type + source_id` **unique**, the batch, the Xero object id, status and the error.

Flow:

1. **Connect:** OAuth 2.0 with PKCE. Tokens are stored encrypted.
2. **Map:** accounts and tax rates are fetched from Xero, never typed in. The Treasurer approves the mapping.
3. **Preview:** a day's summary lines (category × method), with missing mappings and errors shown before anything is sent.
4. **Approve and send.**
5. **Run:** a scheduled command (`schedule:run` is already on cron) does the sending, so a POS sale never waits on Xero.

Default record: **one daily summary per payment method into its clearing account** (a
Receive Money bank transaction or a manual journal; I'll pick after checking the current
Xero API docs and the Treasurer's preference). Donor details stay in this system.

Sync safety:

- Sent records are never overwritten; a later refund becomes its own correcting entry.
- Sending to Xero never marks anything as reconciled.

Needed from the temple before phase 5: a Xero subscription, a Xero app (client id/secret)
registered by the temple, not by me, and the chart of accounts they want used.

## 9. Phases

| Phase | Delivers | Size |
|---|---|---|
| 2 | Finance menu; quarter and FY grouping; More filters + chips; server-side paging; details drawer; e-Hundi + pooja bookings in the shared calculator | ~2 days |
| 3 | `FinanceCategories` + the category map; Consolidated / Donations / Events / Religious services / Other reports; matching Excel and PDF | ~2–3 days |
| 4 | Reconciliation: cash counts vs expected, terminal approved vs recorded, refunds, unmatched | ~1–2 days |
| 5 | Xero, as above | ~3–4 days after the temple's Xero app exists |
| 6 | Tests per phase (totals checked against the raw rows, no double counting, permissions, exports = screen), then test.hasq.org | throughout |

Each phase goes to **dev → test.hasq.org** only. Nothing goes to prod until you say so.

## 10. Decisions needed

1. **Reports.** Should financial reports move under Finance, with Pooja/Inventory/Staff reports
   moved to their own modules' pages (recommended) or kept as a separate "Operational reports"
   item?
2. **Categories.** Is the type-based primary category (Donations / Religious services /
   Ticket sales / Other), with Events as a cross-view, the right split? The alternative counts
   event donations under Events, and then General donations becomes its own row.
3. **Canteen.** Should we leave it out (recommended for now), or import daily totals from the
   SievesPOS canteen app later?
4. **Xero.** Does the temple have Xero, and who will register the app and approve mappings
   (the Treasurer)? Should postings be daily summaries (recommended) or one record per donation?
5. **Dashboard.** Should it keep Today / This week / This month (recommended), or also switch
   to the financial year?
6. **Access.** Should the Accountant and the Treasurer's role get `finance` (view + export)
   by default?
