@extends('admin.layouts.app')

@section('title', 'System Settings')

@section('page-css')
<link href="{{ asset('css/eft-terminal-registry.css') }}?v={{ @filemtime(public_path('css/eft-terminal-registry.css')) }}" rel="stylesheet">
<script src="{{ asset('js/eft-terminal-registry.js') }}?v={{ @filemtime(public_path('js/eft-terminal-registry.js')) }}" defer></script>
<style>
    .settings-card {
        background: white;
        border-radius: 12px;
        border: 1px solid rgba(37, 99, 235, 0.06);
        box-shadow: 0 8px 24px rgba(0,0,0,0.02);
        padding: 32px;
        max-width: 1180px;
        margin: 0 auto;
    }
    .settings-card h2 {
        font-weight: 700;
        font-size: 1.6rem;
        color: #0f172a;
        margin-bottom: 24px;
        border-bottom: 1px solid #e2e8f0;
        padding-bottom: 16px;
    }
    .settings-nav {
        display: flex;
        flex-direction: column;
        gap: 4px;
        position: sticky;
        top: 20px;
    }
    .settings-nav-link {
        display: flex;
        align-items: center;
        gap: 10px;
        text-align: left;
        background: transparent;
        border: none;
        border-radius: 12px;
        padding: 12px 16px;
        font-weight: 600;
        font-size: 0.9rem;
        color: #475569;
        transition: all 0.2s;
    }
    .settings-nav-link:hover {
        background: #f8fafc;
        color: #2563eb;
    }
    .settings-nav-link.active {
        background: #2563eb;
        color: white;
        box-shadow: 0 4px 12px rgba(37, 99, 235, 0.2);
    }
    .settings-panel { display: none; }
    .settings-panel.active { display: block; }
    .settings-section {
        background: #f8fafc;
        border: 1px solid rgba(37, 99, 235, 0.08);
        border-radius: 12px;
        padding: 24px;
        margin-bottom: 24px;
    }
    .settings-section h5 {
        font-weight: 600;
        color: #2563eb;
        margin-bottom: 16px;
    }
    .option-card {
        background: white;
        border: 1.5px solid #cbd5e1;
        border-radius: 12px;
        padding: 16px 20px;
        transition: all 0.3s;
        cursor: pointer;
        display: flex;
        align-items: center;
        gap: 12px;
    }
    .option-card:hover {
        border-color: #2563eb;
        background: #eff6ff;
    }
    .option-card input[type="radio"] {
        accent-color: #2563eb;
        width: 18px;
        height: 18px;
    }
    .option-title {
        font-weight: 600;
        color: #0f172a;
        margin: 0;
    }
    .option-desc {
        font-size: 0.85rem;
        color: #475569;
        margin: 4px 0 0 0;
    }
    .logo-preview {
        width: 56px;
        height: 56px;
        border-radius: 12px;
        border: 1px solid #cbd5e1;
        object-fit: contain;
        background: white;
        padding: 6px;
    }
    .btn-submit {
        background: linear-gradient(135deg, #2563eb, #3b82f6);
        color: white;
        border: none;
        padding: 12px 36px;
        border-radius: 8px;
        font-weight: 600;
        transition: all 0.3s;
    }
    .btn-submit:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 24px rgba(37, 99, 235, 0.3);
    }
    @media (max-width: 991.98px) {
        .settings-nav { flex-direction: row; overflow-x: auto; position: static; }
        .settings-nav-link { white-space: nowrap; }
    }
</style>
@endsection

@section('content')
<div class="container py-4">
    @if(session('success'))
        <div class="alert alert-success border-0 rounded-4 shadow-sm mb-4 p-3 d-flex align-items-center" style="background: #d1fae5; color: #065f46;">
            <i class="bi bi-check-circle-fill me-2 fs-5"></i>
            <span>{{ session('success') }}</span>
        </div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger border-0 rounded-4 shadow-sm mb-4 p-3" style="background: #fee2e2; color: #991b1b;">
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="settings-card">
        <h2><i class="bi bi-gear-fill text-warning me-2"></i>System Settings</h2>

        <form action="{{ route('admin.settings.update') }}" method="POST">
            @csrf

            <div class="row g-4">
                <div class="col-lg-3">
                    <div class="settings-nav">
                        {{-- Settings is the one place the whole ERP is configured — panels on this
                             page, plus the device registries that have their own pages. --}}
                        <div class="settings-nav-group">Organisation</div>
                        <button type="button" class="settings-nav-link active" data-panel="general"><i class="bi bi-cpu"></i> General</button>
                        <button type="button" class="settings-nav-link" data-panel="temple-info"><i class="bi bi-building"></i> Temple information</button>
                        <button type="button" class="settings-nav-link" data-panel="hours"><i class="bi bi-clock"></i> Temple hours</button>
                        <button type="button" class="settings-nav-link" data-panel="branding"><i class="bi bi-palette"></i> Public site theme</button>
                        <button type="button" class="settings-nav-link" data-panel="admin-branding"><i class="bi bi-window"></i> Admin branding</button>
                        <div class="settings-nav-group">Payments</div>
                        <button type="button" class="settings-nav-link" data-panel="payments"><i class="bi bi-wallet2"></i> Payment methods</button>
                        <button type="button" class="settings-nav-link" data-panel="donations"><i class="bi bi-bank"></i> Bank &amp; receipts</button>
                        <button type="button" class="settings-nav-link" data-panel="stripe"><i class="bi bi-credit-card"></i> Stripe (online)</button>
                        <div class="settings-nav-group">Devices</div>
                        <button type="button" class="settings-nav-link" data-panel="eft-terminal"><i class="bi bi-credit-card-2-front"></i> Card terminals</button>
                        <a class="settings-nav-link" href="{{ route('admin.registers.index') }}"><i class="bi bi-display"></i> Registers <i class="bi bi-box-arrow-up-right ms-auto small"></i></a>
                        <button type="button" class="settings-nav-link" data-panel="printers"><i class="bi bi-printer"></i> Printers</button>
                        <a class="settings-nav-link" href="{{ route('admin.kiosk-devices.index') }}"><i class="bi bi-tablet"></i> Kiosks <i class="bi bi-box-arrow-up-right ms-auto small"></i></a>
                        <a class="settings-nav-link" href="{{ route('admin.portals.index') }}"><i class="bi bi-grid-3x3-gap"></i> Portals <i class="bi bi-box-arrow-up-right ms-auto small"></i></a>
                        <div class="settings-nav-group">Access &amp; security</div>
                        <button type="button" class="settings-nav-link" data-panel="security"><i class="bi bi-shield-check"></i> Security</button>
                        <a class="settings-nav-link" href="{{ route('admin.users.index') }}"><i class="bi bi-person-vcard"></i> Users <i class="bi bi-box-arrow-up-right ms-auto small"></i></a>
                        <a class="settings-nav-link" href="{{ route('admin.role-permissions.index') }}"><i class="bi bi-shield-lock"></i> Roles <i class="bi bi-box-arrow-up-right ms-auto small"></i></a>
                        <div class="settings-nav-group">Modules</div>
                        <button type="button" class="settings-nav-link" data-panel="inventory"><i class="bi bi-sliders"></i> Inventory &amp; booking</button>
                    </div>
                </div>

                <div class="col-lg-9">
                    <!-- GENERAL -->
                    <div class="settings-panel active" data-panel-content="general">
                        <div class="settings-section">
                            <h5><i class="bi bi-cpu me-2"></i>System Mode</h5>
                            <p class="text-muted small mb-3">Configure how the application processes user registration and credential dispatches.</p>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="option-card" for="mode_testing">
                                        <input type="radio" name="system_mode" id="mode_testing" value="Testing Mode" {{ $systemMode === 'Testing Mode' ? 'checked' : '' }}>
                                        <div>
                                            <p class="option-title">Testing Mode</p>
                                            <p class="option-desc">Display generated user passwords on-screen. Emails are optional.</p>
                                        </div>
                                    </label>
                                </div>
                                <div class="col-md-6">
                                    <label class="option-card" for="mode_live">
                                        <input type="radio" name="system_mode" id="mode_live" value="Live Mode" {{ $systemMode === 'Live Mode' ? 'checked' : '' }}>
                                        <div>
                                            <p class="option-title">Live Mode</p>
                                            <p class="option-desc">Automate credentials email transfer. Never display passwords on-screen.</p>
                                        </div>
                                    </label>
                                </div>
                            </div>
                        </div>

                        <div class="settings-section" id="email_handling_section">
                            <h5><i class="bi bi-envelope-paper me-2"></i>Testing Mode Email Handling</h5>
                            <p class="text-muted small mb-3">Determine if credentials are sent by email when the system runs in Testing Mode.</p>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="option-card" for="email_send">
                                        <input type="radio" name="testing_email_handling" id="email_send" value="Send Emails" {{ $emailHandling === 'Send Emails' ? 'checked' : '' }}>
                                        <div>
                                            <p class="option-title">Send Emails</p>
                                            <p class="option-desc">Display password on screen and send credentials by email.</p>
                                        </div>
                                    </label>
                                </div>
                                <div class="col-md-6">
                                    <label class="option-card" for="email_no_send">
                                        <input type="radio" name="testing_email_handling" id="email_no_send" value="Do Not Send Emails" {{ $emailHandling === 'Do Not Send Emails' ? 'checked' : '' }}>
                                        <div>
                                            <p class="option-title">Do Not Send Emails</p>
                                            <p class="option-desc">Password shown only on screen. No emails will be sent.</p>
                                        </div>
                                    </label>
                                </div>
                            </div>
                        </div>

                        <div class="settings-section">
                            <h5><i class="bi bi-envelope-check me-2"></i>System Notification Email</h5>
                            <p class="text-muted small mb-3">Every email the system sends — receipts, credentials, notifications — is BCC'd to this address, so there's a running record of what's gone out. Leave blank to disable.</p>
                            <div class="col-md-6">
                                <input type="email" name="system_notification_email" class="form-control rounded-3" value="{{ $systemNotificationEmail }}" placeholder="admin@hasq.org">
                            </div>
                        </div>
                    </div>

                    <!-- TEMPLE INFORMATION -->
                    <div class="settings-panel" data-panel-content="temple-info">
                        <div class="settings-section">
                            <h5><i class="bi bi-building me-2"></i>Temple Information</h5>
                            <p class="text-muted small mb-3">Identification details shown across the public site.</p>
                            <div class="row g-3">
                                <div class="col-md-12">
                                    <label class="form-label fw-semibold text-dark">Temple Display Name</label>
                                    <input type="text" name="temple_name" class="form-control rounded-3" value="{{ $templeName }}" placeholder="e.g. Golden Temple" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold text-dark">Subtitle</label>
                                    <input type="text" name="temple_subtitle" class="form-control rounded-3" value="{{ $templeSubtitle }}" placeholder="e.g. Ganesha Temple" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold text-dark">Brand Title</label>
                                    <input type="text" name="brand_title" class="form-control rounded-3" value="{{ $brandTitle }}" placeholder="e.g. SSVK" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold text-dark">Brand Subtitle</label>
                                    <input type="text" name="brand_subtitle" class="form-control rounded-3" value="{{ $brandSubtitle }}" placeholder="Optional short brand line">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold text-dark">Brand Eyebrow</label>
                                    <input type="text" name="temple_eyebrow" class="form-control rounded-3" value="{{ $templeEyebrow }}" placeholder="Short welcome line" required>
                                </div>
                                <div class="col-md-12">
                                    <label class="form-label fw-semibold text-dark">Homepage Introduction</label>
                                    <textarea name="temple_description" class="form-control rounded-3" rows="3" required>{{ $templeDescription }}</textarea>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold text-dark">Public Address</label>
                                    <input type="text" name="temple_address" class="form-control rounded-3" value="{{ $templeAddress }}" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold text-dark">Public Phone</label>
                                    <input type="text" name="temple_phone" class="form-control rounded-3" value="{{ $templePhone }}" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold text-dark">Public Email</label>
                                    <input type="email" name="temple_email" class="form-control rounded-3" value="{{ $templeEmail }}" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold text-dark">Legal / Registered Entity Name</label>
                                    <input type="text" name="temple_legal_name" class="form-control rounded-3" value="{{ $templeLegalName }}" placeholder="e.g. Hindu Ahlaya Sangam (QLD) Inc.">
                                    <div class="form-text">Shown on donation receipts, alongside the temple name above.</div>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label fw-semibold text-dark">ABN</label>
                                    <input type="text" name="temple_abn" class="form-control rounded-3" value="{{ $templeAbn }}" placeholder="e.g. 42 694 249 621">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label fw-semibold text-dark">Website</label>
                                    <input type="text" name="temple_website" class="form-control rounded-3" value="{{ $templeWebsite }}" placeholder="https://...">
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- BRANDING & THEME -->
                    <div class="settings-panel" data-panel-content="branding">
                        <div class="settings-section">
                            <h5><i class="bi bi-palette me-2"></i>Branding & Theme</h5>
                            <p class="text-muted small mb-3">Logo, imagery and colour palette used on the public homepage.</p>
                            <div class="row g-3">
                                <div class="col-md-12">
                                    <label class="form-label fw-semibold text-dark">Logo URL or public path</label>
                                    <input type="text" name="temple_logo" class="form-control rounded-3" value="{{ $templeLogo }}" placeholder="/images/temple-logo.png or https://..."><div class="form-text">Leave blank to use the Om symbol. Upload the image to <code>public/images</code> and enter its path.</div>
                                </div>
                                <div class="col-md-12">
                                    <label class="form-label fw-semibold text-dark">Homepage Hero Photo URL or public path</label>
                                    <input type="text" name="temple_hero_image" class="form-control rounded-3" value="{{ $templeHeroImage }}" placeholder="/images/hero.jpg" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold text-dark">Story Section Image</label>
                                    <input type="text" name="temple_story_image" class="form-control rounded-3" value="{{ $templeStoryImage }}" placeholder="/images/story.jpg" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold text-dark">Worship Section Image</label>
                                    <input type="text" name="temple_worship_image" class="form-control rounded-3" value="{{ $templeWorshipImage }}" placeholder="/images/worship.jpg" required>
                                </div>
                                <div class="col-md-12">
                                    <label class="form-label fw-semibold text-dark">Homepage Colour Theme</label>
                                    <select name="theme_preset" id="theme_preset" class="form-select rounded-3 mb-3" required>
                                        <option value="saffron-garden" data-primary="#c45b2c" data-accent="#e5ad45" data-dark="#24382f" {{ $themePreset === 'saffron-garden' ? 'selected' : '' }}>Saffron Garden</option>
                                        <option value="lotus-teal" data-primary="#087f8c" data-accent="#e7b85b" data-dark="#123f4a" {{ $themePreset === 'lotus-teal' ? 'selected' : '' }}>Lotus Teal</option>
                                        <option value="marigold-night" data-primary="#e28a24" data-accent="#f6c85f" data-dark="#25213b" {{ $themePreset === 'marigold-night' ? 'selected' : '' }}>Marigold Night</option>
                                        <option value="rose-sandal" data-primary="#b84c65" data-accent="#e9b678" data-dark="#432936" {{ $themePreset === 'rose-sandal' ? 'selected' : '' }}>Rose Sandal</option>
                                        <option value="custom" {{ $themePreset === 'custom' ? 'selected' : '' }}>Custom Colours</option>
                                    </select>
                                    <div class="row g-3">
                                        <div class="col-md-4"><label class="form-label small text-muted">Primary</label><input type="color" name="theme_primary_color" class="form-control form-control-color w-100" value="{{ $themePrimaryColor }}" title="Primary colour"></div>
                                        <div class="col-md-4"><label class="form-label small text-muted">Accent</label><input type="color" name="theme_accent_color" class="form-control form-control-color w-100" value="{{ $themeAccentColor }}" title="Accent colour"></div>
                                        <div class="col-md-4"><label class="form-label small text-muted">Dark</label><input type="color" name="theme_dark_color" class="form-control form-control-color w-100" value="{{ $themeDarkColor }}" title="Dark colour"></div>
                                    </div>
                                    <div class="form-text">These colours update the homepage buttons, highlights, navigation, footer and feature bands.</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- ADMIN PANEL BRANDING -->
                    <div class="settings-panel" data-panel-content="admin-branding">
                        <div class="settings-section">
                            <h5><i class="bi bi-shield-lock me-2"></i>Admin Panel Branding</h5>
                            <p class="text-muted small mb-3">The logo icon and text shown in the top-left of every internal dashboard (Admin, Devotee, Priest, Staff, Trustee, Accountant) — independent of the public homepage branding above.</p>
                            <div class="row g-3 align-items-end">
                                <div class="col-md-2">
                                    <img class="logo-preview" src="{{ $adminLogoIcon }}" alt="Current admin logo icon">
                                </div>
                                <div class="col-md-10">
                                    <label class="form-label fw-semibold text-dark">Admin Logo Icon (image path or URL)</label>
                                    <input type="text" name="admin_logo_icon" class="form-control rounded-3" value="{{ $adminLogoIcon }}" placeholder="/images/logo.gif or https://...">
                                    <div class="form-text">Defaults to <code>images/logo.gif</code>. Upload the image to <code>public/images</code> and enter its path.</div>
                                </div>
                                <div class="col-md-12">
                                    <label class="form-label fw-semibold text-dark">Admin Logo Text</label>
                                    <input type="text" name="admin_logo_text" class="form-control rounded-3" value="{{ $adminLogoText }}" placeholder="SSVK ERP">
                                    <div class="form-text">The last word is highlighted in the theme's accent colour, e.g. "SSVK <strong>ERP</strong>".</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- DONATIONS & PAYMENTS -->
                    <div class="settings-panel" data-panel-content="donations">
                        <div class="settings-section">
                            <h5><i class="bi bi-bank2 me-2"></i>Temple Donation Account</h5>
                            <div class="row g-3">
                                <div class="col-md-6"><label class="form-label fw-semibold text-dark">Account Name</label><input type="text" name="donation_account_name" class="form-control rounded-3" value="{{ $donationAccountName }}" required></div>
                                <div class="col-md-6"><label class="form-label fw-semibold text-dark">Bank Name</label><input type="text" name="donation_bank_name" class="form-control rounded-3" value="{{ $donationBankName }}" required></div>
                                <div class="col-md-6"><label class="form-label fw-semibold text-dark">BSB</label><input type="text" name="donation_bsb" class="form-control rounded-3" value="{{ $donationBsb }}" required></div>
                                <div class="col-md-6"><label class="form-label fw-semibold text-dark">Account Number</label><input type="text" name="donation_account_number" class="form-control rounded-3" value="{{ $donationAccountNumber }}" required></div>
                                <div class="col-md-6"><label class="form-label fw-semibold text-dark">Donation Receipt Email</label><input type="email" name="donation_receipt_email" class="form-control rounded-3" value="{{ $donationReceiptEmail }}" required></div>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold text-dark">Currency Code</label>
                                    <input type="text" name="currency_code" class="form-control rounded-3" value="{{ $currencyCode }}" maxlength="3" required><div class="form-text">Use a three-letter code such as AUD.</div>
                                </div>
                                <div class="col-md-12">
                                    <label class="form-label fw-semibold text-dark">Donation Coordinator Email(s)</label>
                                    <input type="text" name="donation_coordinator_emails" class="form-control rounded-3" placeholder="coordinator1@example.com, coordinator2@example.com" value="{{ $donationCoordinatorEmails }}">
                                    <div class="form-text">Comma-separated. CC'd on donation receipts that aren't tied to an event with its own coordinator emails (set per-event on the Events page).</div>
                                </div>
                            </div>
                        </div>

                    </div>

                    <!-- PAYMENT METHODS — the one list for the whole ERP (App\Services\PaymentMethods) -->
                    <div class="settings-panel" data-panel-content="payments">
                        <div class="settings-section">
                            <h5><i class="bi bi-wallet2 me-2"></i>Payment methods</h5>
                            <p class="text-muted small mb-3">The methods the whole ERP accepts. A method switched off here disappears everywhere at once — every POS, event console, kiosk, donation form and report filter — and is refused if an old page still sends it. An event, a kiosk or the Ticket POS can narrow this list further, never add to it. Existing records keep the method they were saved with.</p>
                            <div class="pm-list">
                                @foreach(\App\Services\PaymentMethods::OFFLINE as $m)
                                <label class="pm-item" for="pm_{{ \Illuminate\Support\Str::slug($m, '_') }}">
                                    <i class="bi {{ \App\Services\PaymentMethods::icon($m) }}"></i>
                                    <span>{{ \App\Services\PaymentMethods::label($m) }}</span>
                                    <span class="form-check form-switch m-0 ms-auto">
                                        <input class="form-check-input" type="checkbox" role="switch" name="enabled_payment_methods[]" value="{{ $m }}" id="pm_{{ \Illuminate\Support\Str::slug($m, '_') }}" {{ in_array($m, $enabledPaymentMethods) ? 'checked' : '' }}>
                                    </span>
                                </label>
                                @endforeach
                                <div class="pm-item">
                                    <i class="bi {{ \App\Services\PaymentMethods::icon('Stripe') }}"></i>
                                    <span>{{ \App\Services\PaymentMethods::label('Stripe') }}</span>
                                    <span class="ms-auto small {{ $stripeEnabled ? 'text-success' : 'text-muted' }} fw-semibold">{{ $stripeEnabled ? 'On' : 'Off' }} — <a href="#" data-goto-panel="stripe">set in Stripe</a></span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- STRIPE -->
                    <div class="settings-panel" data-panel-content="stripe">
                        <div class="settings-section">
                            <h5><i class="bi bi-credit-card me-2"></i>Online Donations</h5>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch" name="stripe_enabled" value="1" id="stripe_enabled" {{ $stripeEnabled ? 'checked' : '' }}>
                                <label class="form-check-label fw-semibold" for="stripe_enabled">Enable Stripe donations</label>
                            </div>
                            <div class="form-text mb-3">The Stripe keys are configured in the server environment (.env), not here — this only enables/disables the Stripe option on donation forms.</div>

                            <label class="form-label fw-semibold text-dark d-block">Stripe Mode</label>
                            <div class="d-flex gap-3 flex-wrap">
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="stripe_mode" value="test" id="stripe_mode_test" {{ $stripeMode !== 'live' ? 'checked' : '' }}>
                                    <label class="form-check-label" for="stripe_mode_test">Test mode <span class="text-muted">(no real charges)</span></label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="stripe_mode" value="live" id="stripe_mode_live" {{ $stripeMode === 'live' ? 'checked' : '' }} @disabled(!($stripeLiveAllowed ?? true))>
                                    <label class="form-check-label" for="stripe_mode_live">Live mode <span class="text-danger">(real charges will be processed)</span></label>
                                </div>
                            </div>
                            @if(!($stripeLiveAllowed ?? true))
                                <div class="form-text"><i class="bi bi-lock-fill me-1"></i>This is not the production site, so it always uses the Stripe sandbox (test) keys. Live mode can only be switched on at the live site.</div>
                            @endif
                            <div id="stripe_live_warning" class="alert alert-danger mt-2 py-2 px-3 mb-0" style="{{ $stripeMode === 'live' ? '' : 'display:none;' }}">
                                <i class="bi bi-exclamation-triangle-fill me-1"></i> Live mode is active — donations will charge real cards using the live Stripe keys.
                            </div>
                        </div>
                    </div>

                    <!-- TEMPLE HOURS -->
                    <div class="settings-panel" data-panel-content="hours">
                        <div class="settings-section">
                            <h5><i class="bi bi-clock me-2"></i>Daily Operating Hours</h5>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold text-dark">Daily Opening Time</label>
                                    <input type="time" name="temple_opening_time" class="form-control rounded-3" value="{{ $templeOpeningTime }}" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold text-dark">Daily Closing Time</label>
                                    <input type="time" name="temple_closing_time" class="form-control rounded-3" value="{{ $templeClosingTime }}" required>
                                </div>
                            </div>
                        </div>

                        <div class="settings-section">
                            <h5><i class="bi bi-calendar-week me-2"></i>Homepage Opening Hours</h5>
                            <p class="text-muted small mb-3">These values appear in the landing-page hero/visit panel. Enter text such as "7:30 am - 12:00 noon".</p>
                            <div class="row g-3">
                                <div class="col-md-6"><label class="form-label fw-semibold text-dark">Monday to Friday morning</label><input type="text" name="hours_weekday_morning" class="form-control rounded-3" value="{{ $hoursWeekdayMorning }}" required></div>
                                <div class="col-md-6"><label class="form-label fw-semibold text-dark">Morning pooja</label><input type="text" name="hours_weekday_morning_pooja" class="form-control rounded-3" value="{{ $hoursWeekdayMorningPooja }}" required></div>
                                <div class="col-md-6"><label class="form-label fw-semibold text-dark">Monday to Friday evening</label><input type="text" name="hours_weekday_evening" class="form-control rounded-3" value="{{ $hoursWeekdayEvening }}" required></div>
                                <div class="col-md-6"><label class="form-label fw-semibold text-dark">Evening pooja</label><input type="text" name="hours_weekday_evening_pooja" class="form-control rounded-3" value="{{ $hoursWeekdayEveningPooja }}" required></div>
                                <div class="col-md-6"><label class="form-label fw-semibold text-dark">Saturday and Sunday</label><input type="text" name="hours_weekend" class="form-control rounded-3" value="{{ $hoursWeekend }}" required></div>
                                <div class="col-md-6"><label class="form-label fw-semibold text-dark">Weekend pooja</label><input type="text" name="hours_weekend_pooja" class="form-control rounded-3" value="{{ $hoursWeekendPooja }}" required></div>
                            </div>
                        </div>
                    </div>

                    <!-- INVENTORY & BOOKING -->
                    <div class="settings-panel" data-panel-content="inventory">
                        <div class="settings-section">
                            <h5><i class="bi bi-sliders me-2"></i>Inventory & Booking Rules</h5>
                            <p class="text-muted small mb-3">Define standard defaults for stock thresholds, online bookings limits, and delivery surcharges.</p>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold text-dark">Default Low Stock Threshold</label>
                                    <input type="number" step="0.01" name="low_stock_threshold" class="form-control rounded-3" value="{{ $lowStockThreshold }}" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold text-dark">Max Advance Booking Limit (Days)</label>
                                    <input type="number" name="max_advance_booking_days" class="form-control rounded-3" value="{{ $maxAdvanceBookingDays }}" required>
                                </div>
                                <div class="col-md-12">
                                    <label class="form-label fw-semibold text-dark">Prasad Delivery Shipping Charge</label>
                                    <div class="input-group">
                                        <span class="input-group-text rounded-start-3 bg-light">{{ $currencyCode }}</span>
                                        <input type="number" step="0.01" name="online_pooja_shipping_charge" class="form-control rounded-end-3" value="{{ $onlinePoojaShippingCharge }}" required>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="settings-panel" data-panel-content="security">
                        <div class="settings-section">
                            <h5><i class="bi bi-shield-check me-2"></i>Google reCAPTCHA</h5>
                            <p class="text-muted small mb-3">Adds an "I'm not a robot" check to Login, Devotee Registration, and the public donation forms — added after a past incident where a no-cooldown form let bots hammer the mail server. Get a site/secret key pair for this domain at <a href="https://www.google.com/recaptcha/admin" target="_blank" rel="noopener">google.com/recaptcha/admin</a> (reCAPTCHA v2 "Checkbox" type) and add them to the server's <code>.env</code> as <code>RECAPTCHA_SITE_KEY</code> / <code>RECAPTCHA_SECRET_KEY</code> before turning this on.</p>

                            <div class="d-flex align-items-center gap-3 mb-3">
                                <span class="badge {{ $recaptchaConfigured ? 'bg-success' : 'bg-secondary' }} px-3 py-2 rounded-pill">
                                    {{ $recaptchaConfigured ? 'Keys configured' : 'No keys configured' }}
                                </span>
                                @if(!$recaptchaConfigured)
                                <span class="text-muted small">Add the keys to <code>.env</code> first — the toggle below has no effect until then.</span>
                                @endif
                            </div>

                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="recaptcha_enabled" id="recaptcha_enabled" value="1" {{ $recaptchaEnabled ? 'checked' : '' }} {{ $recaptchaConfigured ? '' : 'disabled' }}>
                                <label class="form-check-label fw-semibold text-dark" for="recaptcha_enabled">Enable reCAPTCHA on Login, Registration and Donation forms</label>
                            </div>
                        </div>

                    </div>

                    <!-- PRINTERS -->
                    <div class="settings-panel" data-panel-content="printers">
                        <div class="settings-section">
                            <h5><i class="bi bi-printer me-2"></i>Thermal Printer (ESC/POS)</h5>
                            <p class="text-muted small mb-3">A network/WiFi receipt printer for automatic printing — ticket stubs and mx51 merchant/customer receipts print straight to it with no popup or print dialog. Leave disabled to keep using the existing browser "Print" button instead.</p>
                            <div class="row g-3 align-items-end">
                                <div class="col-md-3">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" name="thermal_printer_enabled" id="thermal_printer_enabled" value="1" {{ $thermalPrinterEnabled ? 'checked' : '' }}>
                                        <label class="form-check-label fw-semibold text-dark" for="thermal_printer_enabled">Enable auto-print</label>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-semibold text-dark">Printer IP Address</label>
                                    <input type="text" name="thermal_printer_ip" id="thermal_printer_ip" class="form-control rounded-3" value="{{ $thermalPrinterIp }}" placeholder="e.g. 192.168.1.50">
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label fw-semibold text-dark">Port</label>
                                    <input type="number" name="thermal_printer_port" id="thermal_printer_port" class="form-control rounded-3" value="{{ $thermalPrinterPort }}" min="1" max="65535">
                                </div>
                                <div class="col-md-3">
                                    <button type="button" class="btn btn-outline-secondary w-100" id="thermalPrinterTestBtn" data-test-url="{{ route('admin.settings.testThermalPrinter') }}" data-csrf="{{ csrf_token() }}">Test Print</button>
                                </div>
                            </div>
                            <p class="small mt-2 mb-0" id="thermalPrinterTestResult"></p>
                        </div>
                    </div>

                    <div class="text-end">
                        <button type="submit" class="btn btn-submit">Save Settings</button>
                    </div>
                    </form>

                    <script>
                    (function () {
                        var btn = document.getElementById('thermalPrinterTestBtn');
                        if (!btn) { return; }
                        btn.addEventListener('click', function () {
                            var result = document.getElementById('thermalPrinterTestResult');
                            var ip = document.getElementById('thermal_printer_ip').value.trim();
                            var port = document.getElementById('thermal_printer_port').value.trim();
                            if (!ip) {
                                result.textContent = 'Enter a printer IP address first.';
                                result.className = 'small mt-2 mb-0 text-danger';
                                return;
                            }
                            btn.disabled = true;
                            result.textContent = 'Printing test page...';
                            result.className = 'small mt-2 mb-0 text-muted';
                            fetch(btn.dataset.testUrl, {
                                method: 'POST',
                                headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-TOKEN': btn.dataset.csrf },
                                body: 'ip=' + encodeURIComponent(ip) + '&port=' + encodeURIComponent(port || '9100'),
                            })
                                .then(function (res) { return res.json(); })
                                .then(function (data) {
                                    btn.disabled = false;
                                    result.textContent = data.success ? 'Test page sent — check the printer.' : ('Failed: ' + (data.message || 'Unknown error'));
                                    result.className = 'small mt-2 mb-0 ' + (data.success ? 'text-success' : 'text-danger');
                                })
                                .catch(function () {
                                    btn.disabled = false;
                                    result.textContent = 'Network error — please try again.';
                                    result.className = 'small mt-2 mb-0 text-danger';
                                });
                        });
                    })();
                    </script>

                    <!-- EFT TERMINALS — the same registry every console's own "EFT Terminal
                         Settings" pane shows (see admin.partials.eft-terminal-registry), so
                         pairing/adding a terminal is implemented exactly once regardless of
                         where it's reached from. An event-admin coordinator or ticket-admin
                         controller can't get here at all (this page needs the 'settings'
                         RolePermission), which is exactly why the registry itself also stays
                         reachable from their own console — see EftTerminalAccess. Only the
                         Sandbox/Live switch below is exclusive to this page. -->
                    <div class="settings-panel" data-panel-content="eft-terminal">
                        <div class="settings-section">
                            <h5><i class="bi bi-credit-card-2-front-fill me-2"></i>EFT Terminals</h5>
                            @if($isSystemAdmin)
                            @include('admin.partials.eft-terminal-mode-switch', ['linklyMode' => $linklyMode, 'cbaSciMode' => $cbaSciMode])
                            @endif
                            @include('admin.partials.eft-terminal-registry', [
                                'activeTerminals' => $activeTerminals, 'inactiveTerminals' => $inactiveTerminals,
                                'linklyMode' => $linklyMode, 'cbaSciMode' => $cbaSciMode,
                                'canManageRegistryLevel' => $canManageRegistryLevel, 'isSystemAdmin' => $isSystemAdmin,
                                'allOperational' => $allOperational,
                            ])
                        </div>
                    </div>
                </div>
            </div>
    </div>
</div>

@section('page-js')
<script>
    document.addEventListener("DOMContentLoaded", function() {
        const testingRadio = document.getElementById('mode_testing');
        const liveRadio = document.getElementById('mode_live');
        const emailSection = document.getElementById('email_handling_section');

        function toggleEmailSection() {
            if (liveRadio.checked) {
                emailSection.style.opacity = '0.5';
                emailSection.querySelectorAll('input').forEach(input => input.disabled = true);
            } else {
                emailSection.style.opacity = '1';
                emailSection.querySelectorAll('input').forEach(input => input.disabled = false);
            }
        }

        testingRadio.addEventListener('change', toggleEmailSection);
        liveRadio.addEventListener('change', toggleEmailSection);
        toggleEmailSection(); // initial call

        const stripeModeTest = document.getElementById('stripe_mode_test');
        const stripeModeLive = document.getElementById('stripe_mode_live');
        const stripeLiveWarning = document.getElementById('stripe_live_warning');
        function toggleStripeLiveWarning() {
            stripeLiveWarning.style.display = stripeModeLive.checked ? '' : 'none';
        }
        stripeModeTest.addEventListener('change', toggleStripeLiveWarning);
        stripeModeLive.addEventListener('change', toggleStripeLiveWarning);

        const themeSelect = document.getElementById('theme_preset');
        const colourInputs = {
            primary: document.querySelector('[name="theme_primary_color"]'),
            accent: document.querySelector('[name="theme_accent_color"]'),
            dark: document.querySelector('[name="theme_dark_color"]')
        };
        themeSelect.addEventListener('change', function() {
            const option = this.options[this.selectedIndex];
            if (this.value !== 'custom') {
                colourInputs.primary.value = option.dataset.primary;
                colourInputs.accent.value = option.dataset.accent;
                colourInputs.dark.value = option.dataset.dark;
            }
        });

        // Settings category navigation
        const navLinks = document.querySelectorAll('.settings-nav-link');
        const panels = document.querySelectorAll('.settings-panel');
        function activatePanel(panelId) {
            const link = document.querySelector('.settings-nav-link[data-panel="' + panelId + '"]');
            const panel = document.querySelector('[data-panel-content="' + panelId + '"]');
            if (!link || !panel) { return false; }
            navLinks.forEach(function (l) { l.classList.remove('active'); });
            panels.forEach(function (p) { p.classList.remove('active'); });
            link.classList.add('active');
            panel.classList.add('active');
            return true;
        }
        navLinks.forEach(function (link) {
            link.addEventListener('click', function () { activatePanel(this.dataset.panel); });
        });

        // The EFT Terminal panel's forms (pairing, add terminal, sandbox/live) are plain
        // full-page POST/redirects, not AJAX — without this, submitting one would land back
        // on the General tab, hiding the very panel the result actually belongs to. Same
        // "remember the active pane across one redirect" convention as event-console.blade.
        // php/ticket-console.blade.php's own "consoleActivePane" localStorage key.
        const eftPanel = document.querySelector('[data-panel-content="eft-terminal"]');
        if (eftPanel) {
            eftPanel.querySelectorAll('form').forEach(function (form) {
                form.addEventListener('submit', function () {
                    try { localStorage.setItem('settingsActivePanel', 'eft-terminal'); } catch (e) {}
                });
            });
        }
        document.querySelectorAll('[data-goto-panel]').forEach(function (a) {
            a.addEventListener('click', function (e) { e.preventDefault(); activatePanel(this.dataset.gotoPanel); });
        });
        (function restoreActivePanel() {
            const fromUrl = new URLSearchParams(location.search).get('panel');
            if (fromUrl && activatePanel(fromUrl)) { return; }
            let savedPanel = null;
            try { savedPanel = localStorage.getItem('settingsActivePanel'); } catch (e) {}
            if (savedPanel && activatePanel(savedPanel)) {
                try { localStorage.removeItem('settingsActivePanel'); } catch (e) {}
            }
        })();
    });
</script>
@endsection
@endsection
