{{-- Card payment window: a copy of the ticket counter's (admin/ticket-pos) markup and
     styles, so card payments look and behave the same. Driven by the counter's own script. --}}
@if($withStyles ?? true)
<style>
    .et-eft { --white:#fff; --cream:#F1F5F9; --border:#E2E8F0; --text-primary:#0F172A; --text-secondary:#64748B; --gold:#2563EB; --gold-hover:#1D4ED8; --radius-sm:10px; --radius-md:12px; --radius-lg:16px; }
        .eft-modal-overlay { position: fixed; inset: 0; background: rgba(31,42,55,0.55); z-index: 1000; display: none; align-items: center; justify-content: center; padding: 20px; }
        .eft-modal-overlay.active { display: flex; }
        .eft-modal { background: var(--white); border-radius: var(--radius-lg); width: 100%; max-width: 460px; max-height: calc(100vh - 40px); box-shadow: 0 24px 60px rgba(0,0,0,0.35); overflow: hidden; text-align: center; display: flex; flex-direction: column; position: relative; }
        @property --eft-chase-angle { syntax: '<angle>'; inherits: false; initial-value: 0deg; }
        .eft-modal::before {
            content: ''; position: absolute; inset: 0; border-radius: inherit; padding: 3px;
            background: conic-gradient(from var(--eft-chase-angle, 0deg), transparent 0deg, var(--gold) 70deg, transparent 150deg, transparent 360deg);
            -webkit-mask: linear-gradient(#000 0 0) content-box, linear-gradient(#000 0 0);
            -webkit-mask-composite: xor;
            mask: linear-gradient(#000 0 0) content-box, linear-gradient(#000 0 0);
            mask-composite: exclude;
            opacity: 0; pointer-events: none; z-index: 5;
        }
        .eft-modal:has(.eft-modal-status-box.pending)::before {
            opacity: 1; animation: eftBorderChase 2.4s linear infinite;
        }
        @keyframes eftBorderChase { to { --eft-chase-angle: 360deg; } }
        {{-- Header colour reacts to #eftModalStatusBox's own state class (already toggled by the
             existing, untouched polling JS) via :has() — blue while in progress, green once
             approved, red once declined. Zero JS changes needed. --}}
        .eft-modal-header { background: radial-gradient(ellipse at top right, rgba(255,255,255,0.18), transparent 60%), linear-gradient(135deg, #a70918 0%, #d95f6b 100%); color: white; padding: 18px 20px; font-weight: 800; letter-spacing: 0.06em; font-size: 0.95rem; text-transform: uppercase; flex-shrink: 0; }
        .eft-modal:has(.eft-modal-status-box.success) .eft-modal-header { background: radial-gradient(ellipse at top right, rgba(255,255,255,0.18), transparent 60%), linear-gradient(135deg, #12b76a 0%, #039855 100%); }
        .eft-modal:has(.eft-modal-status-box.error) .eft-modal-header { background: radial-gradient(ellipse at top right, rgba(255,255,255,0.14), transparent 60%), linear-gradient(135deg, #F04438 0%, #D92D20 55%, #B42318 100%); }
        .eft-modal-header-icon-error, .eft-modal-header-title-error { display: none; }
        .eft-modal:has(.eft-modal-status-box.error) .eft-modal-header-icon-default, .eft-modal:has(.eft-modal-status-box.error) .eft-modal-header-title-default { display: none; }
        .eft-modal:has(.eft-modal-status-box.error) .eft-modal-header-icon-error, .eft-modal:has(.eft-modal-status-box.error) .eft-modal-header-title-error { display: inline-block; }
        {{-- min-height:0 is the flexbox gotcha fix — without it a flex child never actually
             shrinks to scroll, it just overflows its parent instead, which is exactly how a
             long Action Framework response (mx51's "13.37" full-element test case among them)
             used to push the whole modal past the viewport instead of scrolling internally. --}}
        .eft-modal-body { padding: 22px 22px 20px; overflow-y: auto; min-height: 0; }
        .eft-modal-amount { font-family: 'Inter', sans-serif; font-variant-numeric: tabular-nums; font-size: 2.4rem; font-weight: 700; color: var(--text-primary); margin-bottom: 14px; }
        .eft-modal-status-box { background: var(--cream); border: 2px solid var(--border); border-radius: var(--radius-md); padding: 16px; min-height: 72px; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 6px; margin-bottom: 16px; transition: background-color .15s, border-color .15s; }
        .eft-modal-status-box.success { background: rgba(16,185,129,0.08); border-color: rgba(16,185,129,0.4); }
        .eft-modal-status-box.error { background: #FEF3F2; border-color: #FEE4E2; flex-direction: row; justify-content: flex-start; text-align: left; }
        {{-- A pulsing card icon (like a contactless tap) instead of a plain spinning ring — this
             is specifically a payment being processed, not a generic "loading" moment. --}}
        .eft-modal-payment-anim { display: none; flex-direction: column; align-items: center; gap: 6px; margin: 0 auto 4px; }
        .eft-modal-status-box.pending .eft-modal-payment-anim { display: flex; }
        .eft-modal-payment-anim i { font-size: 1.3rem; color: var(--gold-hover); }
        .eft-modal-payment-anim-dots { display: flex; gap: 5px; }
        .eft-modal-payment-anim-dot { width: 6px; height: 6px; border-radius: 50%; background: var(--gold-hover); opacity: 0.3; animation: eftDotPulse 1.2s ease-in-out infinite; }
        .eft-modal-payment-anim-dot:nth-child(2) { animation-delay: 0.2s; }
        .eft-modal-payment-anim-dot:nth-child(3) { animation-delay: 0.4s; }
        @keyframes eftDotPulse { 0%, 80%, 100% { opacity: 0.3; transform: scale(0.8); } 40% { opacity: 1; transform: scale(1.2); } }
        .eft-modal-status-icon { font-size: 2rem; margin-bottom: 2px; display: none; }
        .eft-modal-status-box.success .eft-modal-status-icon.icon-success { display: block; color: var(--success); }
        .eft-modal-status-box.error .eft-modal-status-icon.icon-error { display: flex; align-items: center; justify-content: center; margin: 0; flex-shrink: 0; width: 38px; height: 38px; border-radius: 50%; background: #F04438; color: #fff; font-size: 1.05rem; }
        .eft-modal-status-divider { display: none; width: 2px; align-self: stretch; background: #FECDCA; margin: 0 12px; flex-shrink: 0; }
        .eft-modal-status-box.error .eft-modal-status-divider { display: block; }
        .eft-modal-status-text { display: contents; }
        .eft-modal-status-box.error .eft-modal-status-text { display: flex; flex-direction: column; gap: 2px; }
        .eft-modal-status-line { font-weight: 700; font-size: 1.05rem; color: var(--text-primary); letter-spacing: 0.02em; }
        .eft-modal-status-box.success .eft-modal-status-line { color: var(--success); }
        .eft-modal-status-box.error .eft-modal-status-line { text-align: left; color: #D92D20; }
        .eft-modal-decline-hint { display: none; color: #667085; font-size: 0.88rem; line-height: 1.5; margin: 12px 0 0; }
        .eft-modal:has(.eft-modal-status-box.error):not(:has(.eft-modal-status-box.status-cancelled)) .eft-modal-decline-hint { display: block; }
        .eft-modal-cancel-btn { width: 100%; padding: 14px; border-radius: var(--radius-sm); border: 2px solid var(--border); background: var(--white); color: var(--text-secondary); font-weight: 700; font-size: 0.95rem; }
        .eft-modal-cancel-btn:active { background: var(--cream); }
        .eft-modal-cancel-btn:disabled { opacity: 0.5; cursor: not-allowed; }
        .eft-modal:has(.eft-modal-status-box.error) .eft-modal-cancel-btn { background: linear-gradient(135deg, #1570EF, #0560D8); color: #fff; border: none; }
        .eft-modal:has(.eft-modal-status-box.error) .eft-modal-cancel-btn:active { filter: brightness(0.92); }
        .eft-modal-keys { display: none; gap: 10px; margin-bottom: 12px; flex-wrap: wrap; }
        .eft-modal-keys.active { display: flex; }
        .eft-modal-key-btn { flex: 1 1 auto; min-width: 90px; padding: 13px 10px; border-radius: var(--radius-sm); border: 2px solid transparent; font-weight: 700; font-size: 0.95rem; color: #fff; }
        .eft-modal-key-btn:active { filter: brightness(0.92); }
        .eft-modal-key-btn.key-ok, .eft-modal-key-btn.key-yes, .eft-modal-key-btn.key-authorise { background: var(--success); }
        .eft-modal-key-btn.key-no { background: var(--error); }

        /* CBA Smart Terminal (mx51 SCI) — dynamic Action Framework elements, rendered from
           whatever pos_instructions the terminal sends for this step (text/button/input/
           image), never a fixed set like the Linkly soft-keys above. */
        .sci-af-row { display: flex; gap: 8px 12px; flex-wrap: wrap; align-items: center; margin-bottom: 8px; }
        .sci-af-row:last-child { margin-bottom: 0; }
        .sci-af-text { font-size: 0.88rem; color: var(--text-secondary); text-align: left; }
        .sci-af-btn { flex: 1 1 auto; min-width: 90px; padding: 10px 10px; border-radius: var(--radius-sm); border: 2px solid #1570EF; font-weight: 700; font-size: 0.88rem; color: #1570EF; background: var(--white); }
        .sci-af-btn:active { background: #EFF6FF; }
        {{-- flex-wrap lets a long label (mx51's own test fields can be verbose, e.g.
             "Input 1 (input_name_1_...)") drop to its own line above the input instead of
             forcing the row wider than the modal. --}}
        .sci-af-input-wrap { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 8px; flex: 1 1 100%; }
        .sci-af-input-label { font-size: 0.8rem; color: var(--text-secondary); }
        .sci-af-input { flex: 1 1 160px; min-width: 120px; padding: 9px 12px; border-radius: var(--radius-sm); border: 2px solid var(--border); font-size: 0.88rem; }
        {{-- Capped height — mx51's own supplied branding image is a real `type: 'image'`
             element rendered like any other, not a locally bundled logo; without a height cap
             it could render at an arbitrarily large natural size. --}}
        .sci-af-image { max-width: 100%; max-height: 64px; display: block; margin: 6px auto; border-radius: var(--radius-sm); }
        .sci-af-details { text-align: left; font-size: 0.78rem; color: var(--text-secondary); line-height: 1.45; }
        #eftModalActionFramework { margin-bottom: 10px; }

        /* Manual recovery override — CBA SCI has no cancel API, so once a transaction has
           actually started, "Cancel" is replaced by an honest "confirm the real outcome"
           prompt instead of pretending the payment can be stopped mid-flight. */
        {{-- Deliberately plain — an amber "unknown" icon, a question, Yes/No — not styled as a
             decline (it isn't one: the whole point is that the real outcome is still unknown). --}}
        .eft-modal-override-icon { width: 48px; height: 48px; border-radius: 50%; background: #F2A900; color: #fff; font-size: 1.35rem; display: flex; align-items: center; justify-content: center; margin: 4px auto 12px; }
        .eft-modal-override-title { font-weight: 800; font-size: 1.1rem; color: var(--text-primary); margin-bottom: 8px; }
        .eft-modal-override-subtitle { font-size: 0.88rem; color: var(--text-secondary); margin-bottom: 16px; }
        .eft-modal-override-actions { display: flex; gap: 10px; margin-bottom: 10px; justify-content: center; }
        .eft-override-btn { flex: 0 1 110px; padding: 11px 10px; border-radius: var(--radius-sm); border: 1.5px solid var(--border); background: var(--white); font-weight: 700; font-size: 0.9rem; color: var(--text-primary); }
        .eft-override-btn:active { background: var(--cream); }
        .eft-override-btn:disabled { opacity: 0.5; cursor: not-allowed; }
        .eft-modal-override-saving { font-weight: 700; font-size: 1rem; color: var(--text-secondary); margin: 10px 0; }
        .eft-modal-countdown { font-size: 0.68rem; color: var(--text-secondary); margin: 8px 0 0; text-align: center; }
        .eft-modal:has(.eft-modal-override:not([hidden])) .eft-modal-countdown { display: none; }
        {{-- The override is a genuinely different moment from a decline (mx51's own prompt
             literally asks whether it went through — the outcome is unknown, not negative), so
             none of the "Payment Declined" branding (header text/icon swap, big X, decline hint)
             applies here even though the status box also uses the 'error' tint for both. These
             rules win over the .error-driven ones above whenever the override is visible. --}}
        .eft-modal:has(.eft-modal-override:not([hidden])) .eft-modal-header { background: radial-gradient(ellipse at top right, rgba(255,255,255,0.18), transparent 60%), linear-gradient(135deg, #a70918 0%, #d95f6b 100%); }
        .eft-modal:has(.eft-modal-override:not([hidden])) .eft-modal-header-title-error, .eft-modal:has(.eft-modal-override:not([hidden])) .eft-modal-header-icon-error { display: none; }
        .eft-modal:has(.eft-modal-override:not([hidden])) .eft-modal-header-title-default, .eft-modal:has(.eft-modal-override:not([hidden])) .eft-modal-header-icon-default { display: inline-block; }
        .eft-modal:has(.eft-modal-override:not([hidden])) .eft-modal-status-box, .eft-modal:has(.eft-modal-override:not([hidden])) .eft-modal-decline-hint { display: none; }
</style>
@endif
    <div class="eft-modal-overlay{{ ($withStyles ?? true) ? ' et-eft' : '' }}" id="eftModalOverlay">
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
                    <button type="button" class="eft-modal-key-btn key-yes" id="eftModalKeyYes">Yes</button>
                    <button type="button" class="eft-modal-key-btn key-ok" id="eftModalKeyOk">OK</button>
                    <button type="button" class="eft-modal-key-btn key-no" id="eftModalKeyNo">No</button>
                    <button type="button" class="eft-modal-key-btn key-authorise" id="eftModalKeyAuthorise">Authorise</button>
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
