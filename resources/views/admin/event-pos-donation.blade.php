<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no">
    <title>POS · {{ $event->event_name }} · SievesPOS v{{ config('sievespos.version') }}</title>
    <link href="{{ asset('vendor/bootstrap/css/bootstrap.min.css') }}" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="{{ asset('vendor/fonts/dm-sans-playfair/dm-sans-playfair.css') }}" rel="stylesheet">
    <link href="{{ asset('vendor/fonts/ibm-plex-mono/ibm-plex-mono.css') }}" rel="stylesheet">
    @include('admin.partials.event-pos-styles')
</head>
<body class="pos-theme-{{ in_array($event->pos_theme, \App\Models\Event::POS_THEMES, true) ? $event->pos_theme : 'maroon' }}" data-pos-view="entry">
@unless($event->acceptsDonationsSwitch())
<div style="position:sticky;top:0;z-index:2000;background:#b42318;color:#fff;padding:10px 16px;text-align:center;font-weight:600;">Donations are switched off for {{ $event->event_name }}. New donations can't be taken on this counter.</div>
@endunless
    @include('partials.test-banner')
    <nav class="pos-nav" aria-label="Counter">
        <div class="pos-brand">
            <img src="{{ $temple['admin_logo_icon'] ?? $temple['logo'] ?? '' }}" alt="" class="pos-brand-logo">
            <div class="pos-brand-text">
                <h1>{{ $event->event_name }}</h1>
                <span class="pos-brand-sub">{{ $temple['name'] ?? 'Temple' }}</span>
            </div>
        </div>

        <span class="pos-nav-rule" aria-hidden="true"></span>
        <div class="pos-nav-tools">
            {{-- The card terminal this tablet charges on, always in view; tap to change. --}}
            <button type="button" class="pos-term-chip" id="posTermChip" hidden title="Card terminal for this tablet: tap to change">
                <i class="bi bi-credit-card-2-front"></i>
                <span class="pos-term-chip-label">Card terminal</span>
                <span class="pos-term-dot" id="posTermChipDot"></span>
                <b class="pos-term-chip-name" id="posTermChipName"></b>
                <i class="bi bi-chevron-down pos-term-chip-caret"></i>
            </button>
            <div class="dropdown">
                <button class="pos-nav-tool pos-user-btn dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" title="Account">
                    <span class="pos-avatar" aria-hidden="true">{{ collect(preg_split('/\s+/', trim(auth()->user()->name)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('') }}</span>
                    <span class="pos-user-text">
                        <span class="pos-user-name">{{ auth()->user()->name }}</span>
                        @if(auth()->user()->role)<span class="pos-user-role">{{ auth()->user()->role }}</span>@endif
                    </span>
                    <i class="bi bi-chevron-down pos-user-caret" aria-hidden="true"></i>
                </button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li><h6 class="dropdown-header">{{ auth()->user()->name }}</h6></li>
                    @if($switchableEvents->count())
                    <li><h6 class="dropdown-header pos-menu-section">Current event</h6></li>
                    <li><span class="dropdown-item-text pos-menu-current"><i class="bi bi-check2"></i>{{ $event->event_name }}</span></li>
                    <li><h6 class="dropdown-header pos-menu-section">Switch to</h6></li>
                    @foreach($switchableEvents as $switchEvent)
                    <li><a class="dropdown-item" href="{{ route('admin.events.pos', $switchEvent->event_id) }}"><i class="bi bi-arrow-left-right"></i>{{ $switchEvent->event_name }}</a></li>
                    @endforeach
                    <li><hr class="dropdown-divider"></li>
                    @endif
                    {{-- Phones: the rail is a two-tab strip there, so Till and Terminal live here. --}}
                    @if($canSettleCash)
                    <li class="pos-phone-only"><a class="dropdown-item" href="#" data-view="till"><i class="bi bi-cash-stack"></i>Settle till</a></li>
                    @elseif($posHistoryDays)
                    <li class="pos-phone-only"><a class="dropdown-item" href="#" data-view="till"><i class="bi bi-receipt"></i>Transactions</a></li>
                    @endif
                    <li class="pos-phone-only"><a class="dropdown-item" href="#" data-view="terminal" id="posEftSettingsMenuItem"><i class="bi bi-credit-card-2-front"></i>Terminal settings</a></li>
                    <li class="pos-phone-only"><hr class="dropdown-divider"></li>
                    {{-- Only inside the SSVK Counter Android app (window.SsvkNative): its own
                         server / printer settings. --}}
                    <li id="posAppSettingsItem" hidden><a class="dropdown-item" href="#" id="posAppSettingsLink"><i class="bi bi-tablet"></i>App settings</a></li>
                    {{-- Reloads the counter if something looks stuck (handy in the app, which has no address bar). --}}
                    <li><a class="dropdown-item" href="#" onclick="event.preventDefault(); window.location.reload();"><i class="bi bi-arrow-clockwise"></i>Reload page</a></li>
                    @if(\App\Services\EventTicketAccess::enabledFor($event) && \App\Services\EventTicketAccess::canSell($event, auth()->user()))
                    <li><a class="dropdown-item" href="{{ route('admin.events.tickets.counter', $event->slug ?? $event->event_id) }}"><i class="bi bi-ticket-perforated"></i>Sell tickets</a></li>
                    <li><a class="dropdown-item" href="{{ route('admin.events.tickets.counter', $event->slug ?? $event->event_id) }}?view=checkin"><i class="bi bi-qr-code-scan"></i>Ticket check-in</a></li>
                    @endif
                    @if($canReturnToConsole)
                    <li><a class="dropdown-item" href="{{ route('admin.events.portal', $event->slug ?? $event->event_id) }}"><i class="bi bi-speedometer2"></i>Event portal</a></li>
                    @endif
                    @if($canManagePosPin)
                    <li><a class="dropdown-item" href="{{ route('pos.pin.edit') }}"><i class="bi bi-grid-3x3-gap-fill"></i>Manage POS PIN</a></li>
                    @endif
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item" href="{{ route('logout', ['from' => 'pos']) }}"><i class="bi bi-box-arrow-right"></i>Logout</a></li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="pos-shell">
    {{-- New donation | Pending — the counter's two jobs, as a rail down the left
         (a tab strip under the bar on phones). --}}
    <nav class="pos-rail" role="tablist" aria-label="Counter views">
        <div class="pos-rail-logo" aria-hidden="true"><img src="{{ $temple['admin_logo_icon'] ?? $temple['logo'] ?? '' }}" alt=""></div>
        <button type="button" class="pos-rail-btn active" role="tab" aria-selected="true" data-view="entry" id="posTabEntry" title="{{ $editDonation ? 'Complete payment' : 'New donation' }}">
            <i class="bi {{ $editDonation ? 'bi-arrow-repeat' : 'bi-plus-circle' }}"></i><span>{{ $editDonation ? 'Payment' : 'New' }}</span>
        </button>
        @if($canEditCurrentTransactions)
        <button type="button" class="pos-rail-btn" role="tab" aria-selected="false" data-view="pending" id="posPendingPaymentsBtn" title="Pending payments">
            <i class="bi bi-clock-history"></i><span>Pending</span><span class="pos-nav-badge" id="posPendingCount"></span>
        </button>
        @endif
        {{-- Counter tools at the foot of the rail: counting the till, and the card terminal
             with a live ready / not-set-up dot. Always visible, paired or not — the one way
             into terminal pairing a counter user can always reach (see EftTerminalAccess). --}}
        @if(\App\Services\EventTicketAccess::enabledFor($event) && \App\Services\EventTicketAccess::canSell($event, auth()->user()))
        <a class="pos-rail-btn" href="{{ route('admin.events.tickets.counter', $event->slug ?? $event->event_id) }}" title="Event tickets"><i class="bi bi-ticket-perforated"></i><span>Tickets</span></a>
        @endif
        <div class="pos-rail-tools">
            @if($canSettleCash)
            <button type="button" class="pos-rail-btn" data-view="till" id="posSettleTillMenuBtn" title="Settle Till">
                <i class="bi bi-cash-stack"></i><span>Till</span>
            </button>
            @elseif($posHistoryDays)
            {{-- Counter staff never settle the till: they get a read-only list of the last N days instead. --}}
            <button type="button" class="pos-rail-btn" data-view="till" id="posTransactionsBtn" title="Transactions">
                <i class="bi bi-receipt"></i><span>Recent</span>
            </button>
            @endif
            <button type="button" class="pos-rail-btn pos-rail-terminal" data-view="terminal" id="posEftSettingsTopbarBtn" title="EFT Terminal Settings">
                <span class="pos-rail-terminal-icon"><i class="bi bi-credit-card-2-front"></i><span class="pos-rail-dot" aria-hidden="true"></span></span>
                <span>Terminal</span>
                <small class="pos-rail-terminal-name" id="posRailTerminalName"></small>
            </button>
            <button type="button" class="pos-rail-collapse" id="posRailToggle" aria-pressed="false" title="Collapse sidebar">
                <i class="bi bi-chevron-double-left"></i><span>Collapse</span>
            </button>
        </div>
    </nav>
    <script>
        // Touch tablets (no mouse) get their own layout tweaks: body.pos-touch.
        if (window.matchMedia && window.matchMedia('(pointer: coarse)').matches) { document.body.classList.add('pos-touch'); }
        // SSVK Counter app: show "App settings" in the user menu.
        (function () {
            var item = document.getElementById('posAppSettingsItem');
            var link = document.getElementById('posAppSettingsLink');
            if (item && link && window.SsvkNative && typeof window.SsvkNative.openSettings === 'function') {
                item.hidden = false;
                link.addEventListener('click', function (e) { e.preventDefault(); window.SsvkNative.openSettings(); });
            }
        })();
        // Narrow (icons-only) sidebar, remembered on this device. Applied straight away so
        // the page never flashes the wide sidebar first.
        (function () {
            var KEY = 'posRailCollapsed';
            var btn = document.getElementById('posRailToggle');
            function apply(on) {
                document.body.classList.toggle('pos-rail-collapsed', on);
                btn.setAttribute('aria-pressed', on ? 'true' : 'false');
                btn.title = on ? 'Expand sidebar' : 'Collapse sidebar';
            }
            // Expanded is the default; it's slim only where someone chose Collapse on this device.
            var saved = false;
            try { saved = localStorage.getItem(KEY) === '1'; } catch (e) {}
            apply(saved);
            btn.addEventListener('click', function () {
                var on = !document.body.classList.contains('pos-rail-collapsed');
                apply(on);
                try { localStorage.setItem(KEY, on ? '1' : '0'); } catch (e) {}
            });
        })();
    </script>
    <div class="pos-main">
        <div id="posEntryView">
        @if($editDonation)
        <div class="pos-edit-banner" id="posEditBanner">
            <i class="bi bi-arrow-repeat"></i>
            <span>Completing a pending transaction</span>
            {{-- Partial Pledge Payments: Pledged/Paid/Outstanding so staff see at a glance how
                 much of this pledge is still owed — same figures as the portal's Pledge Summary. --}}
            <span class="pos-edit-banner-figures">
                <span>Pledged <b>{{ $temple['currency'] ?? '' }} {{ number_format($editDonation->amount, 2) }}</b></span>
                <span>Paid <b>{{ $temple['currency'] ?? '' }} {{ number_format($editDonation->total_paid, 2) }}</b></span>
                <span>Outstanding <b>{{ $temple['currency'] ?? '' }} {{ number_format($editDonation->outstanding_balance, 2) }}</b></span>
            </span>
            {{-- IS_EDITING is set from the server-rendered $editDonation, not from form state —
                 this is the way back to a plain new entry. --}}
            <a href="{{ route('admin.events.pos', $event->event_id) }}" title="Cancel completing this transaction and start a new entry"><i class="bi bi-x-lg"></i>Close &amp; New Entry</a>
        </div>
        @endif
        <div class="pos-grid">
            <div class="pos-col-left">
                <div class="pos-page-head">
                    <h2 id="posPageTitle">{{ $editDonation ? 'Complete payment' : 'New donation' }}</h2>
                    <button type="button" class="pos-page-clear" id="posClearBtn" title="Clear form"><i class="bi bi-arrow-counterclockwise"></i><span>Clear</span></button>
                </div>
                <div class="pos-card pos-entry-card">
                <section class="pos-section" aria-label="Donor details">
                    <div class="pos-card-title">
                        <span class="pos-card-title-text">Donor details</span>
                        <span class="pos-card-title-actions">
                            <label class="pos-anon-check pos-switch">
                                <span>Anonymous</span>
                                <input type="checkbox" id="posAnonymous" role="switch">
                            </label>
                        </span>
                    </div>
                    <div class="pos-card-subtitle">Who this donation is being recorded for</div>
                    <div class="pos-row">
                        <div class="pos-field-box">
                            <i class="bi bi-person pos-field-icon"></i>
                            <div class="pos-field-stack">
                                <span class="pos-field-inline-label">Full Name *</span>
                                <input type="text" id="posGuestName" placeholder="Enter full name" autocomplete="off" class="pos-field-inline-input">
                            </div>
                        </div>
                    </div>
                    <div class="pos-row two-col">
                        <div class="pos-field-box">
                            <i class="bi bi-envelope pos-field-icon"></i>
                            <div class="pos-field-stack">
                                <span class="pos-field-inline-label">Email{{ $event->require_donor_email ? ' *' : ' (optional)' }}</span>
                                <input type="email" id="posGuestEmail" placeholder="example@email.com" autocomplete="off" class="pos-field-inline-input">
                            </div>
                        </div>
                        <div class="pos-field-box">
                            <i class="bi bi-telephone pos-field-icon"></i>
                            <div class="pos-field-stack">
                                <span class="pos-field-inline-label">Mobile{{ $event->require_donor_mobile ? ' *' : ' (optional)' }}</span>
                                <input type="text" id="posGuestMobile" placeholder="04XX XXX XXX" autocomplete="off" class="pos-field-inline-input">
                            </div>
                        </div>
                    </div>

                    {{-- Anonymous-donor flow: ask first whether the donor is fine with the temple
                         keeping their real details privately for records/receipt — if so, the
                         name/email above are still filled in normally and this box is just
                         ticked. Only when the donor won't share anything at all does the
                         "doesn't want to share any details" button below replace those fields
                         with the fixed "The well wisher" / admin@hasq.org placeholders. --}}
                    <div class="pos-anon-row">
                        <button type="button" id="posAnonNoDetailsBtn" class="pos-anon-nodetails-btn" hidden>
                            <i class="bi bi-incognito me-1"></i>Doesn't want to share any details
                        </button>
                        <div id="posAnonNote" class="pos-anon-note" hidden>
                            <i class="bi bi-info-circle-fill me-1"></i>Recorded as <b>"The well wisher"</b> &mdash; no personal receipt email will be sent.
                            <a href="#" id="posAnonUndoBtn">Undo</a>
                        </div>
                    </div>
                </section>
                <div class="pos-pay-row">
                <section class="pos-section" aria-label="Donation amount">
                    <div class="pos-card-header-row">
                        <div>
                            <div class="pos-card-title"><span class="pos-card-title-text">Donation amount</span></div>
                            <div class="pos-card-subtitle">Select an amount or enter a custom amount</div>
                        </div>
                        <div class="pos-tier-pills-row" id="posTierPills"></div>
                    </div>
                    <div id="posTiersWrap" style="display:none;">
                        <div id="posTiers"></div>
                        <div class="pos-tier-total-row"><span>Total</span><span id="posTierTotal">{{ $temple['currency'] ?? '' }} 0.00</span></div>
                    </div>
                    <div id="posSimpleAmountWrap">
                        <div class="pos-quick-amounts" id="posQuickAmounts"></div>
                        <div class="pos-amount-input-wrap">
                            <span class="pos-amount-prefix">{{ $temple['currency'] ?? '$' }}</span>
                            <div class="pos-amount-input-stack">
                                <span class="pos-amount-hint">Any amount</span>
                                <input type="text" inputmode="decimal" id="posAmount" placeholder="Enter amount">
                            </div>
                        </div>
                    </div>
                    {{-- Partial Pledge Payments at creation: a separate, optional total pledged —
                         only shown for a method that confirms money on the spot (Bank Transfer
                         stays a plain Pending claim for its own full amount, never a partial
                         pledge — see methodIsImmediate()/updatePosPledgeVisibility() below).
                         Mirrors the Amount field live until the operator types their own value,
                         so leaving it alone always means "pledge total = amount paid now". --}}
                    <div id="posPledgeAmountWrap" class="pos-pledge-amount-wrap" hidden>
                        <label class="pos-pledge-amount-label" for="posPledgeAmount">
                            <span class="pos-pledge-amount-title"><i class="bi bi-journal-bookmark"></i>Total pledged</span>
                            <span class="pos-pledge-amount-hint">Optional · only if they promise more than today's payment</span>
                        </label>
                        <div class="pos-amount-input-wrap pos-pledge-input-wrap">
                            <span class="pos-amount-prefix">{{ $temple['currency'] ?? '$' }}</span>
                            <input type="text" inputmode="decimal" id="posPledgeAmount" placeholder="Same as amount">
                        </div>
                    </div>
                </section>
                {{-- Payment method sits beside the amount, so the entry reads donor → amount
                     and method → confirm on the right. --}}
                <section class="pos-section pos-method-section pos-method-card" aria-label="Payment method">
                    <div class="pos-card-title"><span class="pos-card-title-text">Payment method</span></div>
                    <div class="pos-method-container"><div class="pos-method-row" id="posMethodRow"></div></div>
                    {{-- What the chosen method will do — filled in by updatePosSummary(). --}}
                    <div class="pos-method-note" id="posMethodNote" hidden>
                        <i class="bi bi-hourglass-split" id="posMethodNoteIcon"></i>
                        <div><strong id="posMethodNoteTitle"></strong><span id="posMethodNoteText"></span></div>
                    </div>
                </section>
                </div>
                <section class="pos-section pos-note-section" aria-label="Details">
                    <button type="button" class="pos-note-toggle" id="posNoteToggle" aria-expanded="false" aria-controls="posDetails">
                        <i class="bi bi-chat-left-text"></i><span>Add a note</span><i class="bi bi-plus-lg pos-note-plus"></i>
                    </button>
                    <textarea class="pos-input pos-textarea" id="posDetails" rows="2" placeholder="e.g. In memory of..., family name, special request..."></textarea>
                </section>
                </div>
            </div>

            <div class="pos-side">
                <div class="pos-summary-card">
                    <div class="pos-summary-label">Donation summary</div>
                    <div class="pos-summary-total-center">
                        <span class="pos-summary-total-value" id="posSummaryTotal">$0.00 <small>{{ $temple['currency'] ?? '' }}</small></span>
                    </div>
                    <dl class="pos-summary-rows">
                        <dt>Donor</dt><dd id="posSummaryName">Not entered yet</dd>
                        <dt>Category</dt><dd id="posSummaryCategory">General donation</dd>
                        <dt>Payment</dt><dd id="posSummaryMethod">&mdash;</dd>
                        <dt class="pos-summary-terminal" hidden>Terminal</dt>
                        <dd class="pos-summary-terminal" hidden>
                            <span class="pos-term-current"><span class="pos-term-dot" id="posSummaryTerminalDot"></span><span class="pos-term-names"><b id="posSummaryTerminal"></b><small class="pos-term-tid" id="posSummaryTerminalTid" hidden></small></span></span>
                            <button type="button" class="pos-term-change" id="posTerminalChangeBtn">Change</button>
                        </dd>
                        <dt class="pos-summary-pledge" hidden>Pledged</dt><dd class="pos-summary-pledge" id="posSummaryPledge" hidden></dd>
                    </dl>
                </div>

                <div class="pos-actions-row">
                    <button type="button" class="pos-save-btn" id="posSaveBtn"><i class="bi bi-check-circle-fill"></i><span>Save donation</span></button>
                </div>
            </div>
        </div>
        </div>

        {{-- Pending — guest donations still waiting on payment (bank transfers not yet
             confirmed, pledges, part-paid pledges). Fetched fresh from
             PosDonationController::pendingPayments() whenever the tab opens; tapping a row
             opens it in New entry (?edit_id=) to take the payment. --}}
        @if($canEditCurrentTransactions)
        <div class="pos-pending-view" id="posPendingView" hidden>
            <div class="pos-panel">
                <div class="pos-panel-head">
                    <div class="pos-pending-title">
                        <h2>Pending payments</h2>
                        <p>Tap a donor to take their payment.@if($posHistoryDays) <span class="pos-pending-window">Showing all public-page pledges, and counter pledges from the last {{ $posHistoryDays }} {{ $posHistoryDays === 1 ? 'day' : 'days' }}.</span>@endif</p>
                    </div>
                    <div class="pos-pending-stats" id="posPendingStats" hidden>
                        <div><span>Waiting</span><strong id="posPendingStatCount">0</strong></div>
                        <div><span>Still owed</span><strong id="posPendingStatOwed">{{ $temple['currency'] ?? '' }} 0.00</strong></div>
                    </div>
                </div>
                <div class="pos-pending-toolbar">
                    <div class="pos-pending-chips" id="posPendingChips" role="tablist" aria-label="Show pending payments from">
                        <button type="button" class="pos-chip" data-kind="this-week">This week <b></b></button>
                        <button type="button" class="pos-chip" data-kind="last-week">Last week <b></b></button>
                        <button type="button" class="pos-chip active" data-kind="all">All <b></b></button>
                    </div>
                    <div class="pos-panel-tools">
                        <div class="pos-search">
                            <i class="bi bi-search"></i>
                            <input type="text" id="pendingTransactionsInput" placeholder="Search name, mobile or email" autocomplete="off" aria-label="Search pending transactions">
                        </div>
                        <button type="button" class="pos-icon-btn" id="posPendingRefreshBtn" title="Refresh" aria-label="Refresh"><i class="bi bi-arrow-clockwise"></i></button>
                    </div>
                </div>
                <div id="pendingTransactionsResults"><div class="find-devotee-loading">Loading…</div></div>
            </div>
        </div>
        @endif

        {{-- Settle Till — a full replacement view (swapped in by the Account menu's "Settle
             Till" item below) instead of the old popup, matching Ticket POS's own Till view.
             Re-fetched fresh every time it's opened (see the script near the bottom of this
             file) so it never shows a stale snapshot from page load. --}}
        @if($canSettleCash)
        <div class="pos-settle-view" id="posSettleTillView">
            <div class="pos-view-header">
                <div class="pos-view-title"><h2>Settle till</h2><p>Count the cash drawer and close the current period.</p></div>
                <button type="button" class="pos-view-back-btn" id="posSettleTillBackBtn"><i class="bi bi-arrow-left"></i>Back to new entry</button>
            </div>
            <div id="posSettleTillBody">
                @include('admin.partials.cash-settlement-pane', ['context' => 'pos', 'scope' => 'event', 'eventId' => $event->event_id, 'cashPreview' => $cashPreview, 'cashBankings' => $cashBankings, 'cashSettlements' => $cashSettlements, 'canViewCashHistory' => $canViewCashHistory, 'currentTransactions' => $currentTransactions, 'lastSettlementDate' => $lastSettlementDate, 'canEditCurrentTransactions' => $canEditCurrentTransactions, 'temple' => $temple])
            </div>
        </div>
        @elseif($posHistoryDays)
        <div class="pos-settle-view pos-recent-view" id="posSettleTillView">
            <div id="posRecentBody">
                @include('admin.partials.pos-recent-transactions', ['rows' => $recentTransactions, 'days' => $posHistoryDays, 'currency' => $temple['currency'] ?? 'AUD', 'editBase' => route('admin.events.pos', $event->event_id)])
            </div>
        </div>
        @endif

        {{-- Card terminal — the EFT Terminal Settings page shown as a page of the counter
             (same embedded page the old popup used), opened from the sidebar like Pending. --}}
        <div class="pos-terminal-view" id="posTerminalView" hidden>
            <div class="pos-view-header">
                <div class="pos-view-title"><h2>Card terminal</h2><p>Pair, rename or choose the default EFT terminal for this counter.</p></div>
                <button type="button" class="pos-view-back-btn" data-view="entry"><i class="bi bi-arrow-left"></i>Back to new entry</button>
            </div>
            <iframe id="posTerminalFrame" class="pos-terminal-frame" src="about:blank" title="EFT Terminal Settings"></iframe>
        </div>
    </div>
    </div>

    {{-- Phones: the total and a way to the checkout stay in reach while filling the form
         (hidden whenever the checkout column itself is on screen). --}}
    <div class="pos-mobile-bar" id="posMobileBar" hidden>
        <div class="pos-mobile-bar-total"><strong id="posMobileTotal">{{ $temple['currency'] ?? '' }} 0.00</strong><span id="posMobileMethod"></span></div>
        <button type="button" id="posMobileCheckoutBtn">Checkout<i class="bi bi-arrow-down-short"></i></button>
    </div>

    <footer class="pos-footer-bar">
        <div class="pos-footer">
            <div class="pos-footer-powered">
                <div class="pos-footer-powered-top">
                    <span class="version">Powered by</span>
                    <img src="{{ asset('images/SievesPos_simple_logo.png') }}" alt="SievesPOS">
                    <strong>v{{ config('sievespos.version') }}</strong>
                </div>
                <div class="pos-footer-powered-sub">sievesvision.com</div>
            </div>
            <div class="pos-footer-right">
                <div class="pos-footer-date" id="posFooterDate"></div>
                <div class="pos-footer-time" id="posFooterTime"></div>
            </div>
        </div>
    </footer>

    {{-- Card terminal chooser: which paired terminal this tablet charges on (saved on the device). --}}
    <div class="modal fade" id="posTerminalModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content pos-term-modal">
                <div class="modal-header">
                    <div>
                        <h5 class="modal-title">Card terminal for this tablet</h5>
                        <p>Card payments on this tablet are charged on the terminal you choose. It's remembered on this tablet.</p>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="pos-term-list" id="posTerminalList" role="radiogroup" aria-label="Card terminals"></div>
                </div>
            </div>
        </div>
    </div>

    <div class="pos-toast" id="posToast"></div>

    <div class="pos-warning-overlay" id="posWarningOverlay">
        <div class="pos-warning-popup">
            <div class="pos-warning-icon"><i class="bi bi-exclamation-triangle-fill"></i></div>
            <div class="pos-warning-body">
                <div class="pos-warning-message" id="posWarningMessage"></div>
                <button type="button" class="pos-warning-ok-btn" id="posWarningOkBtn">OK</button>
            </div>
        </div>
    </div>


    <div class="pos-confirm-overlay" id="posConfirmOverlay">
        <div class="pos-confirm-popup" role="dialog" aria-modal="true" aria-labelledby="posConfirmTitle">
            <div class="pos-confirm-header">
                <i class="bi bi-heart-fill pos-confirm-header-icon"></i>
                <span class="pos-confirm-header-divider"></span>
                <span class="pos-confirm-header-title" id="posConfirmTitle">DONATION RECORDED</span>
            </div>
            <div class="pos-confirm-body">
                <div class="pos-confirm-icon-wrap">
                    <span class="pos-confirm-icon-halo"></span>
                    <span class="pos-confirm-accent accent-tl"></span>
                    <span class="pos-confirm-accent accent-tr"></span>
                    <span class="pos-confirm-accent accent-bl"></span>
                    <span class="pos-confirm-accent accent-br"></span>
                    <span class="pos-confirm-icon-circle"><i class="bi bi-check-lg"></i></span>
                </div>
                <div class="pos-confirm-message" id="posConfirmMessage"></div>
                <button type="button" class="pos-confirm-ok-btn" id="posConfirmOkBtn"><i class="bi bi-check-lg"></i>OK</button>
            </div>
        </div>
    </div>

    <!-- Shown only if a previous EFT Terminal attempt was left unresolved by a refresh/
         crash — see the DOMContentLoaded handler and startOrResumeEftPurchase() below.
         Hidden by default; never auto-triggers a new charge on its own. -->
    <div id="eftResumeBanner" style="display:none; position:fixed; top:0; left:0; right:0; z-index:2000; background:#7a1f1f; color:#fff; padding:12px 18px; align-items:center; gap:14px; flex-wrap:wrap; justify-content:center;">
        <span id="eftResumeBannerText"></span>
        <button type="button" id="eftResumeBannerBtn" style="background:#fff; color:#7a1f1f; border:none; border-radius:8px; padding:6px 16px; font-weight:700;">Resume Checking</button>
        <button type="button" id="eftResumeBannerDismissBtn" style="background:transparent; color:#fff; border:1px solid #fff; border-radius:8px; padding:6px 16px;">Dismiss</button>
    </div>

    <div class="eft-modal-overlay" id="eftModalOverlay">
        <div class="eft-modal" role="dialog" aria-modal="true" aria-labelledby="eftModalHeaderTitle">
            <div class="eft-modal-header" id="eftModalHeaderTitle">
                <i class="bi bi-credit-card-2-front-fill me-2 eft-modal-header-icon-default"></i>
                <i class="bi bi-credit-card-2-front-fill me-2 eft-modal-header-icon-error"></i>
                <span class="eft-modal-header-title-default">Card Payment</span>
                <span class="eft-modal-header-title-error" id="eftModalHeaderTitleError">Payment Declined</span>
            </div>
            <div class="eft-modal-body">
                <div class="eft-modal-amount" id="eftModalAmount">{{ $temple['currency'] ?? '' }} 0.00</div>
                <div class="eft-modal-status-box pending" id="eftModalStatusBox">
                    <div class="eft-modal-payment-anim">
                        <i class="bi bi-credit-card-2-front-fill"></i>
                        <div class="eft-modal-payment-anim-dots">
                            <span class="eft-modal-payment-anim-dot"></span>
                            <span class="eft-modal-payment-anim-dot"></span>
                            <span class="eft-modal-payment-anim-dot"></span>
                        </div>
                    </div>
                    <i class="bi bi-check-circle-fill eft-modal-status-icon icon-success"></i>
                    <i class="bi bi-x-circle-fill eft-modal-status-icon icon-error"></i>
                    <span class="eft-modal-status-divider"></span>
                    <div class="eft-modal-status-text">
                        <span class="eft-modal-status-line" id="eftModalStatusLine1">Starting…</span>
                        <span class="eft-modal-status-line" id="eftModalStatusLine2"></span>
                    </div>
                </div>
                <p class="eft-modal-decline-hint">Please check your card details and try again, or use a different payment method.</p>
                <div class="eft-modal-keys" id="eftModalKeys">
                    <button type="button" class="eft-modal-key-btn key-yes" data-key="yes" id="eftModalKeyYes">Yes</button>
                    <button type="button" class="eft-modal-key-btn key-ok" data-key="ok" id="eftModalKeyOk">OK</button>
                    <button type="button" class="eft-modal-key-btn key-no" data-key="no" id="eftModalKeyNo">No</button>
                    <button type="button" class="eft-modal-key-btn key-authorise" data-key="authorise" id="eftModalKeyAuthorise">Authorise</button>
                </div>
                <!-- CBA Smart Terminal (mx51 SCI) — dynamic Action Framework elements for
                     whichever step the terminal is currently on (text/button/input/image). -->
                <div id="eftModalActionFramework" hidden></div>
                <div class="eft-modal-override" id="eftModalOverride" hidden>
                    <div id="eftModalOverrideQuestion">
                        <div class="eft-modal-override-icon"><i class="bi bi-exclamation-lg"></i></div>
                        <div class="eft-modal-override-title">Unknown transaction status</div>
                        <p class="eft-modal-override-subtitle">Was the transaction successful on the Eftpos terminal?</p>
                        <div class="eft-modal-override-actions">
                            <button type="button" class="eft-override-btn eft-override-yes" id="eftModalOverrideYes">Yes</button>
                            <button type="button" class="eft-override-btn eft-override-no" id="eftModalOverrideNo">No</button>
                        </div>
                    </div>
                    {{-- Replaces the question above the instant Yes/No is tapped — disabling the
                         buttons alone gave no visible sign the tap had registered. --}}
                    <p class="eft-modal-override-saving" id="eftModalOverrideSaving" hidden>Recording the transaction…</p>
                    {{-- Kept in the DOM (JS still references it) but not part of this simplified
                         prompt — a forced Yes/No decision, not an option to keep deferring it. --}}
                    <button type="button" class="eft-modal-cancel-btn" id="eftModalOverrideKeepWaiting" hidden>Keep Waiting</button>
                </div>
                <button type="button" class="eft-modal-cancel-btn" id="eftModalCancelBtn">Cancel Payment</button>
                {{-- Tiny caption, not a second line inside the status box above — a plain "still
                     watching" indicator, not something that reads as part of the terminal's own
                     message. --}}
                <p class="eft-modal-countdown" id="eftModalCountdown"></p>
            </div>
        </div>
    </div>

    <script src="{{ asset('vendor/bootstrap/js/bootstrap.bundle.min.js') }}"></script>
    {{-- ?v= busts the browser's (and any CDN's) 7-day Cache-Control on this static file --
         otherwise a fix shipped here never reaches an already-open POS tab or a browser
         that cached the old copy days ago, since nothing about the <script> tag itself
         changes between deploys. --}}
    <script src="{{ asset('js/sci-action-framework.js') }}?v={{ @filemtime(public_path('js/sci-action-framework.js')) }}"></script>
    <script src="{{ asset('js/print-agent.js') }}?v={{ @filemtime(public_path('js/print-agent.js')) }}"></script>
    @php
        // Built as a plain variable rather than inline inside @json() below — a multi-line
        // array literal with nested ['key'] array-access syntax inside @json(...)'s argument
        // tripped up Blade's own bracket-balance check ("Unclosed '[' ... does not match
        // ')'"), the same way every other @json() call on this page only ever takes a
        // simple variable or function call, never an inline expression like this.
        $pendingEftRecoveryForJs = $pendingEftRecovery ? [
            'sessionId' => $pendingEftRecovery->linkly_session_id,
            'clientRef' => $pendingEftRecovery->client_ref,
            'amount' => (float) $pendingEftRecovery->amount,
            'name' => $pendingEftRecovery->meta['donor_name'] ?? 'Guest',
            'email' => $pendingEftRecovery->meta['email'] ?? '',
            'mobile' => $pendingEftRecovery->meta['mobile'] ?? '',
            'purpose' => ($pendingEftRecovery->meta['purpose'] ?? '') ?: 'Event Donation',
            'purposeDetails' => $pendingEftRecovery->meta['purpose_details'] ?? '',
        ] : null;
    @endphp
    <script>
        // A session that expires while this POS page is left open only ever surfaces to a
        // background fetch() (the various polling/save calls below) as a plain 401 JSON body
        // — Laravel's default unauthenticated() handler never redirects a request that
        // expects JSON. Reloading the page turns that into a normal full-page navigation,
        // which (now unauthenticated) is what actually triggers the server-side redirect to
        // the POS login screen — see Authenticate::redirectUsing() in AppServiceProvider.
        (function () {
            const nativeFetch = window.fetch;
            window.fetch = function () {
                return nativeFetch.apply(this, arguments).then(function (res) {
                    if (res.status === 401) { window.location.reload(); }
                    return res;
                });
            };
        })();

        const EVENT_OPTIONS = @json($eventOptionsForJs);
        const ENABLED_PAYMENT_METHODS = @json($effectivePaymentMethods);
        const CSRF_TOKEN = @json(csrf_token());
        const STORE_GUEST_URL = @json(route('admin.events.portal.storeGuest', $event->event_id));
        // Non-null only when reached via the Current Period Transactions pane's own
        // pending-donation link (?edit_id=) — see PosDonationController::show()'s own
        // server-side re-verification of this before it's ever trusted here.
        const EDIT_DONATION = @json($editDonation);
        const IS_EDITING = !!EDIT_DONATION;
        // Mutable tracking of "the donation this NEXT save should complete", separate from
        // the IS_EDITING/EDIT_DONATION consts above (which only ever reflect what the page
        // loaded with). Every save site below reads THIS, not the consts, and resetPosForm()
        // clears it — without that, completing one pending transaction via EFT Terminal and
        // then taking a fresh walk-up donor's payment on the SAME page (no reload in
        // between, since an EFT approval only calls resetPosForm(), never reloads) kept
        // tagging every subsequent payment with the FIRST donation's id, silently
        // overwriting that same row donation after donation instead of creating new ones.
        let currentEditDonationId = EDIT_DONATION ? EDIT_DONATION.id : null;
        // Partial Pledge Payments: completing a Pending/Pledge/Partially Paid donation from
        // the POS always records a NEW payment event (via DonationPaymentService) rather
        // than overwriting the donation row — distinct from admin.donations.updateGuest,
        // which is the admin's own manual field-correction form.
        const COMPLETE_PAYMENT_URL = @json($editDonation ? route('admin.donations.completeGuestPayment', $editDonation->id) : null);
        const EFT_CHARGE_START_URL = @json(route('admin.eft.charge.start'));
        const EFT_CHARGE_STATUS_URL_BASE = @json(url('/admin/eft/charge/status'));
        const EFT_CHARGE_CANCEL_URL_BASE = @json(url('/admin/eft/charge/cancel'));
        const EFT_CHARGE_SENDKEY_URL_BASE = @json(url('/admin/eft/charge/sendkey'));
        const EVENT_ID = {{ $event->event_id }};
        const QUICK_AMOUNTS = [51, 101, 201, 501, 1001];
        const REQUIRE_EMAIL = @json((bool) $event->require_donor_email);
        const REQUIRE_MOBILE = @json((bool) $event->require_donor_mobile);
        const CURRENCY_CODE = @json($temple['currency'] ?? '');
        // Admin-configurable (EFT Terminal Settings) — see App\Services\EftTransactionLimits.
        // Only applies to the EFT Terminal method; cash/bank/etc. still just need > 0.
        const EFT_MINIMUM_AMOUNT = @json($eftMinimumAmount);
        // Server-authoritative Power Fail recovery data (see PosDonationController::show())
        // — survives the browser tab itself being gone, unlike sessionStorage below.
        const PENDING_EFT_RECOVERY = @json($pendingEftRecoveryForJs);
        // Paired-only snapshot taken at page load (see PosDonationController::show()) — the
        // Card method always just resolves to whichever one of these is flagged default.
        const EFT_TERMINALS = @json($eftTerminalsForJs);
        const CBA_SCI_CHARGE_START_URL = @json(route('admin.cba-sci.charge.start'));
        const CBA_SCI_CHARGE_STATUS_URL_BASE = @json(url('/admin/cba-sci/charge/status'));
        const CBA_SCI_CHARGE_ACTION_URL_BASE = @json(url('/admin/cba-sci/charge/action'));
        const CBA_SCI_CHARGE_CANCEL_URL_BASE = @json(url('/admin/cba-sci/charge/cancel'));
        const CBA_SCI_CHARGE_OVERRIDE_URL_BASE = @json(url('/admin/cba-sci/charge/override'));
        const THERMAL_PRINT_RECEIPT_URL = @json(route('admin.thermal-print.receipt'));

        // ---------- This station's EFT terminal ----------
        // Always whichever terminal the registry itself flags as default — no manual per-
        // browser override any more. With a station only ever having one terminal plugged in,
        // a picker just added a tap for no real choice; if the flagged-default one isn't paired,
        // fall back to any other paired terminal rather than refusing to work entirely.
        // Which card terminal this tablet charges on. A choice made here (Change) is saved on
        // this device and wins; otherwise the register's / operator's default from the server.
        const POS_TERMINAL_KEY = 'posEftTerminalId';
        function savedTerminalId() {
            try { return parseInt(localStorage.getItem(POS_TERMINAL_KEY), 10) || null; } catch (e) { return null; }
        }
        function defaultTerminal() {
            const sid = savedTerminalId();
            const saved = sid ? EFT_TERMINALS.find(function (t) { return t.id === sid && t.paired; }) : null;
            return saved
                || EFT_TERMINALS.find(function (t) { return t.is_default && t.paired; })
                || EFT_TERMINALS.find(function (t) { return t.paired; })
                || null;
        }
        function currentTerminalLabel() {
            const t = defaultTerminal();
            return t ? t.label : 'No terminal';
        }

        function escapeHtmlPos(str) {
            const div = document.createElement('div');
            div.textContent = str || '';
            return div.innerHTML;
        }

        // Amount fields use type="text" + inputmode="decimal" rather than type="number" —
        // a plain type="number" input silently reports an empty .value (not the text the
        // clerk can see on screen) whenever the browser's own numeric grammar rejects what
        // was typed, which is exactly what produced "Enter a valid amount" even though a
        // number was clearly entered. Sanitizing on input (digits + at most one decimal
        // point) keeps the same numeric-only behaviour without that failure mode.
        function sanitizeDecimalInput(el) {
            let v = el.value.replace(/[^0-9.]/g, '');
            const firstDot = v.indexOf('.');
            if (firstDot !== -1) {
                v = v.slice(0, firstDot + 1) + v.slice(firstDot + 1).replace(/\./g, '');
            }
            el.value = v;
        }
        function bindDecimalSanitizer(el) {
            el.addEventListener('input', function () { sanitizeDecimalInput(el); });
        }

        // Payment method — big buttons instead of a dropdown.
        const methodRow = document.getElementById('posMethodRow');
        let selectedMethod = null;
        // Internal method keys stay exactly as the event configured them (matched against the
        // backend and DB everywhere else on this page) — only the on-screen label changes.
        const methodLabels = { 'EFT Terminal': 'Card' };
        function methodLabel(m) { return methodLabels[m] || m; }
        // One short line under each tile's name.
        const methodHints = { 'EFT Terminal': 'Tap, insert or swipe', 'Bank Transfer': 'Confirmed later', Cash: 'Paid now', Cheque: 'Clears later', Stripe: 'Paid now', Pledge: 'Pay later' };
        const methodIcons = { Cash: 'bi-cash-coin', 'Bank Transfer': 'bi-bank2', Cheque: 'bi-postcard-fill', 'EFT Terminal': 'bi-credit-card-2-front-fill', Stripe: 'bi-credit-card-fill', Pledge: 'bi-journal-bookmark-fill' };
        // Pledge isn't a payment method at all — it records the whole amount entered as a
        // promise (payment_status=Pledge, no payment_method, no ledger row), to be paid off
        // later from the Pending Transactions popup. Always offered for a new donation,
        // never as the default, and hidden while completing an existing one (see
        // updatePosSummary()).
        const PLEDGE_METHOD = 'Pledge';
        // Fixed display order — Card, Bank Transfer, Cash, then anything else — rather than
        // whatever order the event's own configured method list happens to be in.
        const METHOD_DISPLAY_ORDER = ['EFT Terminal', 'Bank Transfer', 'Cash'];
        const posMethodListRaw = ENABLED_PAYMENT_METHODS.length ? ENABLED_PAYMENT_METHODS : ['Cash'];
        const posMethodList = posMethodListRaw.slice().sort(function (a, b) {
            const ia = METHOD_DISPLAY_ORDER.indexOf(a);
            const ib = METHOD_DISPLAY_ORDER.indexOf(b);
            return (ia === -1 ? METHOD_DISPLAY_ORDER.length : ia) - (ib === -1 ? METHOD_DISPLAY_ORDER.length : ib);
        });
        // Card is the fastest, most reconciliation-friendly method when it's on offer at all —
        // default to it rather than whichever method happens to sort first, so a clerk doesn't
        // have to remember to switch off Cash every single sale. But it's only genuinely "on
        // offer" if the registry's own default terminal is actually paired right now —
        // EFT_TERMINALS is paired-only on first load (see PosDonationController::show()).
        function eftTerminalAvailable() { return !!defaultTerminal(); }
        const posDefaultMethod = (posMethodList.includes('EFT Terminal') && eftTerminalAvailable())
            ? 'EFT Terminal'
            : posMethodList.find(function (m) { return m !== 'EFT Terminal' || eftTerminalAvailable(); }) || posMethodList[0];
        posMethodList.concat([PLEDGE_METHOD]).forEach(function (m) {
            const btn = document.createElement('button');
            btn.type = 'button';
            const disabled = m === 'EFT Terminal' && !eftTerminalAvailable();
            btn.className = 'pos-method-btn' + (m === posDefaultMethod ? ' active' : '') + (disabled ? ' disabled' : '') + (m === PLEDGE_METHOD ? ' pos-method-pledge' : '');
            btn.innerHTML = '<span class="pos-method-icon-badge"><i class="bi ' + (methodIcons[m] || 'bi-wallet2') + '"></i></span>'
                + '<span class="pos-method-text"><span class="pos-method-name">' + methodLabel(m) + '</span>'
                + '<span class="pos-method-sub">' + (disabled ? 'Offline' : (methodHints[m] || '')) + '</span></span>';
            btn.dataset.method = m;
            if (disabled) { btn.title = 'No card terminal is currently paired.'; }
            btn.addEventListener('click', function () {
                if (btn.classList.contains('disabled')) { return; }
                methodRow.querySelectorAll('.pos-method-btn').forEach(function (b) { b.classList.remove('active'); });
                btn.classList.add('active');
                selectedMethod = m;
                updatePosSummary();
            });
            methodRow.appendChild(btn);
            if (m === posDefaultMethod) { selectedMethod = m; }
        });

        // Always-visible entry point to terminal pairing/settings — works even with zero
        // terminals paired, unlike the Card method button itself (disabled with nothing to pair).
        const posEftSettingsTopbarBtn = document.getElementById('posEftSettingsTopbarBtn');
        function updateEftSettingsTopbarBtn() {
            if (!posEftSettingsTopbarBtn) { return; }
            const ready = eftTerminalAvailable();
            posEftSettingsTopbarBtn.classList.toggle('pos-topbar-btn-setup', !ready);
            const nameEl = document.getElementById('posRailTerminalName');
            if (nameEl) { nameEl.textContent = ready ? '' : 'Not set up'; }
            posEftSettingsTopbarBtn.title = ready ? ('Card terminal: ' + currentTerminalLabel()) : 'Card terminal not set up — tap to pair';
            // Top-bar chip: the terminal in use, by name, with its status.
            const chip = document.getElementById('posTermChip');
            const t = defaultTerminal();
            if (chip) {
                chip.hidden = !t || !ENABLED_PAYMENT_METHODS.includes('EFT Terminal');
                if (t) {
                    document.getElementById('posTermChipName').textContent = t.label;
                    document.getElementById('posTermChipDot').className = 'pos-term-dot is-' + (t.status || 'unknown');
                    chip.title = 'Card payments on this tablet go to ' + t.label + (EFT_TERMINALS.filter(function (x) { return x.paired; }).length > 1 ? ' (tap to change)' : '');
                }
            }
        }
        updateEftSettingsTopbarBtn();

        // Payment methods that confirm money on the spot ("PAY now") versus ones that only
        // record a claim to be verified later ("pledge") — drives both the summary card's
        // method line and the main action button's label/icon.
        function methodIsImmediate(m) {
            return m && m !== 'Bank Transfer' && m !== 'Cheque' && m !== PLEDGE_METHOD;
        }

        // Pledge tile only for a brand-new donation — completing an existing one is by
        // definition taking a payment. Falls back to the default method if it was selected.
        function syncPledgeTile() {
            const pledgeBtn = methodRow.querySelector('.pos-method-pledge');
            if (!pledgeBtn) { return; }
            pledgeBtn.hidden = !!currentEditDonationId;
            const visible = methodRow.querySelectorAll('.pos-method-btn:not([hidden])');
            methodRow.style.setProperty('--method-count', visible.length);
            // In the narrow 2-column layout a lone last tile spans both columns (CSS below).
            methodRow.querySelectorAll('.pos-method-btn').forEach(function (b) { b.classList.remove('pos-method-span'); });
            if (visible.length % 2 === 1) { visible[visible.length - 1].classList.add('pos-method-span'); }
            if (pledgeBtn.hidden && selectedMethod === PLEDGE_METHOD) {
                const fallback = methodRow.querySelector('.pos-method-btn[data-method="' + posDefaultMethod + '"]');
                methodRow.querySelectorAll('.pos-method-btn').forEach(function (b) { b.classList.remove('active'); });
                if (fallback) { fallback.classList.add('active'); }
                selectedMethod = posDefaultMethod;
            }
        }

        // Right-hand Donation Summary card + the main action button's label both track the
        // amount/name/method live, so the operator (and the donor watching the screen) always
        // see exactly what's about to be charged/recorded before pressing anything.
        // The box above the main button: what pressing it will actually do for the chosen method.
        function updateMethodNote() {
            const box = document.getElementById('posMethodNote');
            if (!box) { return; }
            let icon = 'bi-check-circle', title = '', text = '', tone = 'ok';
            if (selectedMethod === PLEDGE_METHOD) {
                icon = 'bi-journal-bookmark'; tone = 'info';
                title = 'Pledge — no payment taken';
                text = 'The full amount is recorded as promised. Take payments later from Pending.';
            } else if (selectedMethod === 'EFT Terminal') {
                icon = 'bi-credit-card-2-front';
                title = 'Card payment';
                text = 'Charged on the ' + currentTerminalLabel() + ' terminal.';
            } else if (selectedMethod === 'Bank Transfer') {
                icon = 'bi-hourglass-split'; tone = 'wait';
                title = 'Pending confirmation';
                text = 'Bank transfer requires verification.';
            } else if (selectedMethod === 'Cheque') {
                icon = 'bi-hourglass-split'; tone = 'wait';
                title = 'Pending confirmation';
                text = 'The cheque must clear before it counts as paid.';
            } else if (selectedMethod === 'Cash') {
                icon = 'bi-cash-coin';
                title = 'Paid now';
                text = 'Recorded as paid straight away. Place the cash in the till.';
            } else if (selectedMethod) {
                title = 'Paid now';
                text = 'Recorded as paid straight away.';
            }
            box.hidden = !title;
            box.dataset.tone = tone;
            document.getElementById('posMethodNoteIcon').className = 'bi ' + icon;
            document.getElementById('posMethodNoteTitle').textContent = title;
            document.getElementById('posMethodNoteText').textContent = text;
        }

        // Terminal row in the summary (Card only) and the chooser.
        const TERMINAL_STATUS_TEXT = { online: 'Ready', offline: 'Offline', unknown: 'Not checked yet' };
        function updateTerminalSummary() {
            const t = defaultTerminal();
            const show = selectedMethod === 'EFT Terminal' && !!t;
            document.querySelectorAll('.pos-summary-terminal').forEach(function (el) { el.hidden = !show; });
            if (!t) { return; }
            document.getElementById('posSummaryTerminal').textContent = t.label;
            const tidEl = document.getElementById('posSummaryTerminalTid');
            tidEl.textContent = t.tid ? 'Terminal ID ' + t.tid : '';
            tidEl.hidden = !t.tid;
            const dot = document.getElementById('posSummaryTerminalDot');
            dot.className = 'pos-term-dot is-' + (t.status || 'unknown');
            dot.title = TERMINAL_STATUS_TEXT[t.status] || '';
            const change = document.getElementById('posTerminalChangeBtn');
            if (change) { change.hidden = EFT_TERMINALS.filter(function (x) { return x.paired; }).length < 2; }
        }
        function openTerminalChooser() {
            const list = document.getElementById('posTerminalList');
            const current = defaultTerminal();
            list.innerHTML = '';
            EFT_TERMINALS.filter(function (t) { return t.paired; }).forEach(function (t) {
                const b = document.createElement('button');
                b.type = 'button';
                b.className = 'pos-term-option' + (current && current.id === t.id ? ' active' : '');
                b.setAttribute('role', 'radio');
                b.setAttribute('aria-checked', current && current.id === t.id ? 'true' : 'false');
                b.innerHTML = '<i class="bi bi-credit-card-2-front"></i>'
                    + '<span class="pos-term-option-text"><b>' + escapeHtmlPos(t.label) + '</b>'
                    + (t.tid ? '<small>Terminal ID ' + escapeHtmlPos(t.tid) + '</small>' : '')
                    + '<small><span class="pos-term-dot is-' + escapeHtmlPos(t.status || 'unknown') + '"></span>'
                    + escapeHtmlPos(TERMINAL_STATUS_TEXT[t.status] || '') + (t.status_at ? ' · ' + escapeHtmlPos(t.status_at) : '') + '</small></span>';
                b.addEventListener('click', function () {
                    try { localStorage.setItem(POS_TERMINAL_KEY, String(t.id)); } catch (e) {}
                    bootstrap.Modal.getInstance(document.getElementById('posTerminalModal')).hide();
                    if (typeof updateEftSettingsTopbarBtn === 'function') { updateEftSettingsTopbarBtn(); }
                    updatePosSummary();
                    showToast('Card payments will be charged on ' + t.label + '.');
                });
                list.appendChild(b);
            });
            bootstrap.Modal.getOrCreateInstance(document.getElementById('posTerminalModal')).show();
        }
        document.getElementById('posTerminalChangeBtn').addEventListener('click', openTerminalChooser);
        document.getElementById('posTermChip').addEventListener('click', openTerminalChooser);

        function updatePosSummary() {
            syncPledgeTile();
            const amt = parseFloat((amountInput.value || '').trim()) || 0;
            const amtText = CURRENCY_CODE + ' ' + amt.toFixed(2);
            const name = document.getElementById('posGuestName').value.trim();

            const summaryAmount = document.getElementById('posSummaryAmount');
            const summaryTotal = document.getElementById('posSummaryTotal');
            const summaryName = document.getElementById('posSummaryName');
            const summaryMethod = document.getElementById('posSummaryMethod');
            if (summaryAmount) { summaryAmount.textContent = amtText; }
            if (summaryTotal) { summaryTotal.innerHTML = '$' + amt.toLocaleString('en-AU', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' <small>' + escapeHtmlPos(CURRENCY_CODE) + '</small>'; }
            if (summaryName) {
                summaryName.textContent = name || 'Not entered yet';
                summaryName.classList.toggle('is-empty', !name);
            }
            if (summaryMethod) {
                summaryMethod.textContent = selectedMethod === PLEDGE_METHOD
                    ? 'Pledge — pay later'
                    : (selectedMethod ? methodLabel(selectedMethod) : '—');
            }
            const summaryCategory = document.getElementById('posSummaryCategory');
            if (summaryCategory) {
                let purpose = '';
                try { purpose = purposeValue; } catch (e) { purpose = ''; }
                summaryCategory.textContent = (!purpose || purpose === 'Event Donation') ? 'General donation' : purpose;
            }
            updateMethodNote();
            updateTerminalSummary();
            const mobileTotal = document.getElementById('posMobileTotal');
            const mobileMethod = document.getElementById('posMobileMethod');
            if (mobileTotal) { mobileTotal.textContent = amtText; }
            if (mobileMethod) { mobileMethod.textContent = summaryMethod ? summaryMethod.textContent : ''; }

            const saveBtn = document.getElementById('posSaveBtn');
            if (saveBtn) {
                // The total is already shown large in the summary above — the button just says what it does.
                const amtSuffix = '';
                if (selectedMethod === PLEDGE_METHOD) {
                    saveBtn.innerHTML = '<i class="bi bi-journal-bookmark-fill"></i><span>Record pledge</span>' + amtSuffix;
                } else if (selectedMethod === 'EFT Terminal') {
                    saveBtn.innerHTML = '<i class="bi bi-credit-card-2-front-fill"></i><span>Charge card</span>' + amtSuffix;
                } else if (methodIsImmediate(selectedMethod)) {
                    saveBtn.innerHTML = '<i class="bi bi-check-circle-fill"></i><span>Record payment</span>' + amtSuffix;
                } else {
                    // Bank Transfer/Cheque: a committed amount awaiting confirmation, never a
                    // Pledge (no payment method chosen) — the two are kept distinct everywhere.
                    saveBtn.innerHTML = '<i class="bi bi-hourglass-split"></i><span>Record pending donation</span>' + amtSuffix;
                }
            }

            // Partial Pledge Payments at creation: only offered for a brand-new donation
            // (never while completing an existing one — its total is already fixed) paid by
            // a method that confirms money on the spot right now. Hidden for Bank Transfer —
            // see the Save button label note just above for why.
            if (pledgeAmountWrap) {
                const showPledgeField = !currentEditDonationId && methodIsImmediate(selectedMethod);
                pledgeAmountWrap.hidden = !showPledgeField;
                if (!showPledgeField) {
                    pledgeAmountInput.value = '';
                    pledgeAmountTouched = false;
                } else if (!pledgeAmountTouched) {
                    pledgeAmountInput.value = amountInput.value;
                }
            }
            updatePledgeSummary();
        }

        // Summary row: "Pledged $1,001.00 · $800.00 later" when today's payment is part of a
        // bigger pledge; hidden otherwise.
        function updatePledgeSummary() {
            const dd = document.getElementById('posSummaryPledge');
            if (!dd) { return; }
            const paying = parseFloat(amountInput.value) || 0;
            const pledged = (pledgeAmountWrap && !pledgeAmountWrap.hidden) ? (parseFloat((pledgeAmountInput.value || '').trim()) || 0) : 0;
            const show = pledged > paying && paying > 0;
            document.querySelectorAll('.pos-summary-pledge').forEach(function (el) { el.hidden = !show; });
            if (show) {
                const money = function (n) { return '$' + n.toLocaleString('en-AU', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
                dd.innerHTML = money(pledged) + ' <small>' + money(pledged - paying) + ' later</small>';
            }
        }
        document.getElementById('posGuestName').addEventListener('input', updatePosSummary);

        // ---------- Anonymous donor flow ----------
        // Two distinct levels, matching how the conversation at the counter actually goes:
        // (1) donor wants to stay anonymous but is fine with the temple keeping their real
        //     name/email privately for records/receipt — just tick the box, fields stay as
        //     typed; (2) donor won't share ANY details at all — the "doesn't want to share
        //     any details" button replaces the fields with the fixed "The well wisher" /
        //     admin@hasq.org placeholders and locks them so they can't be half-overwritten.
        const WELL_WISHER_NAME = 'The well wisher';
        const WELL_WISHER_EMAIL = 'admin@hasq.org';
        const anonCheckbox = document.getElementById('posAnonymous');
        const anonNoDetailsBtn = document.getElementById('posAnonNoDetailsBtn');
        const anonNote = document.getElementById('posAnonNote');
        const anonUndoBtn = document.getElementById('posAnonUndoBtn');
        const nameInput = document.getElementById('posGuestName');
        const emailInput = document.getElementById('posGuestEmail');
        const mobileInput = document.getElementById('posGuestMobile');
        let noDetailsActive = false;

        function isAnonymousDonation() { return anonCheckbox.checked; }

        function enterNoDetailsMode() {
            noDetailsActive = true;
            nameInput.value = WELL_WISHER_NAME;
            emailInput.value = WELL_WISHER_EMAIL;
            // Left blank unless this event requires a mobile number to even submit the form —
            // a donor who shares nothing has no real number to put here either way.
            mobileInput.value = REQUIRE_MOBILE ? 'N/A' : '';
            nameInput.disabled = true;
            emailInput.disabled = true;
            mobileInput.disabled = true;
            anonNoDetailsBtn.hidden = true;
            anonNote.hidden = false;
            updatePosSummary();
        }

        function exitNoDetailsMode(clearFields) {
            noDetailsActive = false;
            nameInput.disabled = false;
            emailInput.disabled = false;
            mobileInput.disabled = false;
            if (clearFields) {
                nameInput.value = '';
                emailInput.value = '';
                mobileInput.value = '';
            }
            anonNote.hidden = true;
            if (anonCheckbox.checked) { anonNoDetailsBtn.hidden = false; }
            updatePosSummary();
        }

        anonCheckbox.addEventListener('change', function () {
            if (anonCheckbox.checked) {
                anonNoDetailsBtn.hidden = false;
            } else {
                anonNoDetailsBtn.hidden = true;
                if (noDetailsActive) { exitNoDetailsMode(true); }
            }
        });
        anonNoDetailsBtn.addEventListener('click', enterNoDetailsMode);
        anonUndoBtn.addEventListener('click', function (e) {
            e.preventDefault();
            exitNoDetailsMode(true);
            nameInput.focus();
        });

        // Donation amount — single-option auto-select / multi-option tiers / plain amount,
        // same logic as the full console's Quick Entry, restyled for touch.
        const amountInput = document.getElementById('posAmount');
        // Partial Pledge Payments at creation — see the field's own HTML comment. Mirrors
        // amountInput live until the operator edits it directly; typing back to empty resumes
        // mirroring, so there's no "stuck" stale value left behind after it's cleared.
        const pledgeAmountInput = document.getElementById('posPledgeAmount');
        const pledgeAmountWrap = document.getElementById('posPledgeAmountWrap');
        let pledgeAmountTouched = false;
        const quickAmountsRow = document.getElementById('posQuickAmounts');
        const tiersWrap = document.getElementById('posTiersWrap');
        const simpleAmountWrap = document.getElementById('posSimpleAmountWrap');
        const tierPillsContainer = document.getElementById('posTierPills');
        const tiersContainer = document.getElementById('posTiers');
        const tierTotalDisplay = document.getElementById('posTierTotal');
        let selections = [];
        let purposeValue = 'Event Donation';

        // Total pledged — for every event, with or without donation options. (It used to be
        // wired up only for events without options, so on an options event the typed total
        // was silently replaced by today's amount the next time the form changed.)
        bindDecimalSanitizer(pledgeAmountInput);
        pledgeAmountInput.addEventListener('input', function () {
            pledgeAmountTouched = pledgeAmountInput.value.trim() !== '';
            updatePledgeSummary();
        });

        if (EVENT_OPTIONS.length) {
            const singleOption = EVENT_OPTIONS.length === 1;
            tiersWrap.style.display = 'block';
            simpleAmountWrap.style.display = 'none';

            // Donation types render as a row of pills (top-right of the card) each toggling
            // its own detail block below — a fixed-amount option's detail is just its price
            // (+ a quantity stepper if allowed), a free-amount option's detail is the same
            // preset-tiles + amount-input pattern as the plain amount branch below. Checkbox
            // + detail are matched purely by data-idx (not DOM nesting) so they can live in
            // two visually separate containers (pills row vs. detail area) while still being
            // driven by the exact same underlying checkbox/qty/free-amount elements.
            let pillsHtml = '';
            let detailsHtml = '';
            EVENT_OPTIONS.forEach(function (opt, idx) {
                const hasAmount = opt.amount !== null;
                pillsHtml += '<label class="pos-tier-pill' + (singleOption ? ' single-option active' : '') + '" data-idx="' + idx + '">'
                    + '<input type="checkbox" class="pos-tier-cb" data-idx="' + idx + '"' + (singleOption ? ' checked' : '') + '>'
                    + '<span>' + escapeHtmlPos(opt.label) + '</span></label>';

                detailsHtml += '<div class="pos-tier-detail' + (singleOption ? ' active' : '') + '" data-idx="' + idx + '">'
                    + (hasAmount
                        ? '<div class="pos-tier-fixed-row"><span class="pos-tier-fixed-amount">' + CURRENCY_CODE + ' ' + opt.amount.toFixed(2) + (opt.allow_quantity ? ' each' : '') + '</span>'
                            + (opt.allow_quantity ? '<input type="number" min="1" value="1" class="pos-tier-qty">' : '') + '</div>'
                        : '<div class="pos-tier-free-block">'
                            + '<div class="pos-tier-free-quick-amounts"></div>'
                            + '<div class="pos-amount-input-wrap"><span class="pos-amount-prefix">' + CURRENCY_CODE + '</span>'
                            + '<div class="pos-amount-input-stack"><span class="pos-amount-hint">Any amount</span><input type="text" inputmode="decimal" placeholder="Enter amount" class="pos-tier-free"></div></div></div>')
                    + '</div>';
            });
            tierPillsContainer.innerHTML = pillsHtml;
            tiersContainer.innerHTML = detailsHtml;
            tiersContainer.querySelectorAll('.pos-tier-free').forEach(bindDecimalSanitizer);

            // Quick-amount tiles for each free-amount tier's detail block — the only place
            // preset amount buttons appear once an event has any donation options configured,
            // since the top-level presets (posQuickAmounts) only render when it has none.
            tiersContainer.querySelectorAll('.pos-tier-detail').forEach(function (detail) {
                const quickWrap = detail.querySelector('.pos-tier-free-quick-amounts');
                if (!quickWrap) { return; }
                const idx = detail.dataset.idx;
                const freeInput = detail.querySelector('.pos-tier-free');
                const cb = tierPillsContainer.querySelector('.pos-tier-cb[data-idx="' + idx + '"]');
                QUICK_AMOUNTS.forEach(function (amt) {
                    const b = document.createElement('button');
                    b.type = 'button';
                    b.className = 'pos-tier-quick-btn';
                    b.textContent = '$' + amt.toLocaleString();
                    b.addEventListener('click', function () {
                        cb.checked = true;
                        freeInput.value = amt.toFixed(2);
                        freeInput.dispatchEvent(new Event('input', { bubbles: true }));
                    });
                    quickWrap.appendChild(b);
                });
            });

            function recalcTiers() {
                let total = 0;
                const labels = [];
                selections = [];
                EVENT_OPTIONS.forEach(function (opt, idx) {
                    const cb = tierPillsContainer.querySelector('.pos-tier-cb[data-idx="' + idx + '"]');
                    const pill = tierPillsContainer.querySelector('.pos-tier-pill[data-idx="' + idx + '"]');
                    const detail = tiersContainer.querySelector('.pos-tier-detail[data-idx="' + idx + '"]');
                    const qtyInput = detail ? detail.querySelector('.pos-tier-qty') : null;
                    const freeInput = detail ? detail.querySelector('.pos-tier-free') : null;
                    if (pill) { pill.classList.toggle('active', cb.checked); }
                    if (detail) { detail.classList.toggle('active', cb.checked); }
                    if (!cb.checked) { return; }
                    let label = opt.label;
                    let qty = null;
                    let amount = 0;
                    if (opt.amount !== null) {
                        qty = (qtyInput && opt.allow_quantity) ? (parseInt(qtyInput.value, 10) || 1) : 1;
                        amount = opt.amount * qty;
                        if (opt.allow_quantity && qty > 1) { label += ' (x' + qty + ')'; }
                    } else {
                        amount = freeInput ? (parseFloat(freeInput.value) || 0) : 0;
                    }
                    if (amount > 0) {
                        total += amount;
                        labels.push(label);
                        selections.push({ option_id: opt.id, label: label, quantity: qty, amount: amount });
                    }
                });
                amountInput.value = total > 0 ? total.toFixed(2) : '';
                tierTotalDisplay.textContent = CURRENCY_CODE + ' ' + total.toFixed(2);
                purposeValue = labels.length ? labels.join(', ').substring(0, 250) : 'Event Donation';
                updatePosSummary();
            }

            tierPillsContainer.addEventListener('change', recalcTiers);
            tiersContainer.addEventListener('change', recalcTiers);
            tiersContainer.addEventListener('input', recalcTiers);
            if (singleOption) { recalcTiers(); }

            window.posResetTiers = function () {
                tierPillsContainer.querySelectorAll('.pos-tier-cb').forEach(function (cb) {
                    if (!cb.closest('.pos-tier-pill').classList.contains('single-option')) { cb.checked = false; }
                });
                tiersContainer.querySelectorAll('.pos-tier-free').forEach(function (i) { i.value = ''; });
                recalcTiers();
            };
        } else {
            tiersWrap.style.display = 'none';
            simpleAmountWrap.style.display = 'block';
            QUICK_AMOUNTS.forEach(function (amt) {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'pos-quick-amount-btn';
                btn.textContent = '$' + amt.toLocaleString();
                btn.addEventListener('click', function () {
                    amountInput.value = amt.toFixed(2);
                    quickAmountsRow.querySelectorAll('.pos-quick-amount-btn').forEach(function (b) { b.classList.remove('active'); });
                    btn.classList.add('active');
                    updatePosSummary();
                });
                quickAmountsRow.appendChild(btn);
            });
            // "Custom" opens the free amount field; it also opens by itself whenever the
            // amount isn't one of the presets (e.g. completing a pending donation).
            const customBtn = document.createElement('button');
            customBtn.type = 'button';
            customBtn.className = 'pos-quick-amount-btn pos-quick-custom';
            customBtn.innerHTML = '<i class="bi bi-grid-3x3-gap"></i><span>Custom</span>';
            customBtn.addEventListener('click', function () {
                quickAmountsRow.querySelectorAll('.pos-quick-amount-btn').forEach(function (b) { b.classList.remove('active'); });
                setCustomAmountOpen(true);
                amountInput.focus();
                amountInput.select();
            });
            quickAmountsRow.appendChild(customBtn);
            function setCustomAmountOpen(open) {
                simpleAmountWrap.classList.toggle('custom-open', open);
                customBtn.classList.toggle('active', open);
            }
            window.posSyncCustomAmount = function () {
                const anyPreset = !!quickAmountsRow.querySelector('.pos-quick-amount-btn.active:not(.pos-quick-custom)');
                setCustomAmountOpen(!anyPreset && (amountInput.value.trim() !== '' || simpleAmountWrap.classList.contains('custom-open')));
            };
            quickAmountsRow.addEventListener('click', function (e) {
                if (e.target.closest('.pos-quick-amount-btn:not(.pos-quick-custom)')) { setCustomAmountOpen(false); }
            });
            bindDecimalSanitizer(amountInput);
            amountInput.addEventListener('input', function () {
                quickAmountsRow.querySelectorAll('.pos-quick-amount-btn').forEach(function (b) {
                    b.classList.toggle('active', parseFloat(b.textContent.replace(/[^0-9.]/g, '')) === parseFloat(amountInput.value));
                });
                if (!pledgeAmountTouched) { pledgeAmountInput.value = amountInput.value; }
                window.posSyncCustomAmount();
                updatePosSummary();
            });
            purposeValue = 'Event Donation';
            window.posResetTiers = function () {
                quickAmountsRow.querySelectorAll('.pos-quick-amount-btn').forEach(function (b) { b.classList.remove('active'); });
                setCustomAmountOpen(false);
                purposeValue = 'Event Donation';
            };
        }

        // Prefill the form from the pending transaction being completed — set once, before
        // any tier/amount interaction, so it sticks unless the operator actively changes
        // something (same "review and correct" intent as the Current Period Transactions
        // table's own edit link). Guest-only (see PosDonationController::show()), so every
        // field here maps straight onto the plain donor fields, never the tiers UI.
        if (IS_EDITING) {
            document.getElementById('posGuestName').value = EDIT_DONATION.donor_name || '';
            document.getElementById('posGuestEmail').value = EDIT_DONATION.email || '';
            document.getElementById('posGuestMobile').value = EDIT_DONATION.mobile || '';
            document.getElementById('posDetails').value = EDIT_DONATION.purpose_details || '';

            // When this event has donation tiers configured, #posAmount is a hidden total
            // that recalcTiers() computes FROM the visible per-tier inputs — writing to it
            // directly (as the plain branch below does) leaves the Donation Summary correct
            // but the "Enter amount" box the operator actually sees still blank, since
            // nothing told recalcTiers() about this amount. Landing it on the first
            // free-amount tier and dispatching 'input' (recalcTiers is bound to that event
            // on the whole container) drives it through the exact same path a manually
            // typed amount would — including purposeValue, which recalcTiers() derives from
            // the selected tier's own label, taking over from EDIT_DONATION.purpose below
            // (the original flat purpose string doesn't map onto any one tier anyway).
            // Partial Pledge Payments: default to what's actually still owed, not the
            // original full pledge — a donation already partly paid off should prefill the
            // remaining balance, staying editable for a smaller installment or (rarely) a
            // deliberate overage on a real terminal charge already taken (see
            // DonationPaymentService::recordPayment()'s own allowOverage note).
            const editOutstanding = parseFloat(EDIT_DONATION.outstanding_balance);
            const freeIdx = EVENT_OPTIONS.length ? EVENT_OPTIONS.findIndex(function (o) { return o.amount === null; }) : -1;
            const freeCb = freeIdx !== -1 ? tierPillsContainer.querySelector('.pos-tier-cb[data-idx="' + freeIdx + '"]') : null;
            const freeDetail = freeIdx !== -1 ? tiersContainer.querySelector('.pos-tier-detail[data-idx="' + freeIdx + '"]') : null;
            const freeInput = freeDetail ? freeDetail.querySelector('.pos-tier-free') : null;
            if (freeCb && freeInput) {
                freeCb.checked = true;
                freeInput.value = editOutstanding.toFixed(2);
                freeInput.dispatchEvent(new Event('input', { bubbles: true }));
            } else {
                amountInput.value = editOutstanding.toFixed(2);
                purposeValue = EDIT_DONATION.purpose || purposeValue;
            }

            // Stored as the raw enum value ('Bank') — mapped back to this page's own UI
            // method key ('Bank Transfer') the same way submitGuestDonation() maps it the
            // other way when saving (see its own payment_method line).
            const editUiMethod = EDIT_DONATION.payment_method === 'Bank' ? 'Bank Transfer' : EDIT_DONATION.payment_method;
            const editMethodBtn = Array.prototype.find.call(methodRow.querySelectorAll('.pos-method-btn'), function (b) { return b.dataset.method === editUiMethod; });
            if (editMethodBtn && !editMethodBtn.classList.contains('disabled')) {
                methodRow.querySelectorAll('.pos-method-btn').forEach(function (b) { b.classList.remove('active'); });
                editMethodBtn.classList.add('active');
                selectedMethod = editUiMethod;
            }

            updatePosSummary();
        }

        let toastHideTimer = null;
        function showToast(message, isError) {
            // A warning/error interrupts with a real popup — easy to miss as a bottom-corner
            // toast when both the operator and donor's attention is on the center of the
            // screen during a transaction. A plain success confirmation stays as the quieter
            // corner toast, since it's not something that needs to block anything.
            if (isError) {
                document.getElementById('posWarningMessage').textContent = message;
                document.getElementById('posWarningOverlay').classList.add('active');
                return;
            }
            if (toastHideTimer) { clearTimeout(toastHideTimer); toastHideTimer = null; }
            const toast = document.getElementById('posToast');
            toast.textContent = message;
            toast.classList.remove('error');
            toast.style.display = 'block';
            toastHideTimer = setTimeout(function () { toast.style.display = 'none'; }, 2200);
        }
        document.getElementById('posWarningOkBtn').addEventListener('click', function () {
            document.getElementById('posWarningOverlay').classList.remove('active');
        });

        function hidePosConfirm() {
            document.getElementById('posConfirmOverlay').classList.remove('active');
        }
        // Builds the message as HTML (not textContent) so the amount/email can be highlighted —
        // both still come from the same dynamic values the caller already had, just escaped
        // before going into innerHTML since the email is donor-entered input.
        // Stays open until the operator dismisses it (OK, or tapping anywhere on the overlay) —
        // no auto-hide timer, since a clerk glancing away for a moment shouldn't come back to
        // find the confirmation already gone.
        function showPosConfirm(opts) {
            const amountHtml = '<span class="pos-confirm-amount">' + escapeHtmlPos(opts.currency + ' ' + opts.amount.toFixed(2)) + '</span>';
            let html = opts.pledge
                ? 'Pledge of ' + amountHtml + ' recorded — no payment taken yet.'
                : 'Donation of ' + amountHtml + (opts.pending ? ' recorded as pending bank transfer.' : ' recorded.');
            if (opts.email) {
                // A pledge gets the "not finalised" notice, not a receipt (see
                // DonationController::insertGuestDonationRecord()).
                html += (opts.pledge ? ' A confirmation will be emailed to ' : ' A receipt will be emailed to ')
                    + '<span class="pos-confirm-email">' + escapeHtmlPos(opts.email) + '</span>.';
            }
            document.getElementById('posConfirmMessage').innerHTML = html;
            document.getElementById('posConfirmOverlay').classList.add('active');
        }
        // A click anywhere on the overlay dismisses it — the OK button's own click bubbles up
        // to this same listener, so one handler covers both "press OK" and "tap anywhere".
        document.getElementById('posConfirmOverlay').addEventListener('click', hidePosConfirm);

        // Center-screen popup mirroring the PIN pad's own display while a card payment is
        // in progress — a corner toast isn't prominent enough for something the operator
        // and donor both need to watch together.
        const eftModalOverlay = document.getElementById('eftModalOverlay');
        const eftModalAmount = document.getElementById('eftModalAmount');
        const eftModalStatusBox = document.getElementById('eftModalStatusBox');
        const eftModalStatusLine1 = document.getElementById('eftModalStatusLine1');
        const eftModalStatusLine2 = document.getElementById('eftModalStatusLine2');
        const eftModalKeys = document.getElementById('eftModalKeys');
        const eftKeyButtons = {
            ok: document.getElementById('eftModalKeyOk'),
            yes: document.getElementById('eftModalKeyYes'),
            no: document.getElementById('eftModalKeyNo'),
            authorise: document.getElementById('eftModalKeyAuthorise'),
        };

        // Recovery/idempotency: one in-flight EFT attempt at a time is remembered here (not
        // just in a JS variable, so it survives a browser refresh) — a client-generated
        // client_ref the backend uses to resume the SAME Linkly session instead of starting a
        // second one, for both a re-clicked Pay button and a reload mid-payment. Cleared once
        // Linkly gives a final, terminal answer (approved/declined/cancelled/failed); left in
        // place on a timeout/unknown result so a resume is still possible, per "an UNKNOWN
        // transaction must not be treated as declined, and must not risk a double charge".
        const EFT_ATTEMPT_KEY = 'eftAttempt_' + EVENT_ID;
        function newClientRef() {
            return (window.crypto && crypto.randomUUID) ? crypto.randomUUID() : (Date.now() + '-' + Math.random().toString(36).slice(2));
        }
        function saveEftAttempt(attempt) {
            try { sessionStorage.setItem(EFT_ATTEMPT_KEY, JSON.stringify(attempt)); } catch (e) { /* private browsing etc. — recovery just won't survive a refresh */ }
        }
        function loadEftAttempt() {
            try { return JSON.parse(sessionStorage.getItem(EFT_ATTEMPT_KEY) || 'null'); } catch (e) { return null; }
        }
        function clearEftAttempt() {
            try { sessionStorage.removeItem(EFT_ATTEMPT_KEY); } catch (e) {}
        }

        // CBA Smart Terminal (mx51 SCI) payment flow — shares the same modal DOM as the
        // Linkly flow above (see activeEftProvider guards on both sides) but is driven by
        // sci-action-framework.js's generic Action Framework renderer/poller instead of
        // Linkly's fixed 4-key layout, since SCI sends whatever dynamic UI the terminal's
        // current step calls for.
        let sciLastAttempt = null;
        const sciPaymentFlow = SciActionFramework.createFlow({
            startUrl: CBA_SCI_CHARGE_START_URL,
            statusUrlBase: CBA_SCI_CHARGE_STATUS_URL_BASE,
            actionUrlBase: CBA_SCI_CHARGE_ACTION_URL_BASE,
            cancelUrlBase: CBA_SCI_CHARGE_CANCEL_URL_BASE,
            overrideUrlBase: CBA_SCI_CHARGE_OVERRIDE_URL_BASE,
            thermalPrintUrl: THERMAL_PRINT_RECEIPT_URL,
            csrfToken: CSRF_TOKEN,
            eventId: EVENT_ID,
            currencyCode: CURRENCY_CODE,
            attemptStorageKey: 'sciAttempt_' + EVENT_ID,
            el: {
                overlay: eftModalOverlay,
                amount: eftModalAmount,
                statusBox: eftModalStatusBox,
                statusLine1: eftModalStatusLine1,
                statusLine2: eftModalStatusLine2,
                actionContainer: document.getElementById('eftModalActionFramework'),
                cancelBtn: document.getElementById('eftModalCancelBtn'),
                overrideBox: document.getElementById('eftModalOverride'),
                overrideYesBtn: document.getElementById('eftModalOverrideYes'),
                overrideNoBtn: document.getElementById('eftModalOverrideNo'),
                overrideKeepWaitingBtn: document.getElementById('eftModalOverrideKeepWaiting'),
                overrideQuestion: document.getElementById('eftModalOverrideQuestion'),
                overrideSaving: document.getElementById('eftModalOverrideSaving'),
                countdown: document.getElementById('eftModalCountdown'),
                headerTitleError: document.getElementById('eftModalHeaderTitleError'),
            },
            buildStartBody: function (attempt) {
                return {
                    purpose: attempt.purpose || '', purpose_details: attempt.purposeDetails || '',
                    edit_donation_id: attempt.editDonationId || '',
                    pledge_amount: attempt.pledgeAmount ? attempt.pledgeAmount.toFixed(2) : '',
                };
            },
            onToast: function (message, isError) { showToast(message, isError); },
            onApproved: function (donationId, resultAmounts, attempt) {
                activeEftProvider = null;
                const a = attempt || sciLastAttempt;
                showToast('Saved — ' + CURRENCY_CODE + ' ' + (a ? Number(a.amount).toFixed(2) : ''));
                resetPosForm();
                document.getElementById('posGuestName').focus();
            },
            // No extra warning popup here — the modal's own status box already shows this exact
            // message (setStatus() sets it right before calling onDeclined/onUnresolved), so a
            // second popup on top of it was pure duplication, not new information. The form
            // still resets here exactly as it does on approval — by the time either of these
            // fires the transaction is genuinely finished (unlike start()'s own "never even
            // reached the terminal" failure path, which deliberately leaves the form alone so
            // the operator can just retry the same entry), and the modal stays on screen with
            // its own Done/Retry buttons until the operator is ready to move on anyway, so
            // clearing the form underneath it now is invisible until that moment.
            onDeclined: function () {
                activeEftProvider = null;
                resetPosForm();
            },
            onUnresolved: function () {
                activeEftProvider = null;
                resetPosForm();
            },
            onLocalCancel: function () {
                activeEftProvider = null;
                showToast('Payment cancelled.', true);
            },
        });

        // Which payment flow currently owns the shared eft-modal-overlay DOM — Linkly's own
        // handlers below and the SCI module (sci-action-framework.js, wired up further down)
        // both attach listeners to the SAME cancel/status elements, so each must no-op on a
        // click that isn't theirs. Set the instant either flow's own "start" begins, cleared
        // the instant either flow's own "hide" runs.
        let activeEftProvider = null;
        let eftModalLastSignature = null;
        let eftModalKeysSignature = null;
        function showEftModal(amount) {
            activeEftProvider = 'linkly';
            eftModalAmount.textContent = CURRENCY_CODE + ' ' + amount.toFixed(2);
            eftModalLastSignature = null;
            setEftModalStatus(['Starting…'], 'pending');
            updateEftModalKeys(null, null);
            document.getElementById('eftModalActionFramework').hidden = true;
            document.getElementById('eftModalActionFramework').innerHTML = '';
            document.getElementById('eftModalOverride').hidden = true;
            document.getElementById('eftModalCancelBtn').hidden = false;
            document.getElementById('eftModalCancelBtn').textContent = 'Cancel Payment';
            eftModalOverlay.classList.add('active');
        }
        // Shows only the soft-key buttons Linkly's latest display notification currently
        // flags as available (data.controls from the poll response) — never guessed at, and
        // hidden again the instant a flag drops or the transaction resolves. Lets an operator
        // respond to a signature-required prompt (or any other terminal soft-key request)
        // from the POS screen instead of only on the terminal itself.
        function updateEftModalKeys(controls, sessionId) {
            const signature = controls ? JSON.stringify(controls) : 'none';
            if (signature === eftModalKeysSignature) { return; }
            eftModalKeysSignature = signature;

            let anyVisible = false;
            Object.keys(eftKeyButtons).forEach(function (key) {
                const visible = !!(controls && controls[key]);
                eftKeyButtons[key].hidden = !visible;
                eftKeyButtons[key].onclick = visible ? function () { sendEftModalKey(key, sessionId); } : null;
                if (visible) { anyVisible = true; }
            });
            eftModalKeys.classList.toggle('active', anyVisible);
        }
        function sendEftModalKey(key, sessionId) {
            Object.values(eftKeyButtons).forEach(function (b) { b.disabled = true; });
            fetch(EFT_CHARGE_SENDKEY_URL_BASE + '/' + encodeURIComponent(sessionId) + '?event_id=' + encodeURIComponent(EVENT_ID), {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': CSRF_TOKEN, 'Accept': 'application/json', 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'key=' + encodeURIComponent(key),
            })
                .then(function (res) { return res.json(); })
                .then(function (data) {
                    Object.values(eftKeyButtons).forEach(function (b) { b.disabled = false; });
                    if (!data.success) {
                        showToast(data.message || 'The terminal did not accept that.', true);
                    }
                })
                .catch(function () {
                    Object.values(eftKeyButtons).forEach(function (b) { b.disabled = false; });
                    showToast('Could not reach the terminal — please try again.', true);
                });
        }
        // Only touches the DOM when the status/lines actually differ from what's already
        // shown — polling every ~1.2s would otherwise re-write (and visually flicker) the
        // same unchanged text on every single tick, most of which return nothing new.
        function setEftModalStatus(lines, state) {
            lines = lines && lines.length ? lines : ['Please wait…'];
            const signature = state + '|' + lines.join('|');
            if (signature === eftModalLastSignature) { return; }
            eftModalLastSignature = signature;

            eftModalStatusBox.classList.remove('pending', 'success', 'error');
            eftModalStatusBox.classList.add(state);
            eftModalStatusLine1.textContent = lines[0] || '';
            eftModalStatusLine2.textContent = lines[1] || '';
        }
        function hideEftModal() {
            activeEftProvider = null;
            eftModalOverlay.classList.remove('active');
            eftCurrentSessionId = null;
            updateEftModalKeys(null, null);
        }

        updatePosSummary();

        // Pending Transactions — fetched fresh from the server every time the Pending tab
        // opens, never rendered once and left stale (Save Donation is a plain fetch() with no
        // page reload). The count on the tab is refreshed after every save and once a minute.
        const PENDING_PAYMENTS_URL = @json(route('admin.events.pos.pending-payments', $event->event_id));
        let pendingFetchController = null;
        let pendingDebounceTimer = null;

        function fetchPendingPayments(q) {
            if (pendingFetchController) { pendingFetchController.abort(); }
            const controller = new AbortController();
            pendingFetchController = controller;
            return fetch(PENDING_PAYMENTS_URL + (q ? '?q=' + encodeURIComponent(q) : ''), {
                headers: { 'Accept': 'application/json' },
                signal: controller.signal,
            })
                .then(function (res) { return res.ok ? res.json() : Promise.reject(); })
                .then(function (data) { return data.results || []; })
                .catch(function (err) { return (err && err.name === 'AbortError') ? null : []; });
        }

        // The last fetched list, so the filter chips can re-filter without another request.
        let pendingLastResults = [];
        let pendingKind = 'all';
        const PENDING_KIND = {
            awaiting: { label: 'Awaiting confirmation', icon: 'bi-hourglass-split' },
            pledge: { label: 'Pledge', icon: 'bi-journal-bookmark' },
            part: { label: 'Part-paid', icon: 'bi-pie-chart' },
        };
        function fmtMoneyPos(n) {
            return CURRENCY_CODE + ' ' + Number(n || 0).toLocaleString('en-AU', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }
        // Which week a "YYYY-MM-DD" falls in, weeks starting Monday (local time).
        function pendingPeriodOf(dateStr) {
            if (!dateStr) { return 'older'; }
            const p = dateStr.split('-');
            const d = new Date(+p[0], +p[1] - 1, +p[2]);
            const now = new Date();
            const monday = new Date(now.getFullYear(), now.getMonth(), now.getDate() - ((now.getDay() + 6) % 7));
            const lastMonday = new Date(monday.getFullYear(), monday.getMonth(), monday.getDate() - 7);
            if (d >= monday) { return 'this-week'; }
            if (d >= lastMonday) { return 'last-week'; }
            return 'older';
        }
        function renderPendingResults(results) {
            const resultsEl = document.getElementById('pendingTransactionsResults');
            if (!resultsEl) { return; }
            pendingLastResults = results;

            const counts = { all: results.length, 'this-week': 0, 'last-week': 0 };
            results.forEach(function (r) { const k = pendingPeriodOf(r.date); counts[k] = (counts[k] || 0) + 1; });
            document.querySelectorAll('#posPendingChips .pos-chip').forEach(function (chip) {
                chip.querySelector('b').textContent = counts[chip.dataset.kind] || 0;
                chip.classList.toggle('active', chip.dataset.kind === pendingKind);
            });

            if (!results.length) {
                const stats = document.getElementById('posPendingStats');
                if (stats) { stats.hidden = true; }
                resultsEl.innerHTML = '<div class="pos-pending-empty"><i class="bi bi-search"></i><strong>No matches</strong>No pending payment matches that search.</div>';
                return;
            }
            const shown = pendingKind === 'all' ? results : results.filter(function (r) { return pendingPeriodOf(r.date) === pendingKind; });
            // The two headline figures describe what's listed below them.
            const stats = document.getElementById('posPendingStats');
            if (stats) {
                let owed = 0;
                shown.forEach(function (r) { owed += Number(r.outstanding || 0); });
                stats.hidden = false;
                document.getElementById('posPendingStatCount').textContent = shown.length;
                document.getElementById('posPendingStatOwed').textContent = fmtMoneyPos(owed);
            }
            if (!shown.length) {
                resultsEl.innerHTML = '<div class="pos-pending-empty"><i class="bi bi-check2-circle"></i><strong>Nothing pending from ' + (pendingKind === 'this-week' ? 'this week' : 'last week') + '</strong>Tap All to see everything still waiting.</div>';
                return;
            }
            const attr = function (s) { return escapeHtmlPos(s == null ? '' : String(s)).replace(/"/g, '&quot;'); };
            resultsEl.innerHTML = '<div class="pp-list" role="list">' + shown.map(function (r) {
                const k = PENDING_KIND[r.kind] || PENDING_KIND.awaiting;
                const kindLabel = r.kind === 'awaiting' && r.method ? (methodLabel(r.method) + ' · awaiting') : k.label;
                const contact = [r.masked_mobile, r.masked_email].filter(Boolean).map(escapeHtmlPos).join(' · ');
                const initial = escapeHtmlPos(((r.name || '?').trim().charAt(0) || '?').toUpperCase());
                const progress = r.kind === 'part'
                    ? '<div class="pp-progress"><span style="width:' + Math.round((r.paid_ratio || 0) * 100) + '%"></span></div>'
                      + '<div class="pp-progress-text">' + CURRENCY_CODE + ' ' + escapeHtmlPos(r.paid) + ' paid of ' + escapeHtmlPos(r.pledged) + '</div>'
                    : '';
                return '<div class="pt-row pp-row" role="listitem" tabindex="0" data-href="' + attr(r.edit_url) + '"'
                    + ' aria-label="Take payment from ' + attr(r.name) + ', ' + CURRENCY_CODE + ' ' + attr(r.amount) + ' still owed">'
                    + '<span class="pp-avatar" aria-hidden="true">' + initial + '</span>'
                    + '<div class="pp-who"><strong>' + escapeHtmlPos(r.name) + '</strong>'
                    +   '<span>' + (contact || 'No contact details') + '</span></div>'
                    + '<div class="pp-kind"><span class="pp-badge pp-badge-' + attr(r.kind) + '"><i class="bi ' + k.icon + '"></i>' + escapeHtmlPos(kindLabel) + '</span>'
                    +   '<span class="pp-date"><i class="bi bi-clock"></i>' + escapeHtmlPos(r.date_time) + '</span></div>'
                    + '<div class="pp-owed"><span>Still owed</span><strong>' + CURRENCY_CODE + ' ' + escapeHtmlPos(r.amount) + '</strong>' + progress + '</div>'
                    + '<span class="pp-go">Take payment<i class="bi bi-arrow-right"></i></span>'
                    + '</div>';
            }).join('') + '</div>';
        }
        (function () {
            const chips = document.getElementById('posPendingChips');
            if (!chips) { return; }
            chips.addEventListener('click', function (e) {
                const chip = e.target.closest('.pos-chip');
                if (!chip) { return; }
                pendingKind = chip.dataset.kind;
                renderPendingResults(pendingLastResults);
            });
        })();

        // ---- Counter views: New entry | Pending (tabs) and Till (tool button). One switch
        // for all three so exactly one is ever on screen and the bar always shows which.
        const posViews = {
            entry: document.getElementById('posEntryView'),
            pending: document.getElementById('posPendingView'),
            till: document.getElementById('posSettleTillView'),
            terminal: document.getElementById('posTerminalView'),
        };
        let posCurrentView = 'entry';
        function showPosView(name) {
            if (!posViews[name]) { name = 'entry'; }
            posCurrentView = name;
            document.body.dataset.posView = name;
            if (posViews.entry) { posViews.entry.style.display = name === 'entry' ? '' : 'none'; }
            if (posViews.pending) { posViews.pending.hidden = name !== 'pending'; }
            if (posViews.till) { posViews.till.classList.toggle('active', name === 'till'); }
            if (posViews.terminal) { posViews.terminal.hidden = name !== 'terminal'; }
            if (typeof window.posOnTerminalView === 'function') { window.posOnTerminalView(name === 'terminal'); }
            document.querySelectorAll('.pos-nav [data-view], .pos-rail [data-view]').forEach(function (btn) {
                const on = btn.dataset.view === name;
                btn.classList.toggle('active', on);
                if (btn.getAttribute('role') === 'tab') { btn.setAttribute('aria-selected', on ? 'true' : 'false'); }
            });
            window.scrollTo(0, 0);
            if (typeof syncMobileBar === 'function') { syncMobileBar(); }
            if (name === 'pending') { openPendingView(); }
            if (name === 'till' && typeof window.posOnTillOpen === 'function') { window.posOnTillOpen(); }
        }
        window.showPosView = showPosView;
        document.querySelectorAll('.pos-nav [data-view], .pos-rail [data-view], .pos-view-back-btn[data-view]').forEach(function (btn) {
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                showPosView(this.dataset.view);
            });
        });

        // ---- Phones: sticky total bar, shown on New donation while the checkout column is
        // scrolled out of view; its button scrolls to the checkout.
        let posCheckoutInView = false;
        function syncMobileBar() {
            const bar = document.getElementById('posMobileBar');
            if (!bar) { return; }
            const narrow = window.matchMedia('(max-width: 899px)').matches;
            bar.hidden = !(narrow && posCurrentView === 'entry' && !posCheckoutInView);
            document.body.classList.toggle('has-mobile-bar', !bar.hidden);
        }
        (function () {
            const side = document.querySelector('.pos-side');
            const btn = document.getElementById('posMobileCheckoutBtn');
            if (!side || !btn) { return; }
            if ('IntersectionObserver' in window) {
                new IntersectionObserver(function (entries) {
                    posCheckoutInView = entries[0].isIntersecting;
                    syncMobileBar();
                }, { threshold: 0.15 }).observe(side);
            }
            window.addEventListener('resize', syncMobileBar);
            btn.addEventListener('click', function () { side.scrollIntoView({ behavior: 'smooth', block: 'start' }); });
            syncMobileBar();
        })();

        // ---- Pending tab: the list is fetched fresh each time the tab opens (and on Refresh),
        // and the count on the tab is refreshed on load, after every save, and once a minute.
        const PENDING_EMPTY_HTML = '<div class="pos-pending-empty"><i class="bi bi-check2-circle"></i><strong>Nothing pending</strong>Every bank transfer and pledge for this event has been paid.</div>';
        function setPendingCount(n) {
            const badge = document.getElementById('posPendingCount');
            if (badge) { badge.textContent = n > 0 ? String(n) : ''; }
        }
        function refreshPendingCount() {
            if (!document.getElementById('posPendingCount')) { return; }
            fetch(PENDING_PAYMENTS_URL, { headers: { 'Accept': 'application/json' } })
                .then(function (res) { return res.ok ? res.json() : Promise.reject(); })
                .then(function (data) { setPendingCount((data.results || []).length); })
                .catch(function () {});
        }
        function loadPendingList(q, loadingText) {
            const resultsEl = document.getElementById('pendingTransactionsResults');
            if (!resultsEl) { return; }
            resultsEl.innerHTML = '<div class="find-devotee-loading">' + (loadingText || 'Loading…') + '</div>';
            fetchPendingPayments(q).then(function (results) {
                if (results === null) { return; }
                if (!q) { setPendingCount(results.length); }
                if (!results.length && !q) {
                    const stats = document.getElementById('posPendingStats');
                    if (stats) { stats.hidden = true; }
                    document.querySelectorAll('#posPendingChips .pos-chip').forEach(function (c) { c.querySelector('b').textContent = '0'; });
                    resultsEl.innerHTML = PENDING_EMPTY_HTML;
                    return;
                }
                renderPendingResults(results);
            });
        }
        function openPendingView() {
            pendingKind = 'all';
            const input = document.getElementById('pendingTransactionsInput');
            if (input) { input.value = ''; }
            loadPendingList('');
            if (input && window.matchMedia('(min-width: 900px)').matches) { input.focus(); }
        }
        (function () {
            const input = document.getElementById('pendingTransactionsInput');
            const resultsEl = document.getElementById('pendingTransactionsResults');
            const refreshBtn = document.getElementById('posPendingRefreshBtn');
            if (!resultsEl) { return; }

            // Tapping (or Enter/Space on) anywhere in a row opens that transaction — one
            // delegated listener, since the rows are re-rendered on every search.
            function openPendingRow(row) {
                if (row && row.dataset.href) { window.location.href = row.dataset.href; }
            }
            resultsEl.addEventListener('click', function (e) {
                openPendingRow(e.target.closest('.pt-row'));
            });
            resultsEl.addEventListener('keydown', function (e) {
                if (e.key !== 'Enter' && e.key !== ' ') { return; }
                const row = e.target.closest('.pt-row');
                if (row) { e.preventDefault(); openPendingRow(row); }
            });
            if (refreshBtn) {
                refreshBtn.addEventListener('click', function () { loadPendingList(input ? input.value.trim() : ''); });
            }
            if (input) {
                input.addEventListener('input', function () {
                    const q = this.value.trim();
                    clearTimeout(pendingDebounceTimer);
                    pendingDebounceTimer = setTimeout(function () { loadPendingList(q, 'Searching…'); }, 300);
                });
            }
            refreshPendingCount();
            setInterval(function () { if (!document.hidden) { refreshPendingCount(); } }, 60000);
        })();

        function resetPosForm() {
            if (noDetailsActive) { exitNoDetailsMode(false); }
            anonCheckbox.checked = false;
            anonNoDetailsBtn.hidden = true;
            anonNote.hidden = true;
            document.getElementById('posGuestName').value = '';
            document.getElementById('posGuestMobile').value = '';
            document.getElementById('posGuestEmail').value = '';
            document.getElementById('posDetails').value = '';
            amountInput.value = '';
            pledgeAmountInput.value = '';
            pledgeAmountTouched = false;
            if (window.posResetTiers) { window.posResetTiers(); }
            // Whatever pending transaction this page loaded to complete is done (or the
            // operator just hit Clear to abandon it) — the next donation entered is always a
            // fresh one, never a continuation of that donation's id. See currentEditDonationId's
            // own declaration above for why this matters.
            currentEditDonationId = null;
            syncNoteOpen();
            updatePosSummary();
            const editBanner = document.getElementById('posEditBanner');
            if (editBanner && !editBanner.hidden) {
                editBanner.hidden = true;
                const entryTab = document.getElementById('posTabEntry');
                if (entryTab) { entryTab.innerHTML = '<i class="bi bi-plus-circle"></i><span>New</span>'; }
                const pageTitle = document.getElementById('posPageTitle');
                if (pageTitle) { pageTitle.textContent = 'New donation'; }
                try { history.replaceState(null, '', window.location.pathname); } catch (e) {}
            }
            refreshPendingCount();
        }
        // "Add a note" — collapsed until tapped, or open whenever there's already a note.
        function syncNoteOpen(forceOpen) {
            const details = document.getElementById('posDetails');
            const toggle = document.getElementById('posNoteToggle');
            if (!details || !toggle) { return; }
            const open = forceOpen === true || details.value.trim() !== '';
            toggle.closest('.pos-note-section').classList.toggle('open', open);
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        }
        (function () {
            const toggle = document.getElementById('posNoteToggle');
            if (!toggle) { return; }
            toggle.addEventListener('click', function () {
                const section = toggle.closest('.pos-note-section');
                if (section.classList.contains('open') && document.getElementById('posDetails').value.trim() === '') { syncNoteOpen(false); return; }
                syncNoteOpen(true);
                document.getElementById('posDetails').focus();
            });
            window.addEventListener('load', function () {
                syncNoteOpen();
                if (window.posSyncCustomAmount) { window.posSyncCustomAmount(); }
            });
        })();
        document.getElementById('posClearBtn').addEventListener('click', function () {
            resetPosForm();
            document.getElementById('posGuestName').focus();
        });

        // A plain wall clock in the footer — purely cosmetic, no server round-trip.
        function tickPosFooterClock() {
            const dateEl = document.getElementById('posFooterDate');
            const timeEl = document.getElementById('posFooterTime');
            if (!dateEl || !timeEl) { return; }
            const now = new Date();
            dateEl.textContent = now.toLocaleDateString([], { weekday: 'short', day: '2-digit', month: 'short', year: 'numeric' });
            timeEl.textContent = now.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
        }
        tickPosFooterClock();
        setInterval(tickPosFooterClock, 15000);

        function submitGuestDonation(btn, amount, name, emailValue, mobileValue, transactionId, linklySessionId) {
            const today = new Date().toISOString().slice(0, 10);
            const body = new URLSearchParams();
            // Cash and an EFT terminal (card) both confirm the money on the spot, so those record
            // as Completed/Paid immediately. A Bank Transfer claim can't be verified at the
            // counter — it sits Pending until an admin checks the account and approves it,
            // same as the public donation form. Partial Pledge Payments: completing an
            // existing donation uses the ledger's own Completed/Pending vocabulary (not the
            // legacy Paid/Pending one STORE_GUEST_URL still expects for a brand-new donation).
            const isBank = selectedMethod === 'Bank Transfer';
            // Pledge: the whole amount entered IS the pledged total — no payment method and
            // nothing paid yet (insertGuestDonationRecord() writes no ledger row for it).
            const isPledge = selectedMethod === PLEDGE_METHOD && !currentEditDonationId;
            body.set('amount', amount.toFixed(2));
            if (!isPledge) { body.set('payment_method', isBank ? 'Bank' : selectedMethod); }
            body.set('transaction_id', transactionId || '');
            // Links this donation back to its Linkly accreditation ledger row — set only for
            // an EFT Terminal payment (see DonationController::linkLedgerToDonation()).
            if (linklySessionId) { body.set('linkly_session_id', linklySessionId); }

            if (currentEditDonationId) {
                body.set('payment_status', isBank ? 'Pending' : 'Completed');
                // Any correction the operator made to the donor's details while taking this
                // payment is saved on the donation too.
                body.set('donor_name', name);
                body.set('email', emailValue);
                body.set('mobile', mobileValue);
            } else {
                body.set('event_id', EVENT_ID);
                // Completing an existing Pending/Pledge/Partially Paid donation has no
                // tiered-option breakdown to save (that's only ever set at creation) —
                // selections_json only ever applies when creating a brand new donation.
                body.set('selections_json', JSON.stringify(selections));
                body.set('payment_status', isPledge ? 'Pledge' : (isBank ? 'Pending' : 'Paid'));
                body.set('donor_name', name);
                body.set('donation_date', today);
                body.set('email', emailValue);
                body.set('mobile', mobileValue);
                body.set('is_anonymous', isAnonymousDonation() ? '1' : '0');
                body.set('purpose', purposeValue);
                body.set('purpose_details', document.getElementById('posDetails').value);
                // Partial Pledge Payments at creation — only sent when it's actually more
                // than the amount being paid now (the field mirrors amount otherwise, so
                // there's nothing to override).
                const pledgeAmountVal = parseFloat((pledgeAmountInput.value || '').trim()) || 0;
                if (!isBank && !isPledge && pledgeAmountVal > amount) { body.set('pledge_amount', pledgeAmountVal.toFixed(2)); }
            }

            // Completing an existing Pending/Pledge/Partially Paid transaction (reached via
            // the Current Period Transactions pane or the Pending Transactions popup) records
            // a new payment event against that same donation through
            // admin.donations.completeGuestPendingPayment instead of creating a new donation
            // or overwriting the existing one — DonationController::completeGuestPendingPayment()
            // has the same JSON-response shape as storeGuestDonation() so this fetch()-based
            // flow can target either one interchangeably.
            const targetUrl = currentEditDonationId ? COMPLETE_PAYMENT_URL : STORE_GUEST_URL;

            fetch(targetUrl, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': CSRF_TOKEN, 'Accept': 'application/json', 'Content-Type': 'application/x-www-form-urlencoded' },
                body: body.toString(),
            })
                .then(function (res) { return res.json().then(function (data) { return { status: res.status, data: data }; }); })
                .then(function (result) {
                    btn.disabled = false;
                    if (result.status >= 200 && result.status < 300 && result.data.success) {
                        if (currentEditDonationId) {
                            // The completed row no longer matches PosDonationController::show()'s
                            // own Pending-only ?edit_id lookup — a plain reload back to the bare
                            // POS URL drops the now-stale banner/prefill and refreshes the
                            // Current Period Transactions list to reflect it.
                            showToast('Saved — ' + CURRENCY_CODE + ' ' + amount.toFixed(2));
                            window.location.href = window.location.pathname;
                            return;
                        }
                        // Cash/Bank Transfer aren't verified on the spot by a terminal, so they
                        // get a clear center-screen confirmation instead of the quieter corner
                        // toast (EFT Terminal already has its own on-screen confirmation —
                        // the terminal prompt/receipt view — so they keep the toast).
                        if (selectedMethod === 'Cash' || selectedMethod === 'Bank Transfer' || isPledge) {
                            showPosConfirm({
                                amount: amount, currency: CURRENCY_CODE, email: emailValue,
                                pending: selectedMethod === 'Bank Transfer',
                                pledge: isPledge,
                            });
                        } else {
                            const pendingNote = selectedMethod === 'Bank Transfer' ? ' (Pending)' : '';
                            showToast('Saved — ' + CURRENCY_CODE + ' ' + amount.toFixed(2) + pendingNote);
                        }
                        resetPosForm();
                        document.getElementById('posGuestName').focus();
                    } else {
                        showToast(result.data.message || 'Failed to save.', true);
                    }
                })
                .catch(function () {
                    btn.disabled = false;
                    showToast('Network error — please try again.', true);
                });
        }

        document.getElementById('posSaveBtn').addEventListener('click', function () {
            const amount = parseFloat((amountInput.value || '').trim());
            if (!amount || amount <= 0) { showToast('Enter a valid amount.', true); return; }

            const name = document.getElementById('posGuestName').value.trim();
            if (!name) { showToast('Enter the donor name.', true); return; }

            const emailValue = document.getElementById('posGuestEmail').value.trim();
            if (REQUIRE_EMAIL && !emailValue) { showToast('Enter the donor email.', true); return; }

            const mobileValue = document.getElementById('posGuestMobile').value.trim();
            if (REQUIRE_MOBILE && !mobileValue) { showToast('Enter the donor mobile number.', true); return; }

            const btn = this;

            // EFT Terminal charges the physical/virtual PIN pad and waits for the donor to
            // tap/insert their card before recording anything — a declined or failed
            // transaction never reaches storeGuestDonation() at all. Runs as start-then-poll
            // (not one blocking call) so the terminal's live prompts ("ENTER PIN", etc.,
            // fed by Linkly's webhook postbacks) can actually reach the screen.
            if (selectedMethod === 'EFT Terminal') {
                if (amount < EFT_MINIMUM_AMOUNT) {
                    showToast('Minimum Card amount is ' + CURRENCY_CODE + ' ' + EFT_MINIMUM_AMOUNT.toFixed(2) + '.', true);
                    return;
                }
                const selectedTerminal = defaultTerminal();
                if (!selectedTerminal || !selectedTerminal.paired) {
                    // Deliberately not embedding currentTerminalLabel() here — a terminal's own
                    // label can carry a provider's brand name (as "mx51 Certification Terminal"
                    // did), which has no place leaking into a customer-facing error. Matches the
                    // server's own certification-required wording (SCITX01).
                    showToast('No active pairings found — check the terminal picker.', true);
                    return;
                }
                btn.disabled = true;

                // Partial Pledge Payments at creation — see submitGuestDonation()'s identical
                // computation. Empty/0 (never sent) while completing an existing donation,
                // since the field is hidden and cleared in that case.
                const eftPledgeAmount = parseFloat((pledgeAmountInput.value || '').trim()) || 0;

                if (selectedTerminal.provider === 'cba_sci') {
                    activeEftProvider = 'cba_sci';
                    sciPaymentFlow.start(btn, {
                        clientRef: newClientRef(),
                        amount: amount,
                        name: name,
                        email: emailValue,
                        mobile: mobileValue,
                        purpose: purposeValue,
                        purposeDetails: document.getElementById('posDetails').value,
                        terminalId: selectedTerminal.id,
                        // Completing an existing Pending donation — see CbaSciController::
                        // createRecordIfApprovedAndUnrecorded()'s own branch on this. Reads the
                        // MUTABLE currentEditDonationId, not the page-load IS_EDITING/EDIT_DONATION
                        // consts — otherwise every later payment this same page session ever
                        // takes keeps re-targeting the first pending donation it completed.
                        editDonationId: currentEditDonationId,
                        pledgeAmount: eftPledgeAmount > amount ? eftPledgeAmount : null,
                    });
                    return;
                }

                startOrResumeEftPurchase(btn, {
                    clientRef: newClientRef(),
                    amount: amount,
                    name: name,
                    email: emailValue,
                    mobile: mobileValue,
                    pledgeAmount: eftPledgeAmount > amount ? eftPledgeAmount : null,
                    // Sent on to startEftCharge() too (not just kept for submitGuestDonation
                    // later) so the server can save the donation itself if the browser never
                    // gets the chance to — see createDonationIfApprovedPurchaseUnrecorded().
                    purpose: purposeValue,
                    purposeDetails: document.getElementById('posDetails').value,
                    // Completing an existing Pending donation — threaded through to
                    // startEftCharge()'s own identical field. See the cba_sci branch above for
                    // why this reads currentEditDonationId, not IS_EDITING/EDIT_DONATION.
                    editDonationId: currentEditDonationId,
                });
                return;
            }

            btn.disabled = true;
            submitGuestDonation(btn, amount, name, emailValue, mobileValue, '', '');
        });

        // Shared by a fresh Pay click and the "Resume" recovery banner — an existing,
        // not-yet-finished attempt (passed in by resumeEftAttempt()) always wins over
        // starting a brand new one, so a re-clicked Pay button or a page reload mid-payment
        // never starts a second Linkly session for the same checkout.
        function startOrResumeEftPurchase(btn, freshAttempt) {
            const attempt = loadEftAttempt() || freshAttempt;
            saveEftAttempt(attempt);

            eftPollCancelled = false;
            eftCurrentSessionId = null;
            eftConsecutiveTransientErrors = 0;
            showEftModal(attempt.amount);
            const startBody = new URLSearchParams();
            startBody.set('event_id', EVENT_ID);
            startBody.set('amount', attempt.amount.toFixed(2));
            startBody.set('client_ref', attempt.clientRef);
            startBody.set('donor_name', attempt.name || '');
            startBody.set('email', attempt.email || '');
            startBody.set('mobile', attempt.mobile || '');
            startBody.set('purpose', attempt.purpose || '');
            startBody.set('purpose_details', attempt.purposeDetails || '');
            startBody.set('is_anonymous', isAnonymousDonation() ? '1' : '0');
            if (attempt.editDonationId) { startBody.set('edit_donation_id', attempt.editDonationId); }
            if (attempt.pledgeAmount) { startBody.set('pledge_amount', attempt.pledgeAmount.toFixed(2)); }
            const startTerminal = defaultTerminal();
            if (startTerminal) { startBody.set('terminal_id', startTerminal.id); }

            fetch(EFT_CHARGE_START_URL, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': CSRF_TOKEN, 'Accept': 'application/json', 'Content-Type': 'application/x-www-form-urlencoded' },
                body: startBody.toString(),
            })
                .then(function (res) { return res.json().then(function (data) { return { status: res.status, data: data }; }); })
                .then(function (result) {
                    if (!(result.status >= 200 && result.status < 300 && result.data.success)) {
                        btn.disabled = false;
                        hideEftModal();
                        showToast(result.data.message || 'Could not start the terminal transaction.', true);
                        return;
                    }
                    eftCurrentSessionId = result.data.session_id;
                    pollEftTransaction(result.data.session_id, btn, attempt.amount, attempt.name, attempt.email, attempt.mobile, Date.now());
                })
                .catch(function () {
                    btn.disabled = false;
                    hideEftModal();
                    showToast('Could not reach the EFT terminal — please try again.', true);
                });
        }

        // Set true by the modal's Cancel button — checked at the top of every poll tick so
        // an abandoned wait actually stops instead of continuing in the background.
        let eftPollCancelled = false;
        // The in-flight transaction's session id, so the Cancel button can tell Linkly to
        // actually cancel it (via cancelEftCharge -> LinklyEftService::cancel(), a sendkey
        // "0" to the terminal) rather than only dismissing the modal locally.
        let eftCurrentSessionId = null;
        document.getElementById('eftModalCancelBtn').addEventListener('click', function () {
            if (activeEftProvider !== 'linkly') { return; }
            const sessionId = eftCurrentSessionId;

            // Nothing has actually started on the terminal yet — safe to just abandon
            // locally, nothing to reconcile.
            if (!sessionId) {
                eftPollCancelled = true;
                clearEftAttempt();
                hideEftModal();
                document.getElementById('posSaveBtn').disabled = false;
                showToast('Payment cancelled.', true);
                return;
            }

            // Deliberately does NOT set eftPollCancelled / hide the modal / clear the
            // attempt yet. A previous version did this unconditionally, which caused a real
            // incident: the terminal rejected the cancel (it had already moved past that
            // step) but the browser had already stopped watching, so the transaction went on
            // to be approved with no donation ever recorded for the charge. Only a CONFIRMED
            // cancel is allowed to stop the poll loop below; on failure the already-scheduled
            // poll keeps running and will still catch the real approved/declined outcome.
            const cancelBtn = this;
            cancelBtn.disabled = true;
            setEftModalStatus(['Cancelling…'], 'pending');

            fetch(EFT_CHARGE_CANCEL_URL_BASE + '/' + encodeURIComponent(sessionId) + '?event_id=' + encodeURIComponent(EVENT_ID), {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': CSRF_TOKEN, 'Accept': 'application/json' },
            })
                .then(function (res) { return res.json(); })
                .then(function (data) {
                    cancelBtn.disabled = false;
                    if (data.success) {
                        eftPollCancelled = true;
                        clearEftAttempt();
                        hideEftModal();
                        document.getElementById('posSaveBtn').disabled = false;
                        showToast('Cancelled on the terminal.');
                    } else {
                        showToast(data.message || 'Could not cancel — the transaction may still complete. Please wait for the result.', true);
                    }
                })
                .catch(function () {
                    cancelBtn.disabled = false;
                    showToast('Could not reach the terminal to cancel — the transaction may still complete. Please wait for the result.', true);
                });
        });

        // Polls every ~1.2s for up to ~3 minutes (matching Linkly's own pairing/transaction
        // window guidance) — each response carries the PIN pad's current display text (if
        // any arrived via webhook since the last poll) and, once the terminal finishes,
        // the final approved/declined result.
        // Error Recovery — Exponential Back Off (Core Payments accreditation requirement
        // 1.2.1/1.2.2): a 408 or 500-599 response (or a network-level failure reaching
        // Linkly at all) backs off exponentially — 1.2s, 2.4s, 4.8s, ... capped at 30s —
        // instead of hammering Linkly at the normal ~1.2s cadence, to avoid undue load on
        // their backend while an outage clears. Resets to the normal cadence the moment a
        // non-transient response comes back (in-progress, approved, declined, whatever).
        let eftConsecutiveTransientErrors = 0;
        function eftNextPollDelay(wasTransientError) {
            if (!wasTransientError) {
                eftConsecutiveTransientErrors = 0;
                return 1200;
            }
            eftConsecutiveTransientErrors++;
            return Math.min(1200 * Math.pow(2, eftConsecutiveTransientErrors), 30000);
        }

        function pollEftTransaction(sessionId, btn, amount, name, emailValue, mobileValue, startedAt) {
            if (eftPollCancelled) { return; }

            // This local ~60-second guard just stops the browser polling forever — it does
            // NOT clear the saved attempt, and startOrResumeEftPurchase() always resumes an
            // existing attempt rather than starting a new one, so clicking Pay again here is
            // safe (it re-attaches to this same Linkly session instead of double-charging).
            // Matches mx51's own 60-second recommendation (SCIREC03) for how long a POS should
            // wait before surfacing a recovery prompt, applied here too for consistency across
            // both providers — three minutes was too long to leave an operator waiting on a
            // busy day. The server independently reaches the same "unknown" conclusion around
            // 200s in pollEftCharge() if this client-side guard is somehow bypassed.
            if (Date.now() - startedAt > 60000) {
                btn.disabled = false;
                setEftModalStatus(['No response from the terminal yet', 'Press Pay to keep checking — this will not charge twice'], 'error');
                setTimeout(hideEftModal, 2200);
                showToast('No final result yet — press Pay to keep checking (safe, will not double-charge).', true);
                return;
            }

            const statusUrl = EFT_CHARGE_STATUS_URL_BASE + '/' + encodeURIComponent(sessionId) + '?event_id=' + encodeURIComponent(EVENT_ID);
            fetch(statusUrl, { headers: { 'Accept': 'application/json' } })
                .then(function (res) { return res.json(); })
                .then(function (data) {
                    if (eftPollCancelled) { return; }

                    if (data.display && data.display.length) {
                        setEftModalStatus(data.display, 'pending');
                    }
                    updateEftModalKeys(data.done ? null : data.controls, sessionId);
                    if (!data.done) {
                        setTimeout(function () {
                            pollEftTransaction(sessionId, btn, amount, name, emailValue, mobileValue, startedAt);
                        }, eftNextPollDelay(!!data.transient_error));
                        return;
                    }
                    if (data.success) {
                        // A genuine final answer — this checkout attempt is over either way,
                        // so the next Pay click must start a fresh one, not resume this.
                        clearEftAttempt();
                        setEftModalStatus(['PAYMENT APPROVED', data.auth_code ? 'Auth ' + data.auth_code : 'Saving donation…'], 'success');
                        setTimeout(hideEftModal, 1200);
                        submitGuestDonation(btn, amount, name, emailValue, mobileValue, data.rrn || data.auth_code || '', sessionId);
                    } else if (data.payment_status === 'unknown') {
                        // Per Linkly's Core Payments recovery requirement: never treat this as
                        // a decline, and never let it look "safe to just try again" without
                        // the resume mechanism — so the attempt stays saved for a real resume.
                        setEftModalStatus(['RESULT UNKNOWN', 'Check the terminal/bank statement, then press Pay to resume checking'], 'error');
                        setTimeout(hideEftModal, 2600);
                        btn.disabled = false;
                        showToast(data.message || 'No final result was received — check before retrying.', true);
                    } else {
                        clearEftAttempt();
                        setEftModalStatus(['PAYMENT DECLINED', data.message || ''], 'error');
                        setTimeout(hideEftModal, 1800);
                        btn.disabled = false;
                        showToast(data.message || 'Card declined.', true);
                    }
                })
                .catch(function () {
                    // A single failed poll isn't fatal — try again rather than abandoning a
                    // transaction that may still complete on the terminal, backing off
                    // exponentially the same as a 408/500-599 response from the server.
                    setTimeout(function () {
                        pollEftTransaction(sessionId, btn, amount, name, emailValue, mobileValue, startedAt);
                    }, eftNextPollDelay(true));
                });
        }

        // Power Fail Recovery (Core Payments accreditation requirement 4.1.2): the status GET
        // must be performed automatically at startup — not wait for the operator to notice
        // and click something. PENDING_EFT_RECOVERY (from the server, see
        // PosDonationController::show()) is the authoritative source: a real power failure
        // can take the browser tab itself with it, and sessionStorage dies with that tab —
        // only the server's own ledger is guaranteed to still know about an unfinished
        // transaction, from any device that reopens this page. sessionStorage's own
        // loadEftAttempt() is kept only as a fallback for the lighter "same tab, page
        // refreshed" case if the server-side row has somehow already gone terminal.
        document.addEventListener('DOMContentLoaded', function () {
            const banner = document.getElementById('eftResumeBanner');
            if (!banner) { return; }

            if (PENDING_EFT_RECOVERY) {
                const p = PENDING_EFT_RECOVERY;
                document.getElementById('eftResumeBannerText').textContent =
                    'Checking a previous Card payment (' + CURRENCY_CODE + ' ' + p.amount.toFixed(2) + ' for ' + p.name + ') that did not finish…';
                banner.style.display = 'flex';
                document.getElementById('eftResumeBannerBtn').style.display = 'none';
                document.getElementById('eftResumeBannerDismissBtn').addEventListener('click', function () {
                    banner.style.display = 'none';
                    eftPollCancelled = true;
                    clearEftAttempt();
                });

                const btn = document.getElementById('posSaveBtn');
                btn.disabled = true;
                // The server already knows the real Linkly session id — no need to call
                // startEftCharge() again at all, just resume polling it directly.
                eftPollCancelled = false;
                eftCurrentSessionId = p.sessionId;
                eftConsecutiveTransientErrors = 0;
                saveEftAttempt({ clientRef: p.clientRef, amount: p.amount, name: p.name, email: p.email, mobile: p.mobile, purpose: p.purpose, purposeDetails: p.purposeDetails });
                showEftModal(p.amount);
                pollEftTransaction(p.sessionId, btn, p.amount, p.name, p.email, p.mobile, Date.now());
                return;
            }

            const attempt = loadEftAttempt();
            if (attempt) {
                document.getElementById('eftResumeBannerText').textContent =
                    'Checking a previous Card payment (' + CURRENCY_CODE + ' ' + Number(attempt.amount).toFixed(2) + ' for ' + attempt.name + ') that did not finish…';
                banner.style.display = 'flex';
                document.getElementById('eftResumeBannerBtn').style.display = 'none';
                document.getElementById('eftResumeBannerDismissBtn').addEventListener('click', function () {
                    banner.style.display = 'none';
                    eftPollCancelled = true;
                    clearEftAttempt();
                });

                const btn = document.getElementById('posSaveBtn');
                btn.disabled = true;
                startOrResumeEftPurchase(btn, attempt);
                return;
            }

            // CBA Smart Terminal has no server-authoritative recovery query yet (unlike
            // PENDING_EFT_RECOVERY above) — this same-tab-refresh fallback is all that's
            // wired up for it so far.
            const sciBtn = document.getElementById('posSaveBtn');
            activeEftProvider = 'cba_sci';
            if (!sciPaymentFlow.resumeFromStorage(sciBtn)) {
                activeEftProvider = null;
            }
        });
    </script>

    @include('admin.partials.eft-terminal-settings-modal')
    <script>
        // Card terminal page: loads the settings page on first open. If anything was changed
        // in it, leaving the page reloads the counter so its terminal list / Card method
        // reflect the change (just looking at it never reloads, so a half-typed donation
        // isn't lost).
        (function () {
            const frame = document.getElementById('posTerminalFrame');
            if (!frame) { return; }
            const url = @json(route('admin.eft-terminals.index')) + '?embedded=1';
            let wasOpen = false, changed = false, loads = 0;
            frame.addEventListener('load', function () {
                if (frame.src === 'about:blank') { return; }
                loads++;
                if (loads > 1) { changed = true; }
                try {
                    const doc = frame.contentDocument;
                    ['submit', 'change', 'click'].forEach(function (ev) {
                        doc.addEventListener(ev, function (e) {
                            if (ev !== 'click' || (e.target.closest && e.target.closest('button, [type=submit], a[href]'))) { changed = true; }
                        }, true);
                    });
                } catch (e) { changed = true; }
            });
            window.posOnTerminalView = function (open) {
                if (open && frame.getAttribute('src') === 'about:blank') { frame.src = url; }
                if (wasOpen && !open && changed) { window.location.reload(); }
                wasOpen = open;
            };
            // Everything else on the page that used to open the popup now opens this page.
            window.openEftTerminalSettingsModal = function () { window.showPosView('terminal'); };
        })();
    </script>

    @if(!$canSettleCash && $posHistoryDays)
    <script>
        // Counter staff's Transactions page: fetched fresh each time it's opened, so it
        // includes what was recorded since the page loaded.
        window.posOnTillOpen = function () {
            const bodyEl = document.getElementById('posRecentBody');
            if (!bodyEl) { return; }
            bodyEl.style.opacity = '0.5';
            fetch(@json(route('admin.events.pos.recent-transactions', $event->event_id)), { headers: { 'Accept': 'text/html' } })
                .then(function (res) { return res.ok ? res.text() : Promise.reject(); })
                .then(function (html) { bodyEl.innerHTML = html; bodyEl.style.opacity = '1'; })
                .catch(function () { bodyEl.style.opacity = '1'; });
        };
    </script>
    @endif
    @if($canSettleCash)
    @php
        // Built as a plain variable rather than inline inside @json() below — an array
        // literal with nested ['key'] syntax inside @json()'s own argument trips up Blade's
        // bracket-balance check (see the identical $pendingEftRecoveryForJs pattern earlier
        // on this same page for the same reason).
        $settleTillPaneUrl = route('admin.cash-settlement.pane', ['scope' => 'event', 'event_id' => $event->event_id, 'context' => 'pos']);
    @endphp
    <script>
        // Settle Till — a full replacement view (opened from the Account menu), not a
        // popup. Re-fetches the whole widget fresh every time it's opened (the page's own
        // last-load markup would otherwise keep showing a stale "Current Period
        // Transactions" snapshot, missing anything recorded since from another station or
        // the public donation page).
        (function () {
            const entryView = document.getElementById('posEntryView');
            const settleView = document.getElementById('posSettleTillView');
            const bodyEl = document.getElementById('posSettleTillBody');
            const menuBtn = document.getElementById('posSettleTillMenuBtn');
            const backBtn = document.getElementById('posSettleTillBackBtn');
            if (!entryView || !settleView || !bodyEl) { return; }
            const paneUrl = @json($settleTillPaneUrl);

            function refreshSettleTillPane() {
                bodyEl.style.opacity = '0.5';
                fetch(paneUrl, { headers: { 'Accept': 'text/html' } })
                    .then(function (res) { return res.ok ? res.text() : Promise.reject(); })
                    .then(function (html) {
                        bodyEl.innerHTML = html;
                        bodyEl.style.opacity = '1';
                        // A <script> tag set via innerHTML never executes on its own (by
                        // design) — recreating each one as a fresh element and swapping it
                        // in is the standard way to force it to run, which is what wires up
                        // the pane's own search/settle-form JS again on the freshly
                        // fetched markup.
                        bodyEl.querySelectorAll('script').forEach(function (oldScript) {
                            const newScript = document.createElement('script');
                            Array.from(oldScript.attributes).forEach(function (attr) { newScript.setAttribute(attr.name, attr.value); });
                            newScript.textContent = oldScript.textContent;
                            oldScript.replaceWith(newScript);
                        });
                    })
                    .catch(function () {
                        bodyEl.style.opacity = '1';
                        showToast('Could not refresh — showing the last loaded figures.', true);
                    });
            }

            // The Till button in the bar opens this view through showPosView(), which calls
            // this hook so the figures are always fetched fresh.
            window.posOnTillOpen = refreshSettleTillPane;
            if (backBtn) {
                backBtn.addEventListener('click', function () { window.showPosView('entry'); });
            }
        })();
    </script>
    @endif

    {{-- This page is a classic form POST + redirect for Settle Till (unlike the AJAX-driven
         donation/EFT flows above), so its result only ever reaches the browser as a session
         flash — reused through the same corner toast() every other confirmation on this
         page already uses, rather than a different-looking banner just for this one form. --}}
    @if(session('success') || session('error'))
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            showToast(@json(session('success', session('error'))), {{ session('error') ? 'true' : 'false' }});
        });
    </script>
    @endif
@include('partials.session-timeout')
</body>
</html>
