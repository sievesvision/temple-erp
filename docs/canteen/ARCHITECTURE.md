# SievesPOS Dine: canteen and restaurant suite

Migration plan and target architecture: from the SSVK canteen system (`C:\ssvk_canteen`, Django) into the SSVK ERP (Laravel).

Status: **plan for review**. No code yet. Everything for the canteen goes on the `canteen` branch.

---

## 1. Goals

1. **Parity first.** Everything the canteen does today keeps working, in the same ERP the temple already uses:
   - counter POS;
   - shifts and staff;
   - kitchen and status displays;
   - announcements;
   - kiosk and self-order;
   - printing;
   - EFTPOS;
   - the `ssvkadmin` portal.
2. **One system, one login.** Canteen users, roles, EFT terminals, kiosks, audit log, cash banking and reports use the ERP's existing parts. There is no second user database.
3. **Keeps working when the internet drops.** The canteen runs on a local network during busy festival days. Orders, cash payments, printing, kitchen screens and announcements must carry on with no internet, and sync afterwards.
4. **Faster and easier to use.** Touch-first screens that look modern, the fewest taps per order, and instant updates on every screen.
5. **Ready to grow into a restaurant suite.** Table service, QR ordering, modifiers and combos, split payments, printer routing, customer display pairing, self-service kiosks and online pre-orders.
6. **Safe migration.** The importer can be re-run against the old database, the two systems run in parallel, cutover is clean, and nothing is lost.

---

## 2. What exists today (inventory)

### 2.1 Canteen POS (Django 3.2 + Channels/Redis + MySQL, runs on the canteen PC)

| Area | What it does today |
|---|---|
| **Shifts** | There is one open shift at a time, and everything hangs off it. Shift staff each have a job role: dosa making, poori making, delivery, order taking, tea, supervisor and so on. Opening balance; closing cash count by denomination (`CashBalance`); banking amount; comment; finalise; PDF and email to `SubmitShiftEmail` recipients. |
| **Shift items** | Per-shift stock for each item: `quantity_available` (-1 = unlimited), available/sold-out, and live `preparing` / `ready` / `delivered` counters. |
| **Items** | Title, price, discount price, a fixed category (Main, Side, Pre-packed, Extra, Drinks, Special), food type (dosa, poori, combo, soft drinks, other; this sends items to kitchen screens), label colour, image, item number (hotkey), active. |
| **Orders** | Order number, token number, customer name, register, dining option (dine-in or takeaway), status (preparing → ready → delivered), ordered, ready and delivered times, paid flag, totals (received, refunded, change given), `mode_of_payment`, wait-for-ready time. |
| **Payments** | Cash, "bank" (which actually means EFTPOS), Albert, Temple, other. Each payment has an amount, change given, refund flag, RRN, device and comment. Split payments are possible (many payments per order). |
| **Registers** | Each register is **identified by its IP address** and links to an EFT terminal, a customer printer and a kitchen printer. It has an `is_kiosk` flag and a payment options list. |
| **EFTPOS** | A raw TCP socket to PC-EFTPOS (Linkly local) per terminal, with polling and last-transaction recovery. There is also a Linkly cloud API experiment. |
| **Printers** | ESC/POS network printers (python-escpos): customer receipt, kitchen ticket, token, cash drawer kick. |
| **Real time** | A single Channels group, `update`. Every screen reloads parts of itself when any message arrives. |
| **Announcements** | "Token N is ready", "please bring your tray" and "pay at counter". These are pre-generated gTTS mp3 files in several voices, played through **the server PC's speakers** (pygame). |
| **Screens** | Order status board, pending orders (per food type), order manager (kitchen screen, two layouts), item stats (two layouts), menu board, signage, customer display, customer self-order page and kiosk. |
| **POS actions** | Add and update cart, submit, update and delete orders, print, announce, open cash drawer, restart or turn off the POS, due-order list, refresh EFT connection, shift item availability, add staff, update job role, settings and timezone. |
| **Security** | `allow_only_internal_use` is an IP-based guard. Logins use allauth, with session-conflict and failed-login lockout. |

### 2.2 Canteen admin portal (`core/ssvkadmin`, 45 routes)

- **Login and account:** login, logout, password reset, profile.
- **Dashboard:** KPIs and a dashboard API.
- **Shifts:**
  - list, Excel export, PDF, orders, admin edit;
  - add a manual order;
  - summary cache (refresh and clear) and summary export.
- **Orders:** list.
- **Items:** list, charts, save.
- **Users:** create, edit, reset password, delete, switch on or off.
- **Staff:** add and edit, shift history, merge duplicates.
- **Money:** banking, payment analysis with breakdown, revenue with API.
- **Other:** devices, user guide, clear global dates.

### 2.3 What the ERP (`ssvk`, Laravel 12) already has and we reuse

| ERP part | Canteen use |
|---|---|
| Users, roles, `RolePermission`, `session('active_role')`, level-based access (e.g. `EventTicketAccess`, `TicketControllerLevel`) | Canteen roles and permissions. One login, and a PIN to switch user at the POS. |
| `EftTerminal` + `CbaSciService` (mx51 SCI) + `LinklyEftService` (Linkly Cloud) + `EftTerminalAccess` + the terminal registry | Card payments, refunds, pairing, logon and terminal health, all without new code for the cloud terminals. |
| `KioskDevice` + `KioskDeviceService` + `AuthenticateKioskDevice` + the Android tablet app | Registering kiosks, customer displays and kitchen screens, with credential tokens, revoke and rotate. |
| `RegisterService`, `TillWorkspace`, `CashSettlementService`, `cash_bankings` | Registers, tills, cash counts, settlements, banking. |
| `EscPosPrinterService`, `ThermalPrinterSettings`, `ThermalPrintController` | ESC/POS formatting and sending. This gets extended into a print job queue. |
| `AuditLogService`, `NotificationService`, mail | Audit trail, shift report emails. |
| `StripeConfigService` (named accounts, test/live) | Online and QR-order payments into a chosen Stripe account. |
| Event ticketing pattern (manage, counter POS, door check-in, portal summary, themes) | The model for the canteen: module settings, counter POS, access levels, portal dashboards and themes. |

---

## 3. Architecture at a glance

```
                    ┌──────────────────────────── CLOUD (hasq.org, Hostinger) ───────────────────────────┐
                    │  Laravel ERP  +  Canteen module                                                     │
                    │  • Source of truth: menu, prices, users/roles, devices, printers, settings, reports │
                    │  • Admin portal (Blade)       • QR / online orders + Stripe     • Reports, exports  │
                    │  • Sync API  (/api/canteen/sync/*)   • Realtime (Pusher-compatible or polling)      │
                    └───────────────▲───────────────────────────────────────────────▲────────────────────┘
                                    │ HTTPS: push outbox / pull config + online orders │
                    ┌───────────────┴──────────── CANTEEN SITE (LAN) ─────────────────┴──────────────────┐
                    │  EDGE NODE  (canteen PC, always-on; same Laravel codebase, CANTEEN_NODE=edge)       │
                    │  • Local MySQL/MariaDB: live shift, orders, payments, print jobs (source of truth   │
                    │    for the running shift)        • Laravel Reverb WebSocket hub (LAN, <100 ms)      │
                    │  • Print worker (ESC/POS, cash drawer, printer status)  • PC-EFTPOS (Linkly local)  │
                    │  • Sync worker (outbox ⇄ cloud)  • Serves POS/KDS/kiosk/display web apps on LAN     │
                    └──────▲──────────────▲───────────────▲──────────────▲──────────────▲───────────────┘
                           │              │               │              │              │
                   Counter POS     Customer display   Kitchen screens  Status board   Kiosks / tablets
                   (touch PC)      (2nd monitor,      (per station)    + announcer    (Android app or
                                    BroadcastChannel)                  (audio)         browser)
                           │
                    EFT terminals: mx51 SCI (cloud) · Linkly Cloud · PC-EFTPOS (local, via edge)
                    Printers: receipt · kitchen per station · label · bar (ESC/POS over LAN)
```

### 3.1 Two ways to deploy (one codebase)

| Mode | When to use it | How it works |
|---|---|---|
| **Edge (recommended for the SSVK canteen)** | Festival days, lots of screens, local printers, must run without internet | Devices on the LAN talk to the edge node. The edge owns the live shift and keeps syncing up to the cloud. The cloud pushes down menu and config changes and online orders. |
| **Cloud only** | Small stalls, a pop-up, a second site with no PC | Devices talk to hasq.org directly. Real time comes from a Pusher-compatible service, or short polling as a fallback. Screens are PWAs with an offline outbox (cash only while offline). |

**Why an edge node:** Hostinger shared hosting can't run a long-lived WebSocket server, and it can't reach LAN printers or a PC-EFTPOS socket. The canteen already runs on a local PC today, so this keeps what works (local speed, local printers, no internet needed) and adds the cloud for admin, reporting and online ordering.

The edge runs **the same Laravel app** with `CANTEEN_NODE=edge`. There's one codebase, one test suite, and no second language.

### 3.2 Who owns which data (this prevents sync conflicts)

| Data | Owner | Sync direction |
|---|---|---|
| Menu (categories, items, variants, modifiers, combos, prices), tables, printers, devices, users and roles, settings | **Cloud** | Cloud → edge (versioned pull, plus an instant "config changed" signal) |
| Shift, orders, order items, payments, cash counts, print jobs, item availability during a shift | **Edge** (the node running the shift) | Edge → cloud (append-only outbox; idempotent because every row has a UUID) |
| QR, online and pre-orders taken in the cloud | **Cloud**, until the edge claims them | Cloud → edge (pulled within about 2 s, or pushed over WebSocket), then status flows edge → cloud |
| Reports, exports, analytics | **Cloud** (from synced data) | n/a |

Rules:
- Every operational row has a **UUID primary key** generated by whichever device created it (the browser, the edge or the cloud). A numeric `id` is kept for joins and reports.
- Order and token numbers come from **per-register blocks**, so two registers never clash offline. For example, Register 1 uses 1–499 and Register 2 uses 500–999 within a shift; or there's a prefix (A12, B07). Which scheme is a setting.
- Money is never edited in place after payment. Refunds and voids are new rows. The outbox is append-only, which makes sync simple and auditable.

---

## 4. Module layout in the Laravel codebase

Everything sits behind a feature flag, `CANTEEN_ENABLED`, and in its own namespace so that merging with `dev` stays painless.

```
app/Canteen/
  Models/            Menu*, Order*, Payment*, Shift*, Station, Printer*, Display*, Table*, ...
  Services/          OrderService, PricingService, PaymentService, ShiftService, StockService,
                     PrintRouter, PrintQueue, Announcer, RealtimeBroadcaster, SyncService,
                     NumberingService, EftGateway (wraps CbaSci / LinklyCloud / PcEftpos)
  Http/Controllers/  Pos/, Kds/, Display/, Kiosk/, QrOrder/, Admin/, Api/Sync/
  Events/            OrderPlaced, OrderUpdated, OrderPaid, ItemStatusChanged, OrderReady,
                     OrderDelivered, AvailabilityChanged, CartMirrored, AnnouncementRequested
  Jobs/              PrintJobDispatch, SyncPush, SyncPull, ShiftReportEmail
  Console/           canteen:import-legacy, canteen:sync, canteen:print-worker, canteen:edge-doctor
resources/views/canteen/   admin (Blade, ERP look)  +  app shells for the POS/KDS/kiosk SPA
resources/js/canteen/      POS, KDS, display, kiosk, QR: Vite + Alpine.js (or Vue 3), PWA service worker
routes/canteen.php         web + api routes, loaded only when CANTEEN_ENABLED
database/migrations/       2027_xx_xx_canteen_* (table prefix canteen_)
tests/Feature/Canteen/     feature tests; tests/Browser/Canteen (Dusk or Playwright) for the POS flows
```

**Front end:** the admin pages are Blade in the ERP style (filter panel on top, search inside the table card). The live apps (POS, KDS, customer display, kiosk, QR ordering) are small Vite-built pages with a service worker. They are fast, work offline and update from the server over a WebSocket. Full-page reloads on every event, as today, go away.

---

## 5. Data model (new `canteen_` tables)

Every table has `id` (bigint), `uuid` (char 36, unique), timestamps and `legacy_id` where data is imported. Money columns are `decimal(10,2)`.

### Menu and catalogue
- **`canteen_categories`**: name, colour, icon, sort, visible_on (pos, kiosk, qr, menu board), active. This replaces the hard-coded categories.
- **`canteen_stations`**: name (Dosa, Poori, Drinks, Tea, Packing), colour, printer_id, kds_enabled. This replaces `food_type`.
- **`canteen_items`**:
  - basics: category_id, station_id, name, short_name (for kitchen tickets), description, image;
  - price, plus cost (optional, for margin);
  - item_number (hotkey), label_colour;
  - tax_rate (GST-free or 10%);
  - dietary tags (veg, vegan, gluten-free, contains nuts, dairy; JSON);
  - channels (pos, kiosk, qr, online);
  - availability schedule (e.g. breakfast 7–11);
  - prep_seconds (for ETAs);
  - active, sort.
- **`canteen_item_variants`**: item_id, name (Small, Large), price_delta.
- **`canteen_modifier_groups`**: name (Extras, Spice level), min, max, required. **`canteen_modifiers`**: group_id, name, price_delta, station override. **`canteen_item_modifier_groups`** (pivot).
- **`canteen_combos`** and **`canteen_combo_slots`**: a combo price with choose-one slots. This replaces the "combo" food type.
- **`canteen_price_lists`**: optional channel or time pricing (festival prices, staff prices).

### Sites, devices and hardware
- **`canteen_sites`**: name, timezone, node mode (edge or cloud), edge_token (hashed), last_seen. This allows more than one canteen or stall.
- **`canteen_registers`**:
  - site_id, name;
  - number block or prefix;
  - default dining option;
  - payment methods;
  - eft_terminal_id (the ERP `eft_terminals`);
  - receipt_printer_id;
  - display pairing;
  - cash drawer printer;
  - kiosk_device_id (for kiosk registers).
  - This replaces identifying registers by IP address.
- **`canteen_printers`**: site_id, name, connection (network, edge-USB, browser), ip, port, paper width (58 or 80 mm), role (receipt, kitchen, label, bar), status, last_status_at.
- **`canteen_print_routes`**: which printer gets what (station → printer, register → receipt printer, copies, with or without prices).
- **`canteen_print_jobs`**: uuid, printer_id, kind (receipt, kitchen, token, report, test), payload (rendered ESC/POS text or structured data), status (queued, printing, done, failed), attempts, error, order_id. Reprints come from here.
- **`canteen_displays`**: kind (customer, kds, status_board, menu_board, signage, announcer), register_id or station_id, pairing_code, kiosk_device_id, layout settings (JSON), last_seen.
- **`canteen_tables`**: site_id, area (Hall, Outside), label, seats, qr_token, position (x, y) for the floor plan, status.

### Shifts and cash
- **`canteen_shifts`**:
  - site_id, number, opened_at and by, closed_at and by, status (open, closing, closed, finalised);
  - opening float;
  - expected cash, counted cash, variance;
  - eft totals, banking amount;
  - comment;
  - report_pdf_path.
  - Links to ERP `cash_settlements` / `cash_bankings`.
- **`canteen_shift_registers`**: which registers were open, and each till's float and count (several tills per shift).
- **`canteen_cash_counts`**: shift or till, kind (open, close, drop), denominations (JSON: 100, 50 … 5c), total. This replaces `CashBalance`.
- **`canteen_cash_movements`**: drops, payouts (e.g. buying milk), float top-ups, each with a reason and who did it.
- **`canteen_shift_staff`**: shift_id, staff (ERP `staff` or a volunteer record), job role, start and end, paid flag.
- **`canteen_shift_items`**: shift_id, item_id, price snapshot, stock (-1 = unlimited), sold-out flag, and counters (queued, preparing, ready, delivered). This keeps today's live stock behaviour.

### Orders and payments
- **`canteen_orders`**:
  - uuid, site_id, shift_id, register_id;
  - order_no, token_no;
  - channel (counter, kiosk, qr, online, phone);
  - dining option (dine-in, takeaway, table, delivery-to-table), table_id;
  - customer name, mobile, notes;
  - status (draft, placed, in_kitchen, ready, delivered, completed, cancelled);
  - payment_status (unpaid, part_paid, paid, refunded, part_refunded);
  - subtotal, discount, surcharge, tax, total;
  - paid, refunded, change;
  - placed_at, ready_at, delivered_at;
  - created_by, device;
  - eta_at, priority (rush);
  - external ref (Stripe session).
- **`canteen_order_items`**: order_id, item_id, variant, name snapshot, unit price, qty, modifiers (JSON snapshot plus priced lines), notes, station_id, item status (queued, preparing, ready, served, voided), fired_at, ready_at, served_at, course no., seat no. (for splitting by seat).
- **`canteen_payments`**:
  - order_id, method (cash, card, stripe, voucher, account, comp, other), amount, tendered, change;
  - for cards: eft_terminal_id, provider (mx51, linkly_cloud, pc_eftpos), transaction refs (RRN, auth, txn id), surcharge, receipt texts;
  - is_refund, refund_of, status (pending, approved, declined, reversed);
  - created_by, device, shift_id.
  - Split payments are simply several rows.
- **`canteen_discounts`** (presets: staff 50%, volunteer meal, manager comp) and **`canteen_order_discounts`**.
- **`canteen_vouchers`**: code, value or item, balance, expiry (gift cards, meal tickets, prepaid festival coupons).
- **`canteen_accounts`**: house accounts, e.g. "Temple" and "Albert" from today. Orders are charged to the account and settled later with a statement.

### Operations and system
- **`canteen_announcements`**: template key, text (per language), voice, audio file (pre-rendered), enabled.
- **`canteen_sync_outbox`** / **`canteen_sync_inbox`**: uuid, entity, op, payload, created_at, sent_at, ack_at, attempts.
- **`canteen_settings`**: key/value. Numbering, voices, auto-print, dining defaults, service charge, rounding to 5c for cash, display themes.
- The ERP `audit_logs` records every sensitive action: void, refund, discount, price override, drawer open, shift edit.

---

## 6. Order and item lifecycle

```
Order:  draft ──place──▶ placed ──(any item fired)──▶ in_kitchen ──(all items ready)──▶ ready
          │                 │                                                          │
          └──cancel         └──cancel (manager, refunds any payment)                   ├─announce / notify
                                                                                       ▼
                                                              delivered/collected ──▶ completed
Payment status runs alongside: unpaid → part_paid → paid  (pay-first counter, or pay-later table/tab)

Item:   queued ─▶ preparing ─▶ ready ─▶ served        (or voided with reason)
```

- **Pay first (counter, default), pay later (tables or tabs), and pay at counter (kiosk or QR "pay at counter")** are all settings per channel.
- When an order is **placed**, its items go to the right stations (kitchen screen and/or kitchen printer). When the **last item is ready**, the order becomes `ready`: the status board shows the token, the announcer speaks, and the customer gets an SMS or push message if they left a number. The counter **bump** marks it delivered.
- **Live stock:** placing an order reserves shift-item stock. When stock reaches 0 the item shows sold out on every screen instantly (POS, kiosk, QR, menu board). Today's preparing, ready and delivered counters are kept for the item stats screens.
- **ETA:** worked out from the queue and each item's prep time, shown on receipts, the status board and QR orders.

---

## 7. Real-time design

**One event catalogue, with channels named by site:**

| Event | Channel | Who listens |
|---|---|---|
| `order.placed`, `order.updated`, `order.cancelled` | `site.{id}.orders` | POS order list, kitchen screens, order manager |
| `order.item.status` | `site.{id}.station.{sid}` + `site.{id}.orders` | kitchen screens, expo, POS |
| `order.ready`, `order.delivered` | `site.{id}.status` | status board, announcer, QR order page (`order.{uuid}` private) |
| `order.paid` | `site.{id}.orders` + `register.{rid}` | POS, customer display |
| `availability.changed` | `site.{id}.menu` | POS, kiosk, QR, menu board |
| `cart.mirror` | `register.{rid}.display` | the paired customer display (when it's on another device) |
| `announce.request` | `site.{id}.announce` | announcer screens |
| `config.changed` | `site.{id}.config` | all devices (reload menu or settings) |
| `print.job.status` | `site.{id}.print` | POS (shows "printer out of paper") |

**Transport, in order of preference:**
1. **Edge:** Laravel Reverb on the edge node, on the LAN. Instant, and it works with no internet.
2. **Cloud only:** a Pusher-compatible managed service (Pusher or Ably; the free tier covers a canteen). Same Laravel broadcasting code; only the driver changes.
3. **Fallback:** the client polls `/api/canteen/changes?since=<version>` every 1–2 s. Each site has a monotonic `change_version` and the server returns only the differences. Screens switch to this automatically if the socket drops.

**Message content:** each event carries the changed entity (or a small diff) plus the site `change_version`. Clients apply it in place: no page reloads, and no "reload everything" as with today's single `update` group. If a client sees a gap in versions it re-syncs with one snapshot call.

---

## 8. Customer display pairing (the main new feature)

**Same machine, second monitor (most common):**
1. On the POS, choose **"Open customer display"**. The POS asks for window-management permission (Chrome's `getScreenDetails()`) and opens the display **full screen on the other monitor automatically**. No dragging windows.
2. The POS and the display talk over **`BroadcastChannel`** in the same browser: every cart change appears **instantly**, with no server round trip, even offline.
3. The pairing is remembered on that machine. After a restart the POS offers "Re-open customer display" with one tap. A desktop shortcut flag (`?display=auto`) also lets a kiosk-mode browser start both windows at boot.

**Separate device (a tablet or a TV stick facing the customer):**
1. Open `/{site}/display`. The display shows a **6-digit code and a QR code**.
2. On the POS, choose **Settings → Pair display → enter the code** (or scan the QR with the POS tablet's camera). The display is linked to that register and gets a device token (the ERP `KioskDevice` credential model, so it can be revoked and rotated).
3. Cart updates then flow over `register.{rid}.display` through the edge WebSocket.

**What the display shows:**
- While idle: the logo, promotions, the menu with sold-out items, a QR code for ordering.
- During an order: the cart with items, modifiers and quantities, and running totals.
- At payment: "Tap your card on the terminal", tender given and change, then thank you and the token number.
- Also: a QR code for Stripe pay on QR-pay registers, a "get your receipt by SMS or email" prompt (optional), and the theme and language.

---

## 9. Payments

| Method | Detail |
|---|---|
| **Cash** | Quick-tender buttons: exact amount, the next $5, $10, $20 and $50 above the total. Change on screen and on the customer display. The drawer kicks through the receipt printer. Optional rounding to 5c. |
| **Card, mx51 SCI (CBA Smart)** | Reuses the ERP `CbaSciService`: pair, purchase, refund, cancel, last-transaction recovery, receipts. |
| **Card, Linkly Cloud** | Reuses the ERP `LinklyEftService`. |
| **Card, PC-EFTPOS (Linkly local, today's terminals)** | An `EftGateway` driver on the **edge node** (TCP socket, as today, rewritten in PHP). It keeps working without cloud access, as long as the terminal has its own bank link. |
| **Split payment** | **By amount** (e.g. $20 cash + the rest on card), **by item** (tick items per payer), **evenly** (by N people), **by seat** (tables). Partial payments keep the order `part_paid` until it's settled. |
| **Stripe** | QR and online orders: Checkout or Payment Element, Apple Pay and Google Pay. Uses `StripeConfigService` named accounts, so the canteen can have its own Stripe account if wanted. |
| **Vouchers and meal tickets** | Pre-sold festival coupons or gift cards with a balance. Scan the barcode or QR, or type the code. |
| **House accounts** | "Temple", "Albert" and so on (today these are payment types). Orders go on the account, and statements and settlements come from the admin portal. |
| **Comp, staff and volunteer meals** | A discount preset with a reason. Limits set by role. A manager PIN is needed above the limit. |
| **Refunds and voids** | Full or partial, back to the original method (card refund through the same terminal). A manager PIN and a reason are required. Everything goes to the audit log. |
| **Surcharge** | Optional card surcharge (a percentage) shown before paying. This mirrors the event ticket fee setting. |

---

## 10. Printing

- **Printer registry** in the admin: add a printer (IP or USB-on-edge), then **test print** and **live status** (online, paper out, cover open, read with ESC/POS status commands), paper width, and logo.
- **Routing rules:**
  - receipts go to the register's printer;
  - kitchen tickets go to each **station's** printer, split by station, with large item names and modifiers in bold;
  - tokens go to the receipt printer;
  - labels (takeaway cups) go to a label printer;
  - copies and the "print prices on kitchen copy" option are set per route.
- **Print job queue** (`canteen_print_jobs`): printing never blocks the POS. Failed jobs retry, and after N failures they **re-route to a backup printer** and show a toast on the POS. Reprint any job from the order screen. Printers are watched continuously, and a printer problem shows a red dot on the POS header.
- **Where printing happens:** the edge print worker sends to LAN printers. In cloud-only mode the fallback is the browser (`window.print()` with 80 mm CSS) or the Android app's printer bridge.
- **Templates:** customer receipt (with QR to view the order, the ABN and GST lines), kitchen ticket, token slip, shift X/Z report and test page. Editable header and footer in the admin.

---

## 11. Announcements and the order-ready system

- **Announcer screen** (`/{site}/announcer` or built into the status board). Any screen with speakers, **not the server PC**. This fixes today's dependency on pygame running on the server.
- **Audio:**
  - Pre-rendered voice files per template and voice (today's Ravi, Heera, Linda… mp3s are imported). Numbers are joined together ("Token" + "one hundred and twelve" + "is ready").
  - Fallback: the browser's Web Speech API.
  - Optional **Tamil and English** pairs.
  - A chime before each announcement; a queue so announcements never overlap; a repeat button.
- **Triggers:**
  - automatic when an order becomes ready (can be switched off);
  - manual "announce" from the POS or kitchen screen;
  - "please bring your tray" and "please pay at the counter" buttons, as today;
  - custom broadcast text from a manager ("Kitchen closes in 10 minutes").
- **Status board:** two columns, **Preparing** and **Ready** (big tokens). The newest ready token flashes. Tokens clear automatically once collected, or after N minutes. Optional ETA per token.
- **Customer messages:** an SMS or web-push "Your order #112 is ready" for orders with a mobile number (QR or online orders always have one).

---

## 12. Screens and URLs (old → new, duplicates merged)

### 12.1 Live apps (touch, PWA)

| New URL | Replaces | Notes |
|---|---|---|
| `/canteen/pos` | `/` (HomeView), `order-detail`, `get-order-list`, `submit-order`, `update-order*`, `add-to-cart*`, `update-item-in-cart*`, `delete-order`, `due-order-list`, `print-order`, `open-cashdrawer` | A single-page POS: menu, cart, pay, orders, shift. The cart is handled in the browser and the server receives whole orders (fewer round trips than today's per-item `add-to-cart`). |
| `/canteen/pos/shift` | `create-shift`, `shift-detail*`, `get-shift-list`, `shift-submit`, `shift-items`, `shift-staffs`, `add-new-staff`, `update-job-role`, `shift-available-items`, `update-shift-item*` | Open shift (count float), roster and job roles, live stock and sold out, cash drops and payouts, close shift (count, variance, banking, email). |
| `/canteen/kds/{station?}` | `order-manager-display`, `order-manager-list-display`, `pending-order-display[/food_type]`, `kd-order-detail` | One kitchen screen with **layout options** (tiles or list), filtered by station. Item bump, order bump, recall, timers and all-day counts. |
| `/canteen/expo` | (new) | The pass or expeditor view: every order and its station progress, with one tap to mark delivered. |
| `/canteen/status` | `order-status-display`, `get-ready-tokens` | Preparing / Ready board, with the announcer built in. |
| `/canteen/announcer` | `announce-order`, `announce-for-tray`, `announce-for-pay` | A standalone audio player screen (or part of the status board). |
| `/canteen/items-board` | `items-stats-display`, `items-stats-list-display` | One screen with a layout option: live preparing, ready and delivered counts per item. |
| `/canteen/menu-board` | `menu-board`, `menu-board-items`, `canteen-signage`, `get-signage-manager` | A digital menu with live sold-out, rotating promos and signage slides (managed in the admin). |
| `/canteen/display` | `customer-display`, `cd-order-detail`, `render-customer-cart` | The customer display (see section 8). |
| `/canteen/kiosk` | `kiosk`, `customer-order`, `submit-customer-order` | A self-order kiosk. The customer order page merges into it. |
| `/t/{qr_token}` | (new) | QR table or pickup ordering on the customer's phone. Pay with Stripe or at the counter, with live order tracking. |
| `/canteen/order/{uuid}` | (new) | The customer's order tracking page (linked from the receipt QR code and SMS). |

**Dropped:**
- `turn-off-pos` and `restart-pos`: device control moves to the edge doctor or the OS. The POS must not shut down the server.
- `update-timezone`: the site setting covers it.
- `get-visitor-ip`: IP identification is gone.
- `session-conflict`: the ERP session policy handles it.
- `eftclient` / `eftpos` / `refresh-connection`: replaced by the ERP terminal registry, plus the edge PC-EFTPOS status.
- `printers copy.py` and `kiosk_old.html`.

### 12.2 Admin portal (Blade, inside the ERP under `/admin/canteen`)

| New page | Replaces `ssvkadmin` |
|---|---|
| Dashboard: today, shift, week; sales; orders; average ticket; top items; hourly heat map; payment mix; live orders | `/`, `api/dashboard-data` |
| Shifts: list, detail, PDF, Excel export, admin edit (audited), add manual order, summary with export | `shifts/*` (summary cache → indexed reporting tables; manual refresh/clear no longer needed) |
| Orders: search and filter (date, register, channel, status, method), detail, refund, reprint | `orders/` |
| Menu: categories, items, variants, modifiers, combos, stations, price lists, schedules, import/export CSV | `items/`, `items/save/` |
| Item analytics: sales, mix, prep times, sold-out times, waste | `items/charts/` |
| Staff and roster: canteen staff and volunteers, job roles, shift history, **merge duplicates**, volunteer hours | `staff/*` |
| Users and access: this is the **ERP's** Users and Roles page with canteen roles (no separate user list) | `users/*`, `login`, `logout`, `password-reset*`, `profile` |
| Banking and cash: settlements, banking runs, variances (the ERP `cash_bankings`) | `banking/` |
| Payments: method analysis, card vs cash, EFT reconciliation per terminal | `payment-analysis/*` |
| Revenue: by day, week, month and financial year, GST report, export | `revenue/`, `api/revenue-data/` |
| Devices: registers, printers and routes, displays and pairing, kiosks, kitchen screens, **edge node health** | `devices/` |
| Tables and floor plan; QR codes (print sheet) | (new) |
| Vouchers and house accounts | (new) |
| Announcements and voices; signage and menu board content | (new; today it's partly in POS settings) |
| Settings: numbering, dining options, payment methods, surcharge, rounding, receipts, themes | POS `update-settings`, `get-settings` |
| User guide | `userguide/` |
| Audit log (filtered to the canteen) | (new) |
| Dates: remembered per user | `api/clear-global-dates` |

---

## 13. Offline mode

| Situation | What keeps working |
|---|---|
| **Internet down, edge up** (the common festival case) | **Everything on the LAN:** orders, cash, PC-EFTPOS cards (if the terminal has its own bank link), printing, kitchen screens, status board, announcements, customer display. Card payments through mx51 or Linkly Cloud are unavailable (the POS greys them out with a reason). QR and online ordering pause (the QR page says so). The sync outbox catches up automatically when the connection returns; a banner shows "Offline – 37 orders waiting to sync". |
| **Edge down or the LAN flaky** (device can't reach the edge) | The POS PWA keeps working alone for **cash orders**: it uses the menu cached in IndexedDB and saves orders in a local outbox using the register's own number block. The paired customer display still works (BroadcastChannel). It prints through the browser if a printer is attached locally. It replays to the edge when reachable. Kitchen screens show "reconnecting" and re-sync with a snapshot. |
| **Cloud-only site offline** | Same as above (the PWA outbox). Card payments are unavailable offline. |

Safeguards:
- Every order has a device-generated UUID, so a replay can never double-insert.
- Offline orders are flagged, so managers can review them.
- Shift close is blocked until every outbox is empty, or a manager forces it with a warning.

---

## 14. Self-service kiosk

- A full-screen touch app: large photos, categories, combos and upsell ("add a drink for $2"), modifiers, allergen icons, cart, choose dine-in, takeaway or table number.
- **Payment:**
  - on the attached EFT terminal (the kiosk register has its own terminal; uses the ERP `KioskDevice.eft_terminal_id` pattern);
  - or "pay at counter" (prints a slip with a barcode, and the POS scans it to pull up the order);
  - or Stripe QR.
- **Safety:**
  - inactivity reset (with an "Are you still there?" prompt);
  - accessibility mode (larger text, items brought lower on the screen);
  - language toggle;
  - sold-out items update live;
  - registered and revoked like the ERP kiosks (credential token).
  - The kiosk can't reach any staff function.

---

## 15. Table ordering (optional, switched on per site)

- Floor plan editor (drag tables, areas). Table states: free, seated, ordered, food out, bill requested, needs cleaning.
- Waiter mode on phones or tablets: open a table, add items by seat, **fire by course**, send messages to the kitchen, move or merge tables, split the bill by seat or item, and take payment at the table (EFT terminal or Stripe QR on the customer display).
- **QR at the table:** customers order from their phone. Orders arrive as `channel=qr` attached to the table, and pay-now or pay-at-end is a setting.

---

## 16. Faster service (the "speed pack")

- **Item number hotkeys** on a keyboard, as today, plus on-screen search (type "mas" and Masala Dosa appears).
- **Favourites grid**: the top 12 items, learned from sales per time of day.
- **Repeat the last order**, **re-order by token** and **"same again" for a table**.
- **Express mode**: one tap adds an item and a second tap on Pay Exact settles it in cash (queue-busting on festival days).
- **Park and recall** orders; hold an order while the customer decides.
- **Quick PIN switch user** (4–6 digits) on a shared POS, with auto-lock after inactivity.
- **Barcode or QR scan**: vouchers, kiosk slips, pre-packed items.
- **Optimistic UI**: buttons react instantly and the server confirms in the background.
- **Keyboard shortcuts**: F1 new order, F2 cash exact, F3 card, F8 reprint, Esc cancel.
- **Line-busting**: staff take orders on a phone in the queue, and the customer pays at the counter or on the phone (QR).
- **Pre-orders**: online ordering with pickup time slots for festival days (capacity per slot).

---

## 17. Management and common practices

- **Roles:**
  - Canteen Manager: everything, including refunds and shift edits;
  - Canteen Supervisor: shift open and close, voids under a limit, stock;
  - Cashier: POS and cash;
  - Kitchen: kitchen screen only;
  - Volunteer: POS with limits.
  - All of these are the ERP roles and levels, following the Event Coordinator level pattern.
- **Manager PIN override** for voids, refunds, discounts above a limit, price overrides, opening the drawer without a sale and reopening a closed shift.
- **Cash control:** blind close (the cashier counts before seeing the expected figure), variance thresholds, cash drops during the shift, payouts with a reason and a receipt photo.
- **X report** (mid-shift, doesn't close) and **Z report** (close), both printed and emailed. Shift PDF, as today.
- **Stock and waste:** per-shift stock and sold out (as today); waste log (burnt or expired), low-stock alerts, optional ingredient-level stock later.
- **GST:** per-item tax rate, a tax invoice on request (reuses the ERP GST and ABN settings), BAS-ready export.
- **Reports:** item mix, hourly sales, prep times (placed → ready), wait time (ready → delivered), staff performance, channel mix, discount and void reports, and the legacy imported history included.
- **Audit log** for every sensitive action, with the device and the user.
- **Backups:** the edge node backs up its database nightly and at every shift close, and the cloud keeps everything through sync.

---

## 18. UI and design system

- **Touch-first:**
  - touch targets at least 48 px (64 px on the POS tiles);
  - big photo tiles with the price, and an item number badge;
  - category rail on the left, cart on the right, Pay bar at the bottom;
  - swipe a cart line to remove it, long-press for modifiers.
- **Look:** clean and modern, in the ERP theme colours (maroon and gold, like the event POS themes), plus:
  - a dark theme for kitchen screens;
  - high contrast for the status board;
  - consistent status colours: queued grey, preparing amber, ready green, delivered blue, late red.
- **Always visible:** shift number and user, register, connection state (online, edge only, offline, with the outbox count), printer status, EFT terminal status.
- **Responsive:** 24" counter touch screen, 10" tablets (POS, kitchen screen, waiter), phones (QR, waiter) and TVs (status and menu boards).
- **Accessible:** big type on public screens, colour plus icon (never colour alone), readable at 3 m on the status board, and kiosk accessibility mode.
- **Admin:** follows the ERP admin look (filter panel on top, search inside the table card, the BTS style).

---

## 19. Migration from the existing database

**Approach: import into new tables, then run in parallel, then cut over.** This means the new system works with a migrated copy, and until cutover it can keep reading the old history.

1. **Legacy connection:** add a `canteen_legacy` database connection (read-only) to the Django MySQL database (`sievespos_db`).
2. **Importer** `php artisan canteen:import-legacy [--since=] [--dry-run]`:
   - idempotent and re-runnable (matches on `legacy_id`), so it can be run daily during the parallel run and once more at cutover;
   - the mapping:
     - `core_item` → items; food_type → stations; category → categories;
     - `core_shift` → shifts; `core_cashbalance` → cash counts;
     - `core_shiftstaff` → shift staff; `core_staff` → canteen staff, linked or merged with ERP staff or users by email or mobile;
     - `core_shiftitem` → shift items;
     - `core_order` → orders (status, dining option, tokens, times);
     - `core_orderitem` → order items;
     - `core_payment` → payments (bank → card pc_eftpos; albert or temple → house accounts; other → other);
     - `auth_user` → ERP users (by email; unmatched ones are created disabled, for review);
     - the voice mp3 files → announcement audio; item images → ERP storage;
   - **checks after every run:**
     - row counts per table;
     - sums per shift (orders total, payments total, cash counted) must match exactly;
     - a mismatch report file.
3. **Parallel run:** run one or two quiet shifts on the new POS with the old one on standby. Compare the shift reports.
4. **Cutover:** freeze the old POS, run the final import, switch the devices (new URLs, pair the displays), and keep the old system read-only for three months, then archive it.
5. **Rollback:** the old system stays installed until sign-off, and the new system never writes to the legacy database.

---

## 20. Security

- Devices use ERP `KioskDevice` credential tokens (revoke and rotate). There is no IP-based trust.
- The edge node uses a site token (hashed in the cloud) and talks to the cloud over HTTPS only. Sync payloads are signed (HMAC) and the server checks replays.
- Staff log in with ERP accounts, with a PIN for fast switching. Inactivity lock on POS devices.
- QR and kiosk pages are public but rate-limited, with order amounts checked on the server (prices are never trusted from the client).
- Card data never touches the system (the terminals and Stripe handle it).

---

## 21. Testing

- **Feature tests** (PHPUnit, in-memory sqlite plus the MySQL group): order pricing (variants, modifiers, combos, discounts, GST, rounding), split payments and refunds, stock reservation and sold out, numbering blocks, the shift close maths, sync idempotency (replay the same outbox twice), the print router, the importer (fixture legacy database → exact totals).
- **Browser tests** (Playwright): a counter order with cash and change; a card payment with a simulated terminal; customer display mirroring; kitchen screen bump → status board → announcement; offline queue and replay; kiosk flow.
- **Hardware simulators:** the existing `escpos-printer-simulator` for printers, plus the ERP's mx51 and Linkly sandbox modes.
- **Load:** 300 orders an hour on one edge node with 10 screens (festival peak).

---

## 22. Delivery plan (phases on the `canteen` branch)

Each phase ends with a demo on test.hasq.org (or an edge test PC).

| Phase | Scope | Result |
|---|---|---|
| **0. Foundations** (1 wk) | Branch, feature flag, `app/Canteen` skeleton, `canteen_` schema, roles and permissions, settings, legacy connection and importer (dry run plus checks) | The old data imported and checked on a copy |
| **1. Counter POS + shifts** (2–3 wks) | Menu admin; POS (menu, cart, modifiers, cash, quick tender, park and recall); open and close shift with cash counts, roster, live stock and sold out; receipts through the browser or an ESC/POS test; X/Z reports, shift PDF and email | A cash-only canteen can run a shift end to end |
| **2. Kitchen + real time + announcements** (2 wks) | Broadcasting events; kitchen screen per station; expo; status board; announcer with the imported voices; items board; menu board | Live kitchen flow equal to today |
| **3. Customer display + payments** (2 wks) | Same-machine pairing (Window Management plus BroadcastChannel), code pairing; EFT gateway (mx51, Linkly Cloud, PC-EFTPOS); split payments, refunds, vouchers, house accounts, discounts with manager PIN | Card and split payments, customer display |
| **4. Edge node + printing + offline** (2–3 wks) | Edge install script (Windows service: PHP, MariaDB, Reverb, workers), sync outbox and inbox, print job queue and routing, printer status, PWA offline outbox, the edge doctor and health page | Runs without internet, with reliable printing |
| **5. Admin portal parity** (2 wks) | Dashboard, shifts (edit, manual order, exports), orders, item analytics, staff and merge, banking, payments, revenue, devices, user guide, audit | `ssvkadmin` can be retired |
| **6. Self-service + tables** (2–3 wks) | Kiosk; QR ordering with Stripe; order tracking page; SMS when ready; tables and floor plan; waiter mode; pre-orders with time slots | A restaurant-ready suite |
| **7. Cutover** (1 wk) | Parallel run, final import, training and user guide, device setup, decommission plan | Live on the new system |

Working rules:
- Feature branches `canteen/<topic>` merge into `canteen`.
- `dev` is merged into `canteen` every week, so the branch never drifts.
- `canteen` merges to `dev` only behind `CANTEEN_ENABLED=false` once phase 1 is stable. Nothing reaches prod without your OK.

---

## 23. Decisions needed from you

1. **Edge PC:** is the current canteen PC staying (Windows, always on), and is it OK to install PHP, MariaDB and Reverb on it as a service? (Recommended.)
2. **Real time for cloud-only use** (QR ordering from outside the LAN): is a Pusher or Ably account OK (the free tier is likely enough), or should it poll only?
3. **Card terminals at the canteen:** keep the PC-EFTPOS (Linkly local) terminals, move to mx51 or Linkly Cloud, or have both during the change?
4. **Staff and volunteers:** should canteen volunteers become ERP users (login plus PIN), or stay as "staff" records that only cashiers log in for?
5. **Menu depth:** are modifiers and variants needed at launch (e.g. "extra chutney", "large"), or only in phase 6?
6. **Table service and QR ordering:** needed for the SSVK canteen, or for future restaurant customers only?
7. **Languages for announcements and the kiosk:** English and Tamil?
8. **Stripe for canteen QR and online orders:** the main temple account, or a separate canteen account (a named account, like the fundraiser)?
9. **Product name:** working name "SievesPOS Dine". Alternatives: sievesDINE, sievesKITCHEN, sievesCANTEEN.
