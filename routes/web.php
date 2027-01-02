<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DevoteeController;
use App\Http\Controllers\PriestController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\TrusteeController;
use App\Http\Controllers\StaffController;
use App\Http\Controllers\AccountantController;
use App\Http\Controllers\CommitteeController;
use App\Http\Controllers\EhundiController;
use App\Models\Setting;

// ============================================
// PUBLIC ROUTES
// ============================================
Route::get('/ehundi', [EhundiController::class, 'show'])->name('ehundi.show');
Route::post('/ehundi/offer', [EhundiController::class, 'offer'])->name('ehundi.offer');

Route::get('/events/{slug}', [\App\Http\Controllers\EventController::class, 'showPublic'])->name('events.show')->where('slug', '[A-Za-z0-9-]+');

// Event tickets — public purchase, Stripe return, the buyer's own ticket page (see
// EventTicketPublicController). Separate tables from donations and the archana tickets.
Route::get('/events/{slug}/tickets', [\App\Http\Controllers\EventTicketPublicController::class, 'show'])->name('event-tickets.show')->where('slug', '[A-Za-z0-9-]+');
Route::post('/events/{slug}/tickets/quote', [\App\Http\Controllers\EventTicketPublicController::class, 'quote'])->middleware('throttle:60,1')->name('event-tickets.quote')->where('slug', '[A-Za-z0-9-]+');
Route::post('/events/{slug}/tickets/checkout', [\App\Http\Controllers\EventTicketPublicController::class, 'checkout'])->middleware('throttle:15,1')->name('event-tickets.checkout')->where('slug', '[A-Za-z0-9-]+');
Route::post('/events/{slug}/tickets/waitlist', [\App\Http\Controllers\EventTicketPublicController::class, 'joinWaitlist'])->middleware('throttle:10,1')->name('event-tickets.waitlist')->where('slug', '[A-Za-z0-9-]+');
Route::match(['get', 'post'], '/events/{slug}/tickets/find', [\App\Http\Controllers\EventTicketPublicController::class, 'find'])->middleware('throttle:10,1')->name('event-tickets.find')->where('slug', '[A-Za-z0-9-]+');
Route::get('/tickets/stripe/success', [\App\Http\Controllers\EventTicketPublicController::class, 'stripeSuccess'])->name('event-tickets.stripe.success');
Route::get('/tickets/{reference}/{token}/cancel', [\App\Http\Controllers\EventTicketPublicController::class, 'stripeCancel'])->name('event-tickets.stripe.cancel');
Route::get('/tickets/{reference}/{token}/pdf', [\App\Http\Controllers\EventTicketPublicController::class, 'pdf'])->name('event-tickets.pdf');
Route::get('/tickets/{reference}/{token}/invoice', [\App\Http\Controllers\EventTicketPublicController::class, 'invoice'])->name('event-tickets.invoice');
Route::get('/tickets/{reference}/{token}/calendar.ics', [\App\Http\Controllers\EventTicketPublicController::class, 'calendar'])->name('event-tickets.calendar');
Route::get('/tickets/{reference}/{token}/wallet/apple', [\App\Http\Controllers\EventTicketPublicController::class, 'appleWallet'])->middleware('throttle:20,1')->name('event-tickets.wallet.apple');
Route::get('/tickets/{reference}/{token}/wallet/google', [\App\Http\Controllers\EventTicketPublicController::class, 'googleWallet'])->middleware('throttle:20,1')->name('event-tickets.wallet.google');
Route::get('/tickets/{reference}/{token}', [\App\Http\Controllers\EventTicketPublicController::class, 'view'])->name('event-tickets.view');

Route::get('/qr-{slug}', [\App\Http\Controllers\QrLinkController::class, 'redirect'])->name('qr.redirect')->where('slug', '[A-Za-z0-9-]+');

// Linkly Cloud accreditation requirement 1.4: a merchant-facing Cloud pairing guide hosted
// on the POS website, with its URL provided in the accreditation submission.
Route::get('/eft-pairing-guide', fn () => view('frontend.eft-pairing-guide'))->name('eft.pairing-guide');

Route::get('/', function () {
    $poojas = \Illuminate\Support\Facades\DB::table('poojas')->where('status', 'Active')->get();
    $events = \Illuminate\Support\Facades\DB::table('events')->where('status', 'Upcoming')->orderBy('event_date', 'asc')->get();

    $temple = Setting::templeBranding();
    $stripeEnabled = (bool) Setting::get('stripe_enabled', true);

    return view('frontend.index', compact('poojas', 'events', 'temple', 'stripeEnabled'));
})->name('home');

Route::post('/donate-without-login', [\App\Http\Controllers\DonationController::class, 'storePublic'])->name('donate.without.login');
Route::get('/book-a-pooja', [BookingController::class, 'showPublicBookingPage'])->name('booking.public.show');
Route::post('/book-a-pooja', [BookingController::class, 'storePublicBooking'])->name('booking.public.store');
Route::get('/donate/stripe/success', [\App\Http\Controllers\DonationController::class, 'stripeSuccess'])->name('donate.stripe.success');
Route::get('/donate/stripe/cancel', [\App\Http\Controllers\DonationController::class, 'stripeCancel'])->name('donate.stripe.cancel');
Route::post('/stripe/webhook', [\App\Http\Controllers\DonationController::class, 'stripeWebhook'])->name('stripe.webhook');
// Extra Stripe accounts used only for event ticket sales (see config services.stripe_accounts).
Route::post('/stripe/webhook/{account}', [\App\Http\Controllers\EventTicketPublicController::class, 'stripeAccountWebhook'])
    ->where('account', '[a-z0-9_-]{1,30}')->name('stripe.webhook.account');
// Linkly's own servers call this directly (not a logged-in browser) — authenticated by the
// per-session bearer token startEftCharge() generates, not the usual admin auth/CSRF.
Route::post('/admin/eft/webhook/{type}', [\App\Http\Controllers\DonationController::class, 'linklyWebhook'])->name('admin.eft.webhook');

// ============================================
// AUTHENTICATION ROUTES
// ============================================
Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
Route::post('/register', [AuthController::class, 'register'])->name('register.post');
Route::get('/register/verify-otp', [AuthController::class, 'showVerifyOtp'])->name('register.verify-otp');
Route::post('/register/verify-otp', [AuthController::class, 'verifyOtp'])->name('register.verify-otp.post');
Route::post('/register/resend-otp', [AuthController::class, 'resendOtp'])->name('register.resend-otp');
Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
// Dedicated POS-styled login landing page for POS-only accounts (an Event Coordinator at
// 'pos' level, a Ticket Controller at 'view'/'entry' level) — posts to the same login.post
// handler below, so credential/2FA/lockout/recaptcha logic is never duplicated. Routed under
// /pos/* rather than /kiosk/* — "kiosk" is reserved for a separate, fully locked-down
// single-page app planned for later, so it's never claimed by this POS login feature.
Route::get('/pos/login', [AuthController::class, 'showPosLogin'])->name('pos.login');
// Destination-specific landing pages — each meant to be bookmarked on ONE physical counter's
// own device, showing that counter's own name ("Kumbabisekam 2027 — Event Donation POS",
// "Ticket Sales POS") instead of the generic page above. Purely cosmetic: login itself still
// goes through the same login.post/pos.pin-login handlers regardless of which page was used.
// {slug}, not the numeric event_id — matches the public events.show route's own convention
// of readable URLs rather than exposing sequential internal ids.
Route::get('/pos/login/event/{slug}', [AuthController::class, 'showPosLogin'])->name('pos.login.event')->where('slug', '[A-Za-z0-9-]+');
Route::get('/pos/login/tickets', [AuthController::class, 'showPosLogin'])->name('pos.login.tickets');
Route::get('/pos', fn () => redirect()->route('pos.login'));
// Polled periodically by the POS login page itself to keep its embedded CSRF token from
// ever going stale while the page sits open — see AuthController::refreshPosCsrfToken()'s
// own docblock for why this is necessary well before SESSION_LIFETIME alone would matter.
Route::get('/pos/csrf-token', [AuthController::class, 'refreshPosCsrfToken'])->name('pos.csrf-token');
// "Choose your counter" grid — only ever reached by an account holding more than one
// POS-only destination (see AuthController::completeLogin()/possiblePosDestinations()).
Route::get('/pos/select', [AuthController::class, 'showPosSelect'])->middleware('auth')->name('pos.select');
Route::post('/pos/select', [AuthController::class, 'selectPosDestination'])->middleware('auth')->name('pos.select.choose');
// PIN login — a faster alternative to email+password for POS-only accounts. No auth
// middleware (this IS the login). Identified by username+PIN together (see
// AuthController::attemptPosPinLogin()). The per-account 5-attempt lockout is the primary
// defense; throttle here is a coarse per-IP backstop (the account lockout alone has no
// protection against spraying many different usernames from one IP).
Route::post('/pos/pin-login', [AuthController::class, 'attemptPosPinLogin'])->middleware('throttle:10,1')->name('pos.pin-login');
Route::middleware(['auth'])->group(function () {
    Route::get('/pos/pin', [AuthController::class, 'showPosPinSettings'])->name('pos.pin.edit');
    Route::post('/pos/pin', [AuthController::class, 'updatePosPinSettings'])->name('pos.pin.update');
});
// One-time, expiring PIN activation/reset link — public by design (same precedent as
// password reset), reached only through a link an Organisation Admin or event-admin
// coordinator triggered (AccountSetupService::sendPosPinSetupLink()); nothing here lets an
// admin type or view the PIN itself.
Route::get('/pos/pin/activate/{user}/{token}', [AuthController::class, 'showPosPinActivate'])->name('pos.pin.activate');
Route::post('/pos/pin/activate/{user}/{token}', [AuthController::class, 'submitPosPinActivate'])->middleware('throttle:10,1')->name('pos.pin.activate.submit');
Route::post('/login', [AuthController::class, 'login'])->name('login.post');
Route::get('/login/verify-otp', [AuthController::class, 'showLoginVerifyOtp'])->name('login.verify-otp');
Route::post('/login/verify-otp', [AuthController::class, 'verifyLoginOtp'])->name('login.verify-otp.post');
Route::post('/login/resend-otp', [AuthController::class, 'loginOtpResend'])->name('login.resend-otp');
Route::get('/logout', [AuthController::class, 'logout'])->name('logout');
// Switches session('active_role') for anyone holding more than one granted role — reached
// from the topbar's "Switch Role" menu rather than at login time (see AuthController).
Route::post('/switch-role', [AuthController::class, 'switchRole'])->middleware('auth')->name('switch-role');

// FORGOT PASSWORD SYSTEM ROUTES
Route::get('/forgot-password', [AuthController::class, 'showForgotPassword'])->name('forgot-password');
Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->name('forgot-password.post');
Route::get('/forgot-password/verify', [AuthController::class, 'showVerifyForgotPasswordOtp'])->name('forgot-password.verify');
Route::post('/forgot-password/verify', [AuthController::class, 'verifyForgotPasswordOtp'])->name('forgot-password.verify.post');
Route::post('/forgot-password/resend', [AuthController::class, 'forgotPasswordResend'])->name('forgot-password.resend');
Route::get('/forgot-password/reset', [AuthController::class, 'showResetPassword'])->name('forgot-password.reset');
Route::post('/forgot-password/reset', [AuthController::class, 'resetPassword'])->name('forgot-password.reset.post');

// Admin-triggered password reset link (System Users page) — distinct from the OTP flow
// above; uses Laravel's built-in password broker via Password::sendResetLink()/reset().
Route::get('/set-new-password/{token}', [AuthController::class, 'showResetPasswordLink'])->name('admin-reset.form');
Route::post('/set-new-password', [AuthController::class, 'resetPasswordLink'])->name('admin-reset.post');

// ============================================
// ADMIN ROUTES (Restricted via RoleMiddleware)
// ============================================
// The dashboard route also hosts the Support Chats / Previous Chats tabs (?tab=chats /
// ?tab=prev_chats) — those need to be reachable by any role RolePermission grants the
// 'chats' resource to (e.g. Committee), not just Admin, so this route sits outside the
// strict role.admin group with its own inline check instead: the general dashboard stats
// stay Admin-only, while the chat tabs are gated by the same 'chats' permission the
// sidebar link and ChatController's API routes already use.
// Bare /admin — a natural URL to land on/bookmark, but never a page of its own. Logged-in
// users bounce straight to the dashboard; the 'auth' middleware's own redirectTo (login)
// handles everyone else, same as hitting any other admin.* route unauthenticated.
Route::get('/admin', function () {
    return redirect()->route('admin.dashboard');
})->middleware('auth')->name('admin.root');

Route::middleware(['auth'])->group(function () {
    // Access rules (Admin for the overview, the 'chats' permission for the chat tabs) live
    // in AdminDashboardController::index().
    Route::get('/admin/dashboard', [\App\Http\Controllers\AdminDashboardController::class, 'index'])->name('admin.dashboard');
});

Route::middleware(['auth', 'role.admin'])->group(function () {
    // Inventory CRUD & Stock Adjustment Routes (Admin management)
    Route::get('/admin/manage-inventory', [\App\Http\Controllers\InventoryController::class, 'index'])->name('admin.inventory.index');
    Route::post('/admin/inventory/store', [\App\Http\Controllers\InventoryController::class, 'store'])->name('admin.inventory.store');
    Route::post('/admin/inventory/update/{id}', [\App\Http\Controllers\InventoryController::class, 'update'])->name('admin.inventory.update');
    Route::post('/admin/inventory/adjust/{id}', [\App\Http\Controllers\InventoryController::class, 'adjustStock'])->name('admin.inventory.adjust');
    Route::delete('/admin/inventory/delete/{id}', [\App\Http\Controllers\InventoryController::class, 'destroy'])->name('admin.inventory.delete');

    // Admin Settings Routes
    Route::get('/admin/settings', function () {
        $currentUser = \Illuminate\Support\Facades\Auth::user();
        if (!$currentUser || !\App\Models\RolePermission::can(session('active_role', $currentUser->role), 'settings', 'view')) {
            abort(403, 'Unauthorized access.');
        }

        $systemMode = \App\Models\Setting::get('system_mode', 'Testing Mode');
        $emailHandling = \App\Models\Setting::get('testing_email_handling', 'Do Not Send Emails');
        $templeName = \App\Models\Setting::get('temple_name', 'Golden Temple');
        $templeSubtitle = \App\Models\Setting::get('temple_subtitle', 'Ganesha Temple');
        $templeEyebrow = \App\Models\Setting::get('temple_eyebrow', 'A place for prayer, community and belonging');
        $templeDescription = \App\Models\Setting::get('temple_description', 'A Tamil Hindu temple in South Maclean, Queensland, welcoming devotees to seek the blessings of Sri Selva Vinayakar.');
        $templeAddress = \App\Models\Setting::get('temple_address', '4915-4923 Mount Lindesay Hwy, South Maclean QLD 4280');
        $templePhone = \App\Models\Setting::get('temple_phone', '+61 7 5547 8064');
        $templeEmail = \App\Models\Setting::get('temple_email', 'hasq.president@gmail.com');
        $templeAbn = \App\Models\Setting::get('temple_abn', '42 694 249 621');
        $templeWebsite = \App\Models\Setting::get('temple_website', 'http://www.sriselvavinayakar.org');
        $templeLegalName = \App\Models\Setting::get('temple_legal_name', 'Hindu Ahlaya Sangam (QLD) Inc.');
        $donationAccountName = \App\Models\Setting::get('donation_account_name', 'HINDU AHLAYA SANGAM QLD INC');
        $donationBankName = \App\Models\Setting::get('donation_bank_name', 'Commonwealth Bank');
        $donationBsb = \App\Models\Setting::get('donation_bsb', '064 000');
        $donationAccountNumber = \App\Models\Setting::get('donation_account_number', '00906257');
        $donationReceiptEmail = \App\Models\Setting::get('donation_receipt_email', 'hasq.president@gmail.com');
        $donationCoordinatorEmails = \App\Models\Setting::get('donation_coordinator_emails', '');
        $currencyCode = \App\Models\Setting::get('currency_code', 'AUD');
        $templeLogo = \App\Models\Setting::get('temple_logo', asset('images/logo.gif'));
        $adminLogoIcon = \App\Models\Setting::get('admin_logo_icon', asset('images/logo.gif'));
        $adminLogoText = \App\Models\Setting::get('admin_logo_text', 'SSVK ERP');
        $templeHeroImage = \App\Models\Setting::get('temple_hero_image', asset('images/temple_landing.jpg'));
        $templeStoryImage = \App\Models\Setting::get('temple_story_image', asset('images/about/ssvk.jpg'));
        $templeWorshipImage = \App\Models\Setting::get('temple_worship_image', asset('images/about/SELVA VINAYAHAR TEMPLE.jpg'));
        $themePrimaryColor = \App\Models\Setting::get('theme_primary_color', '#c45b2c');
        $themeAccentColor = \App\Models\Setting::get('theme_accent_color', '#e5ad45');
        $themeDarkColor = \App\Models\Setting::get('theme_dark_color', '#24382f');
        $themePreset = \App\Models\Setting::get('theme_preset', 'saffron-garden');
        $brandTitle = \App\Models\Setting::get('brand_title', 'SSVK');
        $brandSubtitle = \App\Models\Setting::get('brand_subtitle', '');
        $hoursWeekdayMorning = \App\Models\Setting::get('hours_weekday_morning', '7:30 am - 12:00 noon');
        $hoursWeekdayMorningPooja = \App\Models\Setting::get('hours_weekday_morning_pooja', '9:00 am - 9:30 am');
        $hoursWeekdayEvening = \App\Models\Setting::get('hours_weekday_evening', '5:00 pm - 8:30 pm');
        $hoursWeekdayEveningPooja = \App\Models\Setting::get('hours_weekday_evening_pooja', '7:00 pm - 7:30 pm');
        $hoursWeekend = \App\Models\Setting::get('hours_weekend', '7:30 am - 1:00 pm');
        $hoursWeekendPooja = \App\Models\Setting::get('hours_weekend_pooja', '9:00 am - 9:30 am');
        $stripeEnabled = (bool) \App\Models\Setting::get('stripe_enabled', true);
        $stripeMode = \App\Services\StripeConfigService::mode();
        $stripeLiveAllowed = \App\Services\StripeConfigService::liveAllowed();
        $enabledPaymentMethods = \App\Services\PaymentMethods::offline();
        $systemNotificationEmail = \App\Models\Setting::get('system_notification_email', 'admin@hasq.org');
        $templeOpeningTime = \App\Models\Setting::get('temple_opening_time', '06:00');
        $templeClosingTime = \App\Models\Setting::get('temple_closing_time', '21:00');
        $lowStockThreshold = \App\Models\Setting::get('low_stock_threshold', '10.00');
        $maxAdvanceBookingDays = \App\Models\Setting::get('max_advance_booking_days', '90');
        $onlinePoojaShippingCharge = \App\Models\Setting::get('online_pooja_shipping_charge', '50.00');
        $recaptchaEnabled = (bool) \App\Models\Setting::get('recaptcha_enabled', false);
        $recaptchaConfigured = (bool) \App\Services\RecaptchaService::siteKey();
        $thermalPrinterEnabled = \App\Services\ThermalPrinterSettings::enabled();
        $thermalPrinterIp = \App\Services\ThermalPrinterSettings::ip();
        $thermalPrinterPort = \App\Services\ThermalPrinterSettings::port();

        // EFT Terminal panel — the same registry data every console's own EFT Terminal
        // Settings pane computes (see EventConsoleController::show()'s identical call),
        // rendered here via the same shared partial. No mx51 self-heal pass here — see
        // EftTerminalRegistryView::data()'s own docblock for why that stays a one-page-only
        // side effect (EftTerminalController::index()) rather than something every hosting
        // page repeats on load.
        $eftRegistryData = \App\Services\EftTerminalRegistryView::data();
        $eftTerminals = $eftRegistryData['eftTerminals'];
        $linklyMode = $eftRegistryData['linklyMode'];
        $cbaSciMode = $eftRegistryData['cbaSciMode'];
        $activeTerminals = $eftRegistryData['activeTerminals'];
        $inactiveTerminals = $eftRegistryData['inactiveTerminals'];
        $allOperational = $eftRegistryData['allOperational'];
        $canManageRegistryLevel = \App\Services\EftTerminalAccess::canManageRegistry($currentUser, session('active_role', $currentUser->role));
        $isSystemAdmin = $currentUser->role === 'Admin';

        return view('admin.settings', compact(
            'systemMode', 
            'emailHandling',
            'templeName',
            'templeSubtitle',
            'templeEyebrow',
            'templeDescription',
            'templeAddress',
            'templePhone',
            'templeEmail',
            'templeAbn',
            'templeWebsite',
            'templeLegalName',
            'donationAccountName',
            'donationBankName',
            'donationBsb',
            'donationAccountNumber',
            'donationReceiptEmail',
            'donationCoordinatorEmails',
            'currencyCode',
            'templeLogo',
            'adminLogoIcon',
            'adminLogoText',
            'templeHeroImage',
            'templeStoryImage',
            'templeWorshipImage',
            'themePrimaryColor',
            'themeAccentColor',
            'themeDarkColor',
            'themePreset',
            'brandTitle',
            'brandSubtitle',
            'hoursWeekdayMorning',
            'hoursWeekdayMorningPooja',
            'hoursWeekdayEvening',
            'hoursWeekdayEveningPooja',
            'hoursWeekend',
            'hoursWeekendPooja',
            'stripeEnabled',
            'stripeMode', 'stripeLiveAllowed',
            'enabledPaymentMethods',
            'systemNotificationEmail',
            'templeOpeningTime',
            'templeClosingTime',
            'lowStockThreshold',
            'maxAdvanceBookingDays',
            'onlinePoojaShippingCharge',
            'recaptchaEnabled',
            'recaptchaConfigured',
            'thermalPrinterEnabled',
            'thermalPrinterIp',
            'thermalPrinterPort',
            'eftTerminals',
            'linklyMode',
            'cbaSciMode',
            'activeTerminals',
            'inactiveTerminals',
            'allOperational',
            'canManageRegistryLevel',
            'isSystemAdmin'
        ));
    })->name('admin.settings');

    Route::post('/admin/settings', function (\Illuminate\Http\Request $request) {
        $currentUser = \Illuminate\Support\Facades\Auth::user();
        if (!$currentUser || !\App\Models\RolePermission::can(session('active_role', $currentUser->role), 'settings', 'edit')) {
            abort(403, 'Unauthorized access.');
        }

        $validated = $request->validate([
            'system_mode' => 'required|in:Testing Mode,Live Mode',
            'testing_email_handling' => 'required_if:system_mode,Testing Mode|nullable|in:Send Emails,Do Not Send Emails',
            'temple_name' => 'required|string|max:255',
            'temple_subtitle' => 'required|string|max:255',
            'temple_eyebrow' => 'required|string|max:255',
            'temple_description' => 'required|string|max:1000',
            'temple_address' => 'required|string|max:255',
            'temple_phone' => 'required|string|max:50',
            'temple_email' => 'required|email|max:255',
            'temple_abn' => 'nullable|string|max:50',
            'temple_website' => 'nullable|string|max:255',
            'temple_legal_name' => 'nullable|string|max:255',
            'donation_account_name' => 'required|string|max:255',
            'donation_bank_name' => 'required|string|max:255',
            'donation_bsb' => 'required|string|max:20',
            'donation_account_number' => 'required|string|max:30',
            'donation_receipt_email' => 'required|email|max:255',
            'donation_coordinator_emails' => 'nullable|string|max:1000',
            'currency_code' => 'required|string|size:3',
            'temple_logo' => 'nullable|string|max:500',
            'admin_logo_icon' => 'nullable|string|max:500',
            'admin_logo_text' => 'nullable|string|max:100',
            'temple_hero_image' => 'required|string|max:500',
            'temple_story_image' => 'required|string|max:500',
            'temple_worship_image' => 'required|string|max:500',
            'theme_primary_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'theme_accent_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'theme_dark_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'theme_preset' => 'required|in:saffron-garden,lotus-teal,marigold-night,rose-sandal,custom',
            'brand_title' => 'required|string|max:100',
            'brand_subtitle' => 'nullable|string|max:150',
            'hours_weekday_morning' => 'required|string|max:100',
            'hours_weekday_morning_pooja' => 'required|string|max:100',
            'hours_weekday_evening' => 'required|string|max:100',
            'hours_weekday_evening_pooja' => 'required|string|max:100',
            'hours_weekend' => 'required|string|max:100',
            'hours_weekend_pooja' => 'required|string|max:100',
            'stripe_enabled' => 'nullable|boolean',
            'stripe_mode' => 'nullable|string|in:test,live',
            'enabled_payment_methods' => 'nullable|array',
            'enabled_payment_methods.*' => 'string|in:Cash,Bank Transfer,Cheque,EFT Terminal',
            'system_notification_email' => 'nullable|email|max:255',
            'temple_opening_time' => 'required|string|max:10',
            'temple_closing_time' => 'required|string|max:10',
            'low_stock_threshold' => 'required|numeric|min:0',
            'max_advance_booking_days' => 'required|integer|min:1',
            'online_pooja_shipping_charge' => 'required|numeric|min:0',
            'recaptcha_enabled' => 'nullable|boolean',
            'thermal_printer_enabled' => 'nullable|boolean',
            'thermal_printer_ip' => 'nullable|string|max:255',
            'thermal_printer_port' => 'nullable|integer|min:1|max:65535',
        ]);

        // Image path settings should stay portable between environments (local vs production
        // have different domains). If someone pastes a full URL that happens to match THIS
        // request's own origin (an easy copy-paste-from-address-bar mistake), strip it down to
        // a relative path so the same database row works correctly wherever it's loaded —
        // a genuinely external URL (a real CDN/off-site image) is left untouched.
        $normalizeImagePath = function (?string $value) use ($request) {
            $value = trim((string) $value);
            if ($value === '') {
                return $value;
            }
            $ownOrigin = rtrim($request->getSchemeAndHttpHost(), '/');
            if (str_starts_with($value, $ownOrigin . '/')) {
                return substr($value, strlen($ownOrigin));
            }
            return $value;
        };

        \App\Models\Setting::set('system_mode', $request->system_mode);
        if ($request->has('testing_email_handling')) {
            \App\Models\Setting::set('testing_email_handling', $request->testing_email_handling);
        }
        \App\Models\Setting::set('temple_name', $request->temple_name);
        \App\Models\Setting::set('temple_subtitle', $request->temple_subtitle);
        \App\Models\Setting::set('temple_eyebrow', $request->temple_eyebrow);
        \App\Models\Setting::set('temple_description', $request->temple_description);
        \App\Models\Setting::set('temple_address', $request->temple_address);
        \App\Models\Setting::set('temple_phone', $request->temple_phone);
        \App\Models\Setting::set('temple_email', $request->temple_email);
        \App\Models\Setting::set('temple_abn', $request->temple_abn);
        \App\Models\Setting::set('temple_website', $request->temple_website);
        \App\Models\Setting::set('temple_legal_name', $request->temple_legal_name);
        \App\Models\Setting::set('donation_account_name', $request->donation_account_name);
        \App\Models\Setting::set('donation_bank_name', $request->donation_bank_name);
        \App\Models\Setting::set('donation_bsb', $request->donation_bsb);
        \App\Models\Setting::set('donation_account_number', $request->donation_account_number);
        \App\Models\Setting::set('donation_receipt_email', $request->donation_receipt_email);
        \App\Models\Setting::set('donation_coordinator_emails', $request->donation_coordinator_emails ?? '');
        \App\Models\Setting::set('currency_code', strtoupper($request->currency_code));
        \App\Models\Setting::set('temple_logo', $normalizeImagePath($request->temple_logo));
        \App\Models\Setting::set('admin_logo_icon', $normalizeImagePath($request->admin_logo_icon));
        \App\Models\Setting::set('admin_logo_text', $request->admin_logo_text ?: 'SSVK ERP');
        \App\Models\Setting::set('temple_hero_image', $normalizeImagePath($request->temple_hero_image));
        \App\Models\Setting::set('temple_story_image', $normalizeImagePath($request->temple_story_image));
        \App\Models\Setting::set('temple_worship_image', $normalizeImagePath($request->temple_worship_image));
        $themeColors = [
            'saffron-garden' => ['#c45b2c', '#e5ad45', '#24382f'],
            'lotus-teal' => ['#087f8c', '#e7b85b', '#123f4a'],
            'marigold-night' => ['#e28a24', '#f6c85f', '#25213b'],
            'rose-sandal' => ['#b84c65', '#e9b678', '#432936'],
            'custom' => [$request->theme_primary_color, $request->theme_accent_color, $request->theme_dark_color],
        ];
        [$primaryColor, $accentColor, $darkColor] = $themeColors[$request->theme_preset];
        \App\Models\Setting::set('theme_preset', $request->theme_preset);
        \App\Models\Setting::set('theme_primary_color', $primaryColor);
        \App\Models\Setting::set('theme_accent_color', $accentColor);
        \App\Models\Setting::set('theme_dark_color', $darkColor);
        \App\Models\Setting::set('brand_title', $request->brand_title);
        \App\Models\Setting::set('brand_subtitle', $request->brand_subtitle ?? '');
        \App\Models\Setting::set('hours_weekday_morning', $request->hours_weekday_morning);
        \App\Models\Setting::set('hours_weekday_morning_pooja', $request->hours_weekday_morning_pooja);
        \App\Models\Setting::set('hours_weekday_evening', $request->hours_weekday_evening);
        \App\Models\Setting::set('hours_weekday_evening_pooja', $request->hours_weekday_evening_pooja);
        \App\Models\Setting::set('hours_weekend', $request->hours_weekend);
        \App\Models\Setting::set('hours_weekend_pooja', $request->hours_weekend_pooja);
        \App\Models\Setting::set('stripe_enabled', $request->boolean('stripe_enabled') ? '1' : '0');
        \App\Models\Setting::set('stripe_mode', $request->stripe_mode === 'live' && \App\Services\StripeConfigService::liveAllowed() ? 'live' : 'test');
        \App\Models\Setting::set('enabled_payment_methods', json_encode($request->input('enabled_payment_methods', [])));
        // From now on a method switched off here is also refused server-side (PaymentMethods::rule()).
        \App\Models\Setting::set('payment_methods_enforced', '1');
        \App\Models\Setting::set('system_notification_email', $request->system_notification_email ?? '');
        \App\Models\Setting::set('temple_opening_time', $request->temple_opening_time);
        \App\Models\Setting::set('temple_closing_time', $request->temple_closing_time);
        \App\Models\Setting::set('low_stock_threshold', $request->low_stock_threshold);
        \App\Models\Setting::set('max_advance_booking_days', $request->max_advance_booking_days);
        \App\Models\Setting::set('online_pooja_shipping_charge', $request->online_pooja_shipping_charge);
        \App\Models\Setting::set('recaptcha_enabled', $request->boolean('recaptcha_enabled') ? '1' : '0');
        \App\Models\Setting::set('thermal_printer_enabled', $request->boolean('thermal_printer_enabled') ? '1' : '0');
        \App\Models\Setting::set('thermal_printer_ip', trim((string) $request->thermal_printer_ip));
        \App\Models\Setting::set('thermal_printer_port', $request->thermal_printer_port ?: 9100);

        return redirect()->back()->with('success', 'System settings updated successfully.');
    })->name('admin.settings.update');

    // Thermal printer "Test Print" button — same 'settings'/edit gate as admin.settings.update
    // above, checked inside the controller itself (ThermalPrintController::test()) since this
    // sits in the generic 'auth' group rather than a role-specific one.
    Route::post('/admin/settings/test-thermal-printer', [\App\Http\Controllers\ThermalPrintController::class, 'test'])->name('admin.settings.testThermalPrinter');

    // EFT terminal registry management moved to its own route group below (role:Admin,
    // Committee,Event Coordinator,Ticket Controller) — an event-admin coordinator or
    // ticket-admin controller needs to reach the EFT Terminal Settings page too, and this
    // role.admin group hard-blocks anyone whose active_role isn't literally 'Admin'.

    // Role Permissions (configurable access grid per role)
    Route::get('/admin/role-permissions', [\App\Http\Controllers\RolePermissionController::class, 'index'])->name('admin.role-permissions.index');
    Route::post('/admin/role-permissions/{role}', [\App\Http\Controllers\RolePermissionController::class, 'update'])->name('admin.role-permissions.update');

    // QR Links (short, printable URLs that can be repointed to a new target later)
    Route::get('/admin/manage-qr-links', [\App\Http\Controllers\QrLinkController::class, 'index'])->name('admin.qrlinks.index');
    Route::post('/admin/qr-link/store', [\App\Http\Controllers\QrLinkController::class, 'store'])->name('admin.qrlinks.store');
    Route::post('/admin/qr-link/update/{id}', [\App\Http\Controllers\QrLinkController::class, 'update'])->name('admin.qrlinks.update');
    Route::delete('/admin/qr-link/delete/{id}', [\App\Http\Controllers\QrLinkController::class, 'destroy'])->name('admin.qrlinks.delete');

    Route::get('/admin/logs', [\App\Http\Controllers\LogController::class, 'index'])->name('admin.logs.index');

    // Leave Requests Route (Admin management)
    Route::get('/admin/manage-leaves', [TrusteeController::class, 'manageLeaves'])->name('admin.leaves.index');
    Route::post('/admin/leaves/status/{id}', [PriestController::class, 'updateLeaveStatus'])->name('admin.leaves.status');
});

// ============================================
// SYSTEM USERS (Admin full access; Committee restricted to lower-authority roles only —
// see SystemUserController's own role-hierarchy checks, built on RolePermission::levels())
// ============================================
Route::middleware(['auth', 'role:Admin,Committee'])->group(function () {
    Route::get('/admin/users', [\App\Http\Controllers\SystemUserController::class, 'index'])->name('admin.users.index');
    Route::post('/admin/users', [\App\Http\Controllers\SystemUserController::class, 'store'])->name('admin.users.store');
    Route::post('/admin/users/{targetUser}', [\App\Http\Controllers\SystemUserController::class, 'update'])->name('admin.users.update');
    Route::post('/admin/users/{targetUser}/toggle-status', [\App\Http\Controllers\SystemUserController::class, 'toggleStatus'])->name('admin.users.toggle-status');
    Route::get('/admin/users/{targetUser}/event-access', [\App\Http\Controllers\SystemUserController::class, 'eventAccess'])->name('admin.users.event-access');
    Route::post('/admin/users/{targetUser}/send-reset-link', [\App\Http\Controllers\SystemUserController::class, 'sendResetLink'])->name('admin.users.send-reset-link');
    Route::post('/admin/users/{targetUser}/toggle-2fa', [\App\Http\Controllers\SystemUserController::class, 'toggleTwoFactor'])->name('admin.users.toggle-2fa');
    Route::post('/admin/users/{targetUser}/username', [\App\Http\Controllers\SystemUserController::class, 'setUsername'])->name('admin.users.set-username');
    Route::post('/admin/users/{targetUser}/pos-pin/reset-lockout', [\App\Http\Controllers\SystemUserController::class, 'resetPosPinLockout'])->name('admin.pos-pin.reset-lockout');
    Route::post('/admin/users/{targetUser}/pos-pin/send-setup-link', [\App\Http\Controllers\SystemUserController::class, 'sendPosPinSetupLink'])->name('admin.pos-pin.send-setup-link');
});

// ============================================
// BOOKINGS / EVENTS MANAGEMENT (Admin + Committee)
// ============================================
Route::middleware(['auth', 'role:Admin,Committee'])->group(function () {
    // Admin Booking Management Routes
    Route::get('/admin/manage-bookings', [BookingController::class, 'manageBookings'])->name('admin.bookings.index');
    Route::post('/admin/bookings/override-priest/{id}', [BookingController::class, 'overridePriest'])->name('admin.bookings.override-priest');
    Route::post('/admin/bookings/reschedule/{id}', [BookingController::class, 'reschedule'])->name('admin.bookings.reschedule');
    Route::post('/admin/bookings/status/{id}', [BookingController::class, 'updateStatus'])->name('admin.bookings.update-status');
    Route::post('/admin/bookings/confirm-notify/{id}', [BookingController::class, 'confirmAndNotify'])->name('admin.bookings.confirm-notify');

    // Operations › Slots & blocks — the weekly booking pattern and one-off closures.
    Route::get('/admin/booking-slots', [\App\Http\Controllers\BookingSlotsController::class, 'index'])->name('admin.booking-slots.index');
    Route::post('/admin/booking-slots/weekly', [\App\Http\Controllers\BookingSlotsController::class, 'saveWeekly'])->name('admin.booking-slots.weekly');
    Route::post('/admin/booking-slots/blocks', [\App\Http\Controllers\BookingSlotsController::class, 'storeBlock'])->name('admin.booking-slots.blocks.store');
    Route::delete('/admin/booking-slots/blocks/{id}', [\App\Http\Controllers\BookingSlotsController::class, 'destroyBlock'])->name('admin.booking-slots.blocks.destroy');

    // Pooja Catalog Management Routes — what a booking is made *against* (name/fee/
    // category/description), distinct from the booking records above.
    Route::get('/admin/manage-poojas', [\App\Http\Controllers\PoojaController::class, 'manage'])->name('admin.poojas.index');
    Route::post('/admin/pooja/store', [\App\Http\Controllers\PoojaController::class, 'store'])->name('admin.poojas.store');
    Route::post('/admin/pooja/update/{id}', [\App\Http\Controllers\PoojaController::class, 'update'])->name('admin.poojas.update');
    Route::delete('/admin/pooja/delete/{id}', [\App\Http\Controllers\PoojaController::class, 'destroy'])->name('admin.poojas.delete');

    // Event CRUD & Scheduling Routes
    Route::get('/admin/manage-events', [\App\Http\Controllers\EventController::class, 'manageEvents'])->name('admin.events.index');
    Route::post('/admin/event/store', [\App\Http\Controllers\EventController::class, 'store'])->name('admin.events.store');
    Route::delete('/admin/event/delete/{id}', [\App\Http\Controllers\EventController::class, 'destroy'])->name('admin.events.delete');

    // Priest Routes (Admin management) — route access is intentionally broader than
    // capability; the Role Permissions grid ("Priests" resource) decides what Committee
    // can actually do once inside (view-only by default; see PriestController).
    Route::get('/admin/manage-priests', [PriestController::class, 'managePriests'])->name('admin.priests.index');
    Route::get('/admin/add-priest', [PriestController::class, 'addPriestPage'])->name('admin.priests.create');
    Route::post('/admin/priest/store', [PriestController::class, 'storePriest'])->name('admin.priests.store');
    Route::get('/admin/priest/view/{id}', [PriestController::class, 'viewPriest'])->name('admin.priests.view');
    Route::get('/admin/priest/edit/{id}', [PriestController::class, 'editPriest'])->name('admin.priests.edit');
    Route::post('/admin/priest/update/{id}', [PriestController::class, 'updatePriest'])->name('admin.priests.update');
    Route::delete('/admin/priest/delete/{id}', [PriestController::class, 'deletePriest'])->name('admin.priests.delete');

    // Devotee Routes (Admin management) — see PriestController comment above.
    Route::get('/admin/manage-devotees', [DevoteeController::class, 'manageDevotees'])->name('admin.devotees.index');
    Route::get('/admin/add-devotee', [DevoteeController::class, 'addDevoteePage'])->name('admin.devotees.create');
    Route::post('/admin/devotee/store', [DevoteeController::class, 'storeDevotee'])->name('admin.devotees.store');
    Route::post('/admin/devotee/update/{id}', [DevoteeController::class, 'updateDevotee'])->name('admin.devotees.update');
    Route::delete('/admin/devotee/delete/{id}', [DevoteeController::class, 'deleteDevotee'])->name('admin.devotees.delete');

    // Trustee CRUD Routes (Admin management) — see PriestController comment above.
    Route::get('/admin/manage-trustees', [TrusteeController::class, 'manageTrustees'])->name('admin.trustees.index');
    Route::get('/admin/add-trustee', [TrusteeController::class, 'addTrusteePage'])->name('admin.trustees.create');
    Route::post('/admin/trustee/store', [TrusteeController::class, 'storeTrustee'])->name('admin.trustees.store');
    Route::post('/admin/trustee/update/{id}', [TrusteeController::class, 'updateTrustee'])->name('admin.trustees.update');
    Route::delete('/admin/trustee/delete/{id}', [TrusteeController::class, 'deleteTrustee'])->name('admin.trustees.delete');

    // Staff CRUD Routes (Admin management) — see PriestController comment above.
    Route::get('/admin/manage-staff', [StaffController::class, 'manageStaff'])->name('admin.staff.index');
    Route::get('/admin/add-staff', [StaffController::class, 'addStaffPage'])->name('admin.staff.create');
    Route::post('/admin/staff/store', [StaffController::class, 'storeStaff'])->name('admin.staff.store');
    Route::post('/admin/staff/update/{id}', [StaffController::class, 'updateStaff'])->name('admin.staff.update');
    Route::delete('/admin/staff/delete/{id}', [StaffController::class, 'deleteStaff'])->name('admin.staff.delete');

    // Accountant CRUD Routes (Admin management) — see PriestController comment above.
    Route::get('/admin/manage-accountants', [AccountantController::class, 'manageAccountants'])->name('admin.accountants.index');
    Route::get('/admin/add-accountant', [AccountantController::class, 'addAccountantPage'])->name('admin.accountants.create');
    Route::post('/admin/accountant/store', [AccountantController::class, 'storeAccountant'])->name('admin.accountants.store');
    Route::post('/admin/accountant/update/{id}', [AccountantController::class, 'updateAccountant'])->name('admin.accountants.update');
    Route::delete('/admin/accountant/delete/{id}', [AccountantController::class, 'deleteAccountant'])->name('admin.accountants.delete');

});

// ============================================
// ORGANISATION (Admin + Committee): the yearly committee, temple members and their
// subscriptions, sub-committees with tasks, and email groups. See the
// 2026_12_02_000000_create_organisation_modules migration for the model.
// ============================================
Route::middleware(['auth', 'role:Admin,Committee'])->group(function () {
    $c = \App\Http\Controllers\CommitteeTermController::class;
    Route::get('/admin/committee', [$c, 'index'])->name('admin.committee.index');
    Route::redirect('/admin/manage-committee', '/admin/committee');
    Route::post('/admin/committee/terms', [$c, 'storeTerm'])->name('admin.committee.terms.store');
    Route::post('/admin/committee/terms/{term}', [$c, 'updateTerm'])->name('admin.committee.terms.update');
    Route::post('/admin/committee/terms/{term}/current', [$c, 'makeCurrent'])->name('admin.committee.terms.current');
    Route::delete('/admin/committee/terms/{term}', [$c, 'destroyTerm'])->name('admin.committee.terms.destroy');
    Route::post('/admin/committee/terms/{term}/members', [$c, 'storeMember'])->name('admin.committee.members.store');
    Route::post('/admin/committee/members/{member}', [$c, 'updateMember'])->name('admin.committee.members.update');
    Route::delete('/admin/committee/members/{member}', [$c, 'destroyMember'])->name('admin.committee.members.destroy');
    Route::post('/admin/committee/positions', [$c, 'savePosition'])->name('admin.committee.positions.store');
    Route::post('/admin/committee/positions/{position}', [$c, 'savePosition'])->name('admin.committee.positions.update');
    Route::delete('/admin/committee/positions/{position}', [$c, 'destroyPosition'])->name('admin.committee.positions.destroy');

    $m = \App\Http\Controllers\TempleMemberController::class;
    Route::get('/admin/members', [$m, 'index'])->name('admin.members.index');
    Route::get('/admin/members/export', [$m, 'export'])->name('admin.members.export');
    Route::post('/admin/members', [$m, 'store'])->name('admin.members.store');
    Route::post('/admin/members/{member}', [$m, 'update'])->name('admin.members.update');
    Route::delete('/admin/members/{member}', [$m, 'destroy'])->name('admin.members.destroy');
    Route::post('/admin/members/{member}/payment', [$m, 'recordPayment'])->name('admin.members.payment');
    Route::post('/admin/members-year/raise', [$m, 'raiseYear'])->name('admin.members.raise');
    Route::post('/admin/member-types', [$m, 'saveType'])->name('admin.members.types.store');
    Route::post('/admin/member-types/{type}', [$m, 'saveType'])->name('admin.members.types.update');

    $s = \App\Http\Controllers\SubcommitteeController::class;
    Route::get('/admin/subcommittees', [$s, 'index'])->name('admin.subcommittees.index');
    Route::post('/admin/subcommittees', [$s, 'store'])->name('admin.subcommittees.store');
    Route::get('/admin/subcommittees/{sub}', [$s, 'show'])->name('admin.subcommittees.show');
    Route::post('/admin/subcommittees/{sub}', [$s, 'update'])->name('admin.subcommittees.update');
    Route::delete('/admin/subcommittees/{sub}', [$s, 'destroy'])->name('admin.subcommittees.destroy');
    Route::post('/admin/subcommittees/{sub}/people', [$s, 'addPerson'])->name('admin.subcommittees.people.store');
    Route::post('/admin/subcommittees/{sub}/people/{person}', [$s, 'updatePerson'])->name('admin.subcommittees.people.update');
    Route::delete('/admin/subcommittees/{sub}/people/{person}', [$s, 'removePerson'])->name('admin.subcommittees.people.destroy');
    Route::post('/admin/subcommittees/{sub}/tasks', [$s, 'saveTask'])->name('admin.subcommittees.tasks.store');
    Route::post('/admin/subcommittees/{sub}/tasks/{task}', [$s, 'saveTask'])->name('admin.subcommittees.tasks.update');
    Route::post('/admin/subcommittees/{sub}/tasks/{task}/status', [$s, 'taskStatus'])->name('admin.subcommittees.tasks.status');
    Route::delete('/admin/subcommittees/{sub}/tasks/{task}', [$s, 'destroyTask'])->name('admin.subcommittees.tasks.destroy');

    $e = \App\Http\Controllers\EmailGroupController::class;
    Route::get('/admin/email-groups', [$e, 'index'])->name('admin.email-groups.index');
    Route::post('/admin/email-groups', [$e, 'store'])->name('admin.email-groups.store');
    Route::post('/admin/email-groups/{group}', [$e, 'update'])->name('admin.email-groups.update');
    Route::delete('/admin/email-groups/{group}', [$e, 'destroy'])->name('admin.email-groups.destroy');
    Route::post('/admin/email-groups/{group}/send', [$e, 'send'])->name('admin.email-groups.send');
});

// Event Console — a role:Admin,Committee route by default (matching every other
// events/donations route's "broader than capability" pattern), but ALSO reachable by an
// Event Coordinator scoped to just their assigned event; the controller does that finer
// per-event_id check itself since RoleMiddleware has no concept of a specific record.
// Event tickets — manager, counter and door check-in. Each action checks the event's own
// coordinator level (EventTicketAccess); RoleMiddleware only knows roles, not events.
Route::middleware(['auth', 'role:Admin,Committee,Event Coordinator'])->prefix('/admin/events/{event}/tickets')->group(function () {
    $m = \App\Http\Controllers\EventTicketManageController::class;
    $c = \App\Http\Controllers\EventTicketCounterController::class;
    Route::get('/', [$m, 'show'])->name('admin.events.tickets');
    Route::post('/settings', [$m, 'saveSettings'])->name('admin.events.tickets.settings');
    Route::post('/design', [$m, 'saveDesign'])->name('admin.events.tickets.design');
    Route::get('/design/preview', [$m, 'previewDesign'])->name('admin.events.tickets.design.preview');
    Route::post('/types', [$m, 'storeType'])->name('admin.events.tickets.types.store');
    Route::post('/types/{type}', [$m, 'updateType'])->name('admin.events.tickets.types.update');
    Route::post('/types/{type}/delete', [$m, 'deleteType'])->name('admin.events.tickets.types.delete');
    Route::post('/sessions', [$m, 'storeSession'])->name('admin.events.tickets.sessions.store');
    Route::post('/sessions/{session}/delete', [$m, 'deleteSession'])->name('admin.events.tickets.sessions.delete');
    Route::post('/promos', [$m, 'storePromo'])->name('admin.events.tickets.promos.store');
    Route::post('/promos/{promo}/delete', [$m, 'deletePromo'])->name('admin.events.tickets.promos.delete');
    Route::post('/questions', [$m, 'storeQuestion'])->name('admin.events.tickets.questions.store');
    Route::post('/questions/{question}/delete', [$m, 'deleteQuestion'])->name('admin.events.tickets.questions.delete');
    Route::post('/comp', [$m, 'storeComp'])->name('admin.events.tickets.comp');
    Route::get('/orders/{order}', [$m, 'showOrder'])->name('admin.events.tickets.order');
    Route::post('/orders/{order}/resend', [$m, 'resendOrder'])->name('admin.events.tickets.order.resend');
    Route::post('/orders/{order}/update', [$m, 'updateOrder'])->name('admin.events.tickets.order.update');
    Route::post('/orders/{order}/cancel', [$m, 'cancelOrder'])->name('admin.events.tickets.order.cancel');
    Route::post('/orders/{order}/check-stripe', [$m, 'checkStripe'])->name('admin.events.tickets.order.checkStripe');
    Route::get('/orders/{order}/print', [$c, 'printOrder'])->name('admin.events.tickets.print');
    Route::post('/books', [$m, 'storeBooks'])->name('admin.events.tickets.books.store');
    Route::post('/books/{book}/issue', [$m, 'issueBook'])->name('admin.events.tickets.books.issue');
    Route::post('/books/{book}/return', [$m, 'returnBook'])->name('admin.events.tickets.books.return');
    Route::get('/books/{book}/print', [$m, 'printBook'])->name('admin.events.tickets.books.print');
    Route::post('/waitlist/{entry}', [$m, 'waitlistAction'])->name('admin.events.tickets.waitlist');
    Route::post('/settle', [$m, 'settle'])->name('admin.events.tickets.settle');
    Route::get('/export', [$m, 'export'])->name('admin.events.tickets.export');
    Route::get('/counter', [$c, 'show'])->name('admin.events.tickets.counter');
    Route::post('/counter/quote', [$c, 'quote'])->name('admin.events.tickets.counter.quote');
    Route::post('/counter/cash', [$c, 'storeCash'])->name('admin.events.tickets.counter.cash');
    Route::get('/check-in', [$c, 'checkinPage'])->name('admin.events.tickets.checkin');
    Route::post('/check-in/lookup', [$c, 'lookup'])->name('admin.events.tickets.checkin.lookup');
    Route::post('/check-in/admit', [$c, 'admit'])->name('admin.events.tickets.checkin.admit');
    Route::post('/check-in/undo', [$c, 'undo'])->name('admin.events.tickets.checkin.undo');
    Route::get('/check-in/stats', [$c, 'stats'])->name('admin.events.tickets.checkin.stats');
    Route::get('/door-list', [$c, 'doorList'])->name('admin.events.tickets.doorList');
});

Route::middleware(['auth', 'role:Admin,Committee,Event Coordinator'])->group(function () {
    // {event} accepts either the slug (every link generated in-app uses it) or the numeric
    // event_id (old bookmarks, QR codes printed before the slug existed) — see
    // EventConsoleController::show()'s resolution at the top of the method.
    Route::get('/admin/events/{event}/portal', [\App\Http\Controllers\EventConsoleController::class, 'show'])->name('admin.events.portal');
    Route::post('/admin/events/{event}/portal/donate-devotee', [\App\Http\Controllers\DonationController::class, 'storeDevoteeDonation'])->name('admin.events.portal.storeDevotee');
    Route::post('/admin/events/{event}/portal/donate-guest', [\App\Http\Controllers\DonationController::class, 'storeGuestDonation'])->name('admin.events.portal.storeGuest');
    // Event-admin-only EFTPOS management (Refund/Logon/Reprint/Pairing) — DonationController's
    // own canManageEftForEvent() does the finer per-event, admin-level check; this route group
    // only gets the request as far as "some kind of console user", same broader-than-capability
    // pattern as everything else in this group.
    Route::post('/admin/events/{event}/eft/refund/{transaction}', [\App\Http\Controllers\DonationController::class, 'refundEftCharge'])->name('admin.events.eft.refund');
    Route::post('/admin/events/{event}/eft/logon', [\App\Http\Controllers\DonationController::class, 'logonLinkly'])->name('admin.events.eft.logon');
    Route::post('/admin/events/{event}/eft/reprint/{sessionId}', [\App\Http\Controllers\DonationController::class, 'reprintEftReceipt'])->name('admin.events.eft.reprint');
    Route::post('/admin/events/{event}/eft/pair', [\App\Http\Controllers\DonationController::class, 'pairEftFromConsole'])->name('admin.events.eft.pair');
    // The counter-style POS donation page — a pos-level coordinator's only reachable page;
    // everyone else who can add donations can use it too as a faster alternative to the
    // full console's Quick Entry. Saves through the same storeDevotee/storeGuest routes above.
    Route::get('/admin/events/{event}/pos', [\App\Http\Controllers\PosDonationController::class, 'show'])->name('admin.events.pos');
    // "Find Existing Devotee" — prefills the Donor Details form, see PosDonationController::
    // searchDevotee()'s own docblock for what it does and doesn't do.
    Route::get('/admin/events/{event}/pos/search-devotee', [\App\Http\Controllers\PosDonationController::class, 'searchDevotee'])->name('admin.events.pos.search-devotee');
    Route::get('/admin/events/{event}/pos/pending-payments', [\App\Http\Controllers\PosDonationController::class, 'pendingPayments'])->name('admin.events.pos.pending-payments');
    Route::get('/admin/events/{event}/pos/recent-transactions', [\App\Http\Controllers\PosDonationController::class, 'recentTransactions'])->name('admin.events.pos.recent-transactions');
    // Also reachable here so the console's inline Settings pane works for an Event
    // Coordinator scoped to their own event — EventController::update() does the finer
    // per-event_id check itself, same pattern as the console route above.
    Route::post('/admin/event/update/{id}', [\App\Http\Controllers\EventController::class, 'update'])->name('admin.events.update');

    // Event Coordinator assignment (per-event) — reachable by the system Admin (from Manage
    // Events) or by an event-admin coordinator managing their own event's coordinators from
    // this same console; EventCoordinatorController::canManageCoordinators() does the finer
    // per-event, per-level check itself.
    Route::get('/admin/events/{event}/coordinators', [\App\Http\Controllers\EventCoordinatorController::class, 'index'])->name('admin.events.coordinators.index');
    Route::post('/admin/events/{event}/coordinators', [\App\Http\Controllers\EventCoordinatorController::class, 'store'])->name('admin.events.coordinators.store');
    Route::post('/admin/events/{event}/coordinators/{user}/level', [\App\Http\Controllers\EventCoordinatorController::class, 'updateLevel'])->name('admin.events.coordinators.updateLevel');
    Route::post('/admin/events/{event}/coordinators/{user}/send-reset-link', [\App\Http\Controllers\EventCoordinatorController::class, 'sendResetLink'])->name('admin.events.coordinators.sendResetLink');
    Route::post('/admin/events/{event}/coordinators/{user}/toggle-lock', [\App\Http\Controllers\EventCoordinatorController::class, 'toggleLock'])->name('admin.events.coordinators.toggleLock');
    Route::post('/admin/events/{event}/coordinators/{user}/pos-credentials', [\App\Http\Controllers\EventCoordinatorController::class, 'overridePosCredentials'])->name('admin.events.coordinators.overridePosCredentials');
    Route::delete('/admin/events/{event}/coordinators/{user}', [\App\Http\Controllers\EventCoordinatorController::class, 'destroy'])->name('admin.events.coordinators.destroy');
});

// Export needs its own group: the main Manage Donations page's export button is used by
// Admin/Committee/Accountant, while the Event Console's export button (same route) is used
// by an Event Coordinator scoped to their own event — a role list broader than any single
// existing group. The controller narrows actual access from there (see DonationController::export()).
Route::middleware(['auth', 'role:Admin,Committee,Accountant,Event Coordinator'])->group(function () {
    Route::get('/admin/donations/export', [\App\Http\Controllers\DonationController::class, 'export'])->name('admin.donations.export');
});

// Admin Chat Support Routes — kept outside the Admin/Committee-only group above because
// the "Support Chats" resource must be independently grantable to any role via Role
// Management (same reasoning as the /admin/dashboard chat tabs). ChatController's methods
// already self-enforce via RolePermission::can(session('active_role', ...), 'chats', ...),
// so auth is the only route-level requirement here.
Route::middleware(['auth'])->group(function () {
    Route::get('/admin/chats/active', [\App\Http\Controllers\ChatController::class, 'staffGetActiveSessions'])->name('admin.chats.active');
    Route::get('/admin/chats/history', [\App\Http\Controllers\ChatController::class, 'staffGetEndedSessions'])->name('admin.chats.history');
    Route::get('/admin/chats/{session}/messages', [\App\Http\Controllers\ChatController::class, 'staffGetMessages'])->name('admin.chats.messages');
    Route::post('/admin/chats/{session}/reply', [\App\Http\Controllers\ChatController::class, 'staffSendReply'])->name('admin.chats.reply');
    Route::post('/admin/chats/{session}/end', [\App\Http\Controllers\ChatController::class, 'staffEndSession'])->name('admin.chats.end');
});

// ============================================
// DONATIONS MANAGEMENT (Admin + Committee + Accountant)
// Route access is intentionally broader than the actual view/add/edit/delete
// capability — the Role Permissions grid ("Donations" resource) decides what
// each of these roles can actually do once inside; see DonationController.
// ============================================
// Event Coordinator is included here too — the route stays broader than the actual
// capability, same pattern as the comment above describes for Admin/Committee/Accountant.
// DonationController's per-event, per-level checks (see canManageDonationForEvent(), and the
// equivalent inline check in deleteGuestDonation()/deleteDevoteeDonation()) do the real
// narrowing: a coordinator only reaches past those checks for their own event, and only at
// entry/admin level — 'view' level stays blocked there regardless of this gate.
Route::middleware(['auth', 'role:Admin,Committee,Accountant,Event Coordinator'])->group(function () {
    Route::get('/admin/manage-donations', [\App\Http\Controllers\DonationController::class, 'manageDonations'])->name('admin.donations.index');
    Route::post('/admin/donation/store-devotee', [\App\Http\Controllers\DonationController::class, 'storeDevoteeDonation'])->name('admin.donations.storeDevotee');
    Route::post('/admin/donation/store-guest', [\App\Http\Controllers\DonationController::class, 'storeGuestDonation'])->name('admin.donations.storeGuest');
    Route::post('/admin/donation/update-devotee/{id}', [\App\Http\Controllers\DonationController::class, 'updateDevoteeDonation'])->name('admin.donations.updateDevotee');
    Route::post('/admin/donation/update-guest/{id}', [\App\Http\Controllers\DonationController::class, 'updateGuestDonation'])->name('admin.donations.updateGuest');
    Route::post('/admin/donation/update-guest-donor/{id}', [\App\Http\Controllers\DonationController::class, 'updateGuestDonor'])->name('admin.donations.updateGuestDonor');
    Route::delete('/admin/donation/delete-devotee/{id}', [\App\Http\Controllers\DonationController::class, 'deleteDevoteeDonation'])->name('admin.donations.deleteDevotee');
    Route::delete('/admin/donation/delete-guest/{id}', [\App\Http\Controllers\DonationController::class, 'deleteGuestDonation'])->name('admin.donations.deleteGuest');
    Route::post('/admin/donation/resend-receipt/{type}/{id}', [\App\Http\Controllers\DonationController::class, 'resendReceipt'])->name('admin.donations.resendReceipt');
    Route::post('/admin/donation/approve-guest/{id}', [\App\Http\Controllers\DonationController::class, 'approveGuestDonation'])->name('admin.donations.approveGuest');
    Route::post('/admin/donation/approve-devotee/{id}', [\App\Http\Controllers\DonationController::class, 'approveDevoteeDonation'])->name('admin.donations.approveDevotee');
    Route::post('/admin/donation/check-stripe-status/{type}/{id}', [\App\Http\Controllers\DonationController::class, 'checkStripeStatus'])->name('admin.donations.checkStripeStatus');
    Route::post('/admin/donation/add-payment-guest/{id}', [\App\Http\Controllers\DonationController::class, 'addGuestPayment'])->name('admin.donations.addPaymentGuest');
    Route::post('/admin/donation/add-payment-devotee/{id}', [\App\Http\Controllers\DonationController::class, 'addDevoteePayment'])->name('admin.donations.addPaymentDevotee');
    Route::post('/admin/donation/complete-guest-payment/{id}', [\App\Http\Controllers\DonationController::class, 'completeGuestPendingPayment'])->name('admin.donations.completeGuestPayment');
    Route::post('/admin/donation/confirm-payment/{paymentId}', [\App\Http\Controllers\DonationController::class, 'confirmPayment'])->name('admin.donations.confirmPayment');
    Route::post('/admin/donation/cancel-pending-payment/{paymentId}', [\App\Http\Controllers\DonationController::class, 'cancelPendingPayment'])->name('admin.donations.cancelPendingPayment');
});

// EFT Terminal start/poll/cancel/sendkey are shared by BOTH the donation POS/console flow and
// the standalone Ticket POS (see DonationController's generalised startEftCharge()/
// canUseEftTerminal() — these four act on a Linkly session generically, regardless of what
// it's actually paying for), so this role list is the union of both call sites' roles rather
// than living inside either one's own narrower group.
Route::middleware(['auth', 'role:Admin,Committee,Event Coordinator,Accountant,Priest,Trustee,Staff,Ticket Controller'])->group(function () {
    Route::post('/admin/eft/charge/start', [\App\Http\Controllers\DonationController::class, 'startEftCharge'])->name('admin.eft.charge.start');
    Route::get('/admin/eft/charge/status/{sessionId}', [\App\Http\Controllers\DonationController::class, 'pollEftCharge'])->name('admin.eft.charge.status');
    Route::post('/admin/eft/charge/cancel/{sessionId}', [\App\Http\Controllers\DonationController::class, 'cancelEftCharge'])->name('admin.eft.charge.cancel');
    Route::post('/admin/eft/charge/sendkey/{sessionId}', [\App\Http\Controllers\DonationController::class, 'sendEftKey'])->name('admin.eft.charge.sendkey');

    // CBA Smart Terminal (mx51 SCI) transaction lifecycle — same role list as the Linkly
    // group above, since both providers are usable from the same donation POS/console and
    // Ticket POS call sites.
    Route::post('/admin/cba-sci/terminal-picker/refresh', [\App\Http\Controllers\CbaSciController::class, 'refreshPickerStatus'])->name('admin.cba-sci.terminal-picker.refresh');
    Route::post('/admin/cba-sci/charge/start', [\App\Http\Controllers\CbaSciController::class, 'startPurchase'])->name('admin.cba-sci.charge.start');
    Route::get('/admin/cba-sci/charge/status/{transactionId}', [\App\Http\Controllers\CbaSciController::class, 'poll'])->name('admin.cba-sci.charge.status');
    Route::post('/admin/cba-sci/charge/action/{transactionId}', [\App\Http\Controllers\CbaSciController::class, 'submitAction'])->name('admin.cba-sci.charge.action');
    Route::post('/admin/cba-sci/charge/cancel/{transactionId}', [\App\Http\Controllers\CbaSciController::class, 'cancel'])->name('admin.cba-sci.charge.cancel');
    Route::post('/admin/cba-sci/charge/override/{transactionId}', [\App\Http\Controllers\CbaSciController::class, 'override'])->name('admin.cba-sci.charge.override');
    Route::post('/admin/cba-sci/charge/refund/{transactionId}', [\App\Http\Controllers\CbaSciController::class, 'refund'])->name('admin.cba-sci.charge.refund');

    // Genuine ESC/POS auto-print of a merchant/customer receipt the frontend already holds
    // as plain text (see sci-action-framework.js's printText()) — same role list as the mx51
    // charge lifecycle above, since every one of those pages is a potential caller.
    Route::post('/admin/thermal-print/receipt', [\App\Http\Controllers\ThermalPrintController::class, 'printReceipt'])->name('admin.thermal-print.receipt');
});

// ============================================
// TICKETS — a standalone module, not tied to any Event. Route access is deliberately as
// broad as every non-Devotee role, same "narrowed inline via the Role Permissions grid"
// pattern as Donations above (see TicketController) — unlike Donations/Events, Tickets has
// no natural "owning" set of roles, so which roles can actually use it is entirely up to
// whatever an Admin grants via that grid, not this route list.
// ============================================
Route::middleware(['auth', 'role:Admin,Committee,Accountant,Priest,Trustee,Staff,Event Coordinator,Ticket Controller'])->group(function () {
    Route::get('/admin/pooja/portal', [\App\Http\Controllers\TicketController::class, 'manageTickets'])->name('admin.tickets.index');
    Route::post('/admin/bookings/store', [BookingController::class, 'store'])->name('admin.bookings.store');
    Route::post('/admin/ticket/store', [\App\Http\Controllers\TicketController::class, 'storeTicket'])->name('admin.tickets.store');
    Route::post('/admin/ticket/update/{id}', [\App\Http\Controllers\TicketController::class, 'updateTicket'])->name('admin.tickets.update');
    Route::delete('/admin/ticket/delete/{id}', [\App\Http\Controllers\TicketController::class, 'deleteTicket'])->name('admin.tickets.delete');

    Route::get('/admin/tickets/pos', [\App\Http\Controllers\TicketController::class, 'posShow'])->name('admin.tickets.pos');
    Route::post('/admin/tickets/order', [\App\Http\Controllers\TicketController::class, 'storeOrder'])->name('admin.tickets.storeOrder');
    Route::get('/admin/tickets/print/{order}', [\App\Http\Controllers\TicketController::class, 'printOrder'])->name('admin.tickets.print');
    Route::post('/admin/tickets/auto-print/{order}', [\App\Http\Controllers\TicketController::class, 'autoPrintOrder'])->name('admin.tickets.autoPrint');

    // Shared by both the event- and tickets-scoped Cash Banking panes — which scope a
    // submission means is carried in the form itself (see CashSettlementController::
    // resolveScopeFromRequest()), re-checked against that scope's own access gate.
    Route::get('/admin/cash-settlement/pane', [\App\Http\Controllers\CashSettlementController::class, 'pane'])->name('admin.cash-settlement.pane');
    Route::post('/admin/cash-settlement/banking', [\App\Http\Controllers\CashSettlementController::class, 'recordBanking'])->name('admin.cash-settlement.recordBanking');
    Route::post('/admin/cash-settlement/run', [\App\Http\Controllers\CashSettlementController::class, 'runSettlement'])->name('admin.cash-settlement.run');
    Route::post('/admin/cash-settlement/{settlement}', [\App\Http\Controllers\CashSettlementController::class, 'updateSettlement'])->name('admin.cash-settlement.update');
    Route::post('/admin/tickets/settings/bank-account', [\App\Http\Controllers\CashSettlementController::class, 'updateTicketBankSettings'])->name('admin.tickets.settings.bankAccount');

    Route::get('/admin/ticket-orders', [\App\Http\Controllers\TicketController::class, 'manageOrders'])->name('admin.tickets.orders');

    // Ticket Console's own Settings pane (POS payment-method override) — same admin-tier
    // gate as the console itself (see TicketController::canManageTicketConsole()).
    Route::post('/admin/tickets/settings', [\App\Http\Controllers\TicketController::class, 'updateSettings'])->name('admin.tickets.settings.update');

    // Ticket Console's own EFTPOS pane — the same shared terminal as the Event Console's
    // EFTPOS pane, scoped to ticket-related transactions (event_id always null). See
    // TicketController::canManageTicketConsole() for the admin-tier gate applied inline.
    Route::post('/admin/tickets/eft/pair', [\App\Http\Controllers\TicketController::class, 'pairEft'])->name('admin.tickets.eft.pair');
    Route::post('/admin/tickets/eft/logon', [\App\Http\Controllers\TicketController::class, 'logonEft'])->name('admin.tickets.eft.logon');
    Route::post('/admin/tickets/eft/reprint/{sessionId}', [\App\Http\Controllers\TicketController::class, 'reprintEftReceipt'])->name('admin.tickets.eft.reprint');
    Route::post('/admin/tickets/eft/refund/{transaction}', [\App\Http\Controllers\TicketController::class, 'refundEftCharge'])->name('admin.tickets.eft.refund');

    // Ticket Controller role assignment — a flat grant (ticket_controllers table), unlike
    // Event Coordinator's per-event pivot. See TicketControllerAssignmentController.
    Route::post('/admin/ticket-controllers', [\App\Http\Controllers\TicketControllerAssignmentController::class, 'store'])->name('admin.ticket-controllers.store');
    Route::post('/admin/ticket-controllers/{user}/level', [\App\Http\Controllers\TicketControllerAssignmentController::class, 'updateLevel'])->name('admin.ticket-controllers.updateLevel');
    Route::post('/admin/ticket-controllers/{user}/toggle-lock', [\App\Http\Controllers\TicketControllerAssignmentController::class, 'toggleLock'])->name('admin.ticket-controllers.toggleLock');
    Route::post('/admin/ticket-controllers/{user}/send-reset-link', [\App\Http\Controllers\TicketControllerAssignmentController::class, 'sendResetLink'])->name('admin.ticket-controllers.sendResetLink');
    Route::delete('/admin/ticket-controllers/{user}', [\App\Http\Controllers\TicketControllerAssignmentController::class, 'destroy'])->name('admin.ticket-controllers.destroy');
});

// ============================================
// EFT TERMINAL SETTINGS — its own page, deliberately reachable by more than just Admin/
// Committee: an event-admin Event Coordinator or admin-level Ticket Controller already has
// full pairing/refund/logon rights over any terminal from their own console (see
// DonationController::canManageEftForEvent() / TicketController::canManageTicketConsole()),
// and needs to be able to register a *new* terminal too — the main Settings page's own
// 'settings' RolePermission wouldn't reach them. See App\Services\EftTerminalAccess for the
// exact authorization (broader for viewing/adding, System-Admin-only for set-default/remove,
// enforced inside EftTerminalController itself).
// ============================================
Route::middleware(['auth', 'role:Admin,Committee,Event Coordinator,Ticket Controller'])->group(function () {
    Route::get('/admin/eft-terminals', [\App\Http\Controllers\EftTerminalController::class, 'index'])->name('admin.eft-terminals.index');
    Route::post('/admin/eft-terminals', [\App\Http\Controllers\EftTerminalController::class, 'store'])->name('admin.eft-terminals.store');
    // Static-path routes registered before the {terminal} wildcard POST routes below, so
    // "add-and-pair" is never swallowed as a {terminal} route-model-binding lookup.
    Route::post('/admin/eft-terminals/add-and-pair', [\App\Http\Controllers\EftTerminalController::class, 'addAndPair'])->name('admin.eft-terminals.addAndPair');
    Route::post('/admin/eft-terminals/mode', [\App\Http\Controllers\EftTerminalController::class, 'updateMode'])->name('admin.eft-terminals.updateMode');
    Route::post('/admin/eft-terminals/receipt-settings', [\App\Http\Controllers\EftTerminalController::class, 'updateReceiptSettings'])->name('admin.eft-terminals.updateReceiptSettings');
    Route::post('/admin/eft-terminals/transaction-limits', [\App\Http\Controllers\EftTerminalController::class, 'updateTransactionLimits'])->name('admin.eft-terminals.updateTransactionLimits');
    Route::post('/admin/eft-terminals/{terminal}', [\App\Http\Controllers\EftTerminalController::class, 'update'])->name('admin.eft-terminals.update');
    Route::post('/admin/eft-terminals/{terminal}/default', [\App\Http\Controllers\EftTerminalController::class, 'setDefault'])->name('admin.eft-terminals.setDefault');
    Route::post('/admin/eft-terminals/{terminal}/select-for-me', [\App\Http\Controllers\EftTerminalController::class, 'selectForMe'])->name('admin.eft-terminals.selectForMe');
    Route::post('/admin/eft-terminals/{terminal}/check-connection', [\App\Http\Controllers\EftTerminalController::class, 'checkConnection'])->name('admin.eft-terminals.checkConnection');
    Route::post('/admin/eft-terminals/{terminal}/cancel-new', [\App\Http\Controllers\EftTerminalController::class, 'cancelNewTerminal'])->name('admin.eft-terminals.cancelNew');
    Route::delete('/admin/eft-terminals/{terminal}', [\App\Http\Controllers\EftTerminalController::class, 'destroy'])->name('admin.eft-terminals.destroy');
    Route::post('/admin/eft/pair', [\App\Http\Controllers\LinklyController::class, 'pair'])->name('admin.eft.pair');
    Route::post('/admin/eft/unpair', [\App\Http\Controllers\LinklyController::class, 'unpair'])->name('admin.eft.unpair');
    Route::post('/admin/cba-sci/pair', [\App\Http\Controllers\CbaSciController::class, 'pair'])->name('admin.cba-sci.pair');
    Route::post('/admin/cba-sci/test', [\App\Http\Controllers\CbaSciController::class, 'testPairing'])->name('admin.cba-sci.test');
    Route::post('/admin/cba-sci/unpair', [\App\Http\Controllers\CbaSciController::class, 'unpair'])->name('admin.cba-sci.unpair');
});

// ============================================
// COMMITTEE ROUTES (Restricted via RoleMiddleware)
// ============================================
Route::middleware(['auth', 'role.committee'])->group(function () {
    Route::get('/committee/dashboard', [CommitteeController::class, 'dashboard'])->name('committee.dashboard');
});

// ============================================
// EVENT COORDINATOR ROUTES — scoped entirely to whichever events this user coordinates
// (event_coordinators pivot), not a role.* middleware since it has no full dashboard,
// just a "My Events" landing page into the per-event console.
// ============================================
Route::middleware(['auth', 'role:Admin,Event Coordinator'])->group(function () {
    Route::get('/admin/my-events', [\App\Http\Controllers\EventCoordinatorController::class, 'myEvents'])->name('event-coordinator.my-events');
});

// ============================================
// DEVOTEE ROUTES (Restricted via RoleMiddleware)
// ============================================
Route::middleware(['auth', 'role.devotee'])->group(function () {
    Route::get('/devotee/dashboard', [DevoteeController::class, 'dashboard'])->name('devotee.dashboard');

    // Devotee Pooja Booking Routes
    Route::get('/devotee/book-pooja', [BookingController::class, 'bookPoojaPage'])->name('devotee.book-pooja');
    Route::get('/devotee/book_pooja', [BookingController::class, 'bookPoojaPage']);
    Route::post('/devotee/book-pooja', [BookingController::class, 'storeBooking'])->name('devotee.book-pooja.post');
    Route::post('/devotee/book_pooja', [BookingController::class, 'storeBooking']);
    Route::post('/devotee/bookings/{id}/cancel', [BookingController::class, 'cancelBooking'])->name('devotee.bookings.cancel');

    // Devotee Payment Routes — Stripe Checkout for a pending pooja booking or a
    // membership purchase (see DevoteeController::showPaymentPage()).
    Route::get('/devotee/payment', [DevoteeController::class, 'showPaymentPage'])->name('devotee.payment');
    Route::get('/devotee/payment/stripe/success', [DevoteeController::class, 'stripeSuccess'])->name('devotee.payment.stripe.success');
    Route::get('/devotee/payment/stripe/cancel', [DevoteeController::class, 'stripeCancel'])->name('devotee.payment.stripe.cancel');

    // Devotee Donation Routes (same Bank/Cash/Online flow as the public donation pages)
    Route::get('/devotee/donate', [\App\Http\Controllers\DonationController::class, 'showDevoteeDonatePage'])->name('devotee.donate');
    Route::post('/devotee/donate', [\App\Http\Controllers\DonationController::class, 'storeDevoteeSelfDonation'])->name('devotee.donate.post');

    // Devotee Chatbot Routes
    Route::get('/devotee/chat/session', [\App\Http\Controllers\ChatController::class, 'getSession'])->name('devotee.chat.session');
    Route::get('/devotee/chat/messages', [\App\Http\Controllers\ChatController::class, 'getMessages'])->name('devotee.chat.messages');
    Route::post('/devotee/chat/send', [\App\Http\Controllers\ChatController::class, 'sendMessage'])->name('devotee.chat.send');
    Route::post('/devotee/chat/end', [\App\Http\Controllers\ChatController::class, 'endSession'])->name('devotee.chat.end');
});

// Not role.devotee-gated — BookingController::downloadReceipt() already enforces its own
// "Admin or the owning devotee" check, and this link is also used from the Pooja Portal's
// Manage Bookings page (staff viewing any booking's receipt, not just a devotee their
// own), which role.devotee would have blocked with a 403 before ever reaching that check.
Route::middleware('auth')->get('/devotee/booking/receipt/{id}', [BookingController::class, 'downloadReceipt'])->name('devotee.bookings.receipt');

// ============================================
// PRIEST ROUTES (Restricted via RoleMiddleware)
// ============================================
Route::middleware(['auth', 'role.priest'])->group(function () {
    Route::get('/priest/dashboard', [PriestController::class, 'dashboard'])->name('priest.dashboard');
    Route::post('/priest/attendance/toggle', [PriestController::class, 'toggleOnlineStatus'])->name('priest.attendance.toggle');
    Route::post('/priest/attendance/present', [PriestController::class, 'markPresent'])->name('priest.attendance.present');
    Route::post('/priest/attendance/end', [PriestController::class, 'endWork'])->name('priest.attendance.end');
    Route::post('/priest/pooja/complete/{id}', [PriestController::class, 'completePooja'])->name('priest.pooja.complete');
    Route::post('/priest/bookings/store', [PriestController::class, 'createBooking'])->name('priest.bookings.store');
    Route::post('/priest/bookings/{id}/cancel', [PriestController::class, 'cancelPooja'])->name('priest.bookings.cancel');
    Route::post('/priest/leave/request', [PriestController::class, 'requestLeave'])->name('priest.leave.request');
});

// ============================================
// TRUSTEE ROUTES (Restricted via RoleMiddleware)
// ============================================
Route::middleware(['auth', 'role.trustee'])->group(function () {
    Route::get('/trustee/dashboard', [TrusteeController::class, 'dashboard'])->name('trustee.dashboard');
});

// ============================================
// STAFF ROUTES (Restricted via RoleMiddleware)
// ============================================
Route::middleware(['auth', 'role.staff'])->group(function () {
    Route::get('/staff/dashboard', [StaffController::class, 'dashboard'])->name('staff.dashboard');
    Route::post('/staff/attendance/toggle', [StaffController::class, 'toggleOnlineStatus'])->name('staff.attendance.toggle');
    Route::post('/staff/attendance/present', [StaffController::class, 'markPresent'])->name('staff.attendance.present');
    Route::post('/staff/attendance/end', [StaffController::class, 'endWork'])->name('staff.attendance.end');

    // Staff Chat Support Routes
    Route::get('/staff/chats/active', [\App\Http\Controllers\ChatController::class, 'staffGetActiveSessions'])->name('staff.chats.active');
    Route::get('/staff/chats/history', [\App\Http\Controllers\ChatController::class, 'staffGetEndedSessions'])->name('staff.chats.history');
    Route::get('/staff/chats/{session}/messages', [\App\Http\Controllers\ChatController::class, 'staffGetMessages'])->name('staff.chats.messages');
    Route::post('/staff/chats/{session}/reply', [\App\Http\Controllers\ChatController::class, 'staffSendReply'])->name('staff.chats.reply');
    Route::post('/staff/chats/{session}/end', [\App\Http\Controllers\ChatController::class, 'staffEndSession'])->name('staff.chats.end');

    // Staff Offline Counter Routes
    Route::post('/staff/counter/book-pooja', [StaffController::class, 'counterBookPooja'])->name('staff.counter.book-pooja');
    Route::post('/staff/counter/record-donation', [StaffController::class, 'counterRecordDonation'])->name('staff.counter.record-donation');
});

// ============================================
// ACCOUNTANT ROUTES (Restricted via RoleMiddleware)
// ============================================
Route::middleware(['auth', 'role.accountant'])->group(function () {
    Route::get('/accountant/dashboard', [AccountantController::class, 'dashboard'])->name('accountant.dashboard');
});

// ============================================
// COMMON AUTHORIZED AJAX ENDPOINTS
// ============================================
Route::middleware(['auth'])->group(function () {
    // Profile Update Route
    Route::post('/profile/update', [\App\Http\Controllers\ProfileController::class, 'update'])->name('profile.update');

    // Availability AJAX Endpoints
    Route::get('/booking/check-availability', [BookingController::class, 'checkAvailability'])->name('booking.check-availability');
    Route::get('/booking/check-date-status', [BookingController::class, 'checkDateStatus'])->name('booking.check-date-status');

    // "Stay signed in" on the session-expiry warning (public/js/session-timeout.js) — any
    // authenticated request extends the session; this one just does nothing else.
    Route::get('/session/keep-alive', fn () => response()->json(['ok' => true]))->name('session.keep-alive');

    // Pooja booking calendars (counter + portal week view) — JSON, gated inline by the
    // Role Permissions grid's 'bookings' resource (see BookingDeskController::can()).
    Route::prefix('/admin/booking-desk')->name('admin.booking-desk.')->controller(\App\Http\Controllers\BookingDeskController::class)->group(function () {
        Route::get('/week', 'week')->name('week');
        Route::get('/month', 'month')->name('month');
        Route::get('/day', 'day')->name('day');
        Route::get('/devotees', 'devotees')->name('devotees');
        Route::post('/bookings', 'store')->name('store');
        Route::get('/bookings/{id}', 'show')->whereNumber('id')->name('show');
        Route::post('/bookings/{id}/update', 'update')->whereNumber('id')->name('update');
        Route::post('/bookings/{id}/confirm', 'confirm')->whereNumber('id')->name('confirm');
        Route::post('/bookings/{id}/cancel', 'cancel')->whereNumber('id')->name('cancel');
        Route::post('/bookings/{id}/pay', 'pay')->whereNumber('id')->name('pay');
    });

    // Role Switcher Route removed (role switching inside dashboard is deprecated)

    // Admin - Notifications AJAX mark as read
    Route::post('/admin/notifications/mark-read', function () {
        $user = Auth::user();
        if ($user) {
            DB::table('notifications')
                ->where('user_id', $user->id)
                ->update(['is_read' => true, 'updated_at' => now()]);
            return response()->json(['success' => true]);
        }
        return response()->json(['success' => false], 401);
    })->name('admin.notifications.mark-read');
});

// Admin & Accountant only - Salary Management, Payouts and System Reports.
// Previously sat under the plain 'auth' group above with no role check, meaning any
// authenticated user (including a Devotee) could reach these URLs directly.
Route::middleware(['auth', 'role:Admin,Accountant'])->group(function () {
    Route::get('/admin/salaries', [\App\Http\Controllers\SalaryController::class, 'index'])->name('admin.salaries.index');
    Route::post('/admin/salaries/sanction', [\App\Http\Controllers\SalaryController::class, 'sanction'])->name('admin.salaries.sanction');
    Route::get('/admin/reports', [\App\Http\Controllers\SalaryController::class, 'reports'])->name('admin.reports.index');
});

// Operational reports, one per module (each checks the module's own view permission).
// Named under the module so the sidebar keeps that module highlighted.
Route::middleware(['auth'])->group(function () {
    Route::get('/admin/reports/events', [\App\Http\Controllers\ModuleReportController::class, 'events'])->name('admin.events.report');
    Route::get('/admin/reports/pooja-bookings', [\App\Http\Controllers\ModuleReportController::class, 'bookings'])->name('admin.bookings.report');
    Route::get('/admin/reports/inventory', [\App\Http\Controllers\ModuleReportController::class, 'inventory'])->name('admin.inventory.report');
    Route::get('/admin/reports/staff', [\App\Http\Controllers\ModuleReportController::class, 'staff'])->name('admin.salaries.report');
});

// Finance › Xero — configuration (Admin only; nothing here calls Xero yet).
Route::middleware(['auth', 'role:Admin'])->group(function () {
    Route::get('/admin/finance/xero', [\App\Http\Controllers\XeroController::class, 'index'])->name('admin.xero.index');
    Route::post('/admin/finance/xero/connection', [\App\Http\Controllers\XeroController::class, 'saveConnection'])->name('admin.xero.connection');
    Route::post('/admin/finance/xero/mappings', [\App\Http\Controllers\XeroController::class, 'saveMappings'])->name('admin.xero.mappings');
    Route::post('/admin/finance/xero/mappings/approve', [\App\Http\Controllers\XeroController::class, 'approveMappings'])->name('admin.xero.mappings.approve');
    Route::post('/admin/finance/xero/sync', [\App\Http\Controllers\XeroController::class, 'saveSync'])->name('admin.xero.sync');
    Route::get('/admin/finance/xero/callback', [\App\Http\Controllers\XeroController::class, 'callback'])->name('admin.xero.callback');
});

// ============================================
// KIOSK — new, fully separate URL space, deliberately freed up for this exact feature by
// 2026_10_17_000000_rename_kiosk_to_pos.php. /kiosk/pair is the ONLY route reachable with no
// device credential yet (the pairing entry point); everything else under /kiosk requires
// 'kiosk.device'. No 'auth'/'role:*' middleware anywhere in this block — Phase 1 has no
// ordering UI yet, so there is nothing here for a human session to gate (see the kiosk
// feature plan's Phase 2 notes for how a per-device service-account login gets layered in
// later, for the ordering routes only).
// ============================================
Route::get('/kiosk/pair', function () {
    return view('kiosk.pair');
})->name('kiosk.pair');
Route::post('/kiosk/pair', [\App\Http\Controllers\KioskPairingController::class, 'redeem'])->name('kiosk.pair.redeem');

// Register pairing — same "the short code IS the credential" reasoning as kiosk pairing
// above, but public by necessity for a different reason: a register is a normal
// staff-operated browser (not a locked-down kiosk app), visited once on that counter's own
// device to receive its long-lived register_token cookie (see IdentifyRegister).
Route::get('/register/pair', [\App\Http\Controllers\RegisterController::class, 'showPair'])->name('register.pair');
Route::post('/register/pair', [\App\Http\Controllers\RegisterController::class, 'submitPair'])->name('register.pair.submit');

Route::middleware('kiosk.device')->prefix('kiosk')->group(function () {
    // Phase 1: a liveness check only — a future idle-timer/welcome page can call this.
    Route::get('/ping', function (\Illuminate\Http\Request $request) {
        return response()->json(['device' => $request->attributes->get('kiosk_device')->name]);
    })->name('kiosk.ping');
});

// ============================================
// KIOSK — PHASE 2: customer-facing ordering. Page shells are public/unguarded (device-auth
// happens via the page's own JS bootstrap call, same "open page, guarded API" split already
// established by /kiosk/pair above); every API route underneath reuses an EXISTING
// TicketController/DonationController/CbaSciController method completely unmodified — these
// are NEW routes pointed at those same methods, never additions to any existing route's own
// role list, so no existing route's behaviour changes at all.
// ============================================
Route::get('/kiosk/welcome', function () {
    return view('kiosk.welcome');
})->name('kiosk.welcome');
Route::get('/kiosk/order', function () {
    return view('kiosk.order');
})->name('kiosk.order');

Route::middleware('kiosk.device')->prefix('kiosk/api')->group(function () {
    Route::get('/bootstrap', [\App\Http\Controllers\KioskOrderController::class, 'bootstrap'])->name('kiosk.api.bootstrap');

    Route::middleware(['kiosk.device.session', 'kiosk.module:tickets'])->group(function () {
        Route::post('/tickets/checkout', [\App\Http\Controllers\TicketController::class, 'storeOrder'])->name('kiosk.api.tickets.checkout');
        Route::post('/tickets/auto-print/{order}', [\App\Http\Controllers\TicketController::class, 'autoPrintOrder'])->name('kiosk.api.tickets.autoPrint');
        Route::post('/tickets/eft/start', function (\Illuminate\Http\Request $r) {
            $r->merge(['record_type' => 'ticket_order']);
            return app(\App\Http\Controllers\DonationController::class)->startEftCharge($r);
        })->name('kiosk.api.tickets.eft.start');
        Route::post('/tickets/cba-sci/start', function (\Illuminate\Http\Request $r) {
            $r->merge(['record_type' => 'ticket_order']);
            return app(\App\Http\Controllers\CbaSciController::class)->startPurchase($r);
        })->name('kiosk.api.tickets.cbaSci.start');
    });

    Route::middleware(['kiosk.device.session', 'kiosk.module:donations'])->group(function () {
        Route::post('/donations/guest', [\App\Http\Controllers\DonationController::class, 'storeGuestDonation'])->name('kiosk.api.donations.guest');
        Route::post('/donations/eft/start', function (\Illuminate\Http\Request $r) {
            $r->merge(['record_type' => 'donation']);
            return app(\App\Http\Controllers\DonationController::class)->startEftCharge($r);
        })->name('kiosk.api.donations.eft.start');
        Route::post('/donations/cba-sci/start', function (\Illuminate\Http\Request $r) {
            $r->merge(['record_type' => 'donation']);
            return app(\App\Http\Controllers\CbaSciController::class)->startPurchase($r);
        })->name('kiosk.api.donations.cbaSci.start');
    });

    // Shared by both modules — poll/cancel/sendkey/action act on an existing transaction id
    // whose record_type was already fixed at creation time above, so no module forcing needed.
    Route::middleware('kiosk.device.session')->group(function () {
        Route::get('/eft/charge/status/{sessionId}', [\App\Http\Controllers\DonationController::class, 'pollEftCharge'])->name('kiosk.api.eft.status');
        Route::post('/eft/charge/cancel/{sessionId}', [\App\Http\Controllers\DonationController::class, 'cancelEftCharge'])->name('kiosk.api.eft.cancel');
        Route::post('/eft/charge/sendkey/{sessionId}', [\App\Http\Controllers\DonationController::class, 'sendEftKey'])->name('kiosk.api.eft.sendkey');
        Route::get('/cba-sci/charge/status/{transactionId}', [\App\Http\Controllers\CbaSciController::class, 'poll'])->name('kiosk.api.cbaSci.status');
        Route::post('/cba-sci/charge/action/{transactionId}', [\App\Http\Controllers\CbaSciController::class, 'submitAction'])->name('kiosk.api.cbaSci.action');
        Route::post('/cba-sci/charge/cancel/{transactionId}', [\App\Http\Controllers\CbaSciController::class, 'cancel'])->name('kiosk.api.cbaSci.cancel');
    });
});

// ============================================
// ADMIN: KIOSK DEVICE MANAGEMENT — gated by App\Services\KioskAccess inside the controller
// (not a role: string), since it needs to combine Admin-bypass with the dynamic
// RolePermission grid and the per-event/per-module Event Coordinator/Ticket Controller
// admin-tier checks, none of which a static role list alone can express.
// ============================================
Route::middleware(['auth'])->group(function () {
    Route::get('/admin/kiosk-devices', [\App\Http\Controllers\KioskDeviceController::class, 'index'])->name('admin.kiosk-devices.index');
    Route::post('/admin/kiosk-devices', [\App\Http\Controllers\KioskDeviceController::class, 'store'])->name('admin.kiosk-devices.store');
    Route::post('/admin/kiosk-devices/{kioskDevice}/configuration', [\App\Http\Controllers\KioskDeviceController::class, 'updateConfiguration'])->name('admin.kiosk-devices.updateConfiguration');
    Route::post('/admin/kiosk-devices/{kioskDevice}/pairing-code', [\App\Http\Controllers\KioskDeviceController::class, 'generatePairingCode'])->name('admin.kiosk-devices.pairingCode');
    Route::post('/admin/kiosk-devices/{kioskDevice}/activate', [\App\Http\Controllers\KioskDeviceController::class, 'activate'])->name('admin.kiosk-devices.activate');
    Route::post('/admin/kiosk-devices/{kioskDevice}/deactivate', [\App\Http\Controllers\KioskDeviceController::class, 'deactivate'])->name('admin.kiosk-devices.deactivate');
    Route::post('/admin/kiosk-devices/{kioskDevice}/revoke', [\App\Http\Controllers\KioskDeviceController::class, 'revoke'])->name('admin.kiosk-devices.revoke');
    Route::post('/admin/kiosk-devices/{kioskDevice}/rotate', [\App\Http\Controllers\KioskDeviceController::class, 'rotateCredential'])->name('admin.kiosk-devices.rotate');
    Route::delete('/admin/kiosk-devices/{kioskDevice}', [\App\Http\Controllers\KioskDeviceController::class, 'destroy'])->name('admin.kiosk-devices.destroy');
});

// ============================================
// ADMIN: REGISTER MANAGEMENT — a physical counter/station, paired to its own browser via
// a short code (see RegisterService), with its own per-event/ticket-sales default EFT
// terminal (register_eft_terminal_defaults). See Register/RegisterController.
// ============================================
Route::middleware(['auth'])->group(function () {
    Route::get('/admin/registers', [\App\Http\Controllers\RegisterController::class, 'index'])->name('admin.registers.index');
    Route::post('/admin/registers', [\App\Http\Controllers\RegisterController::class, 'store'])->name('admin.registers.store');
    Route::post('/admin/registers/{register}/rename', [\App\Http\Controllers\RegisterController::class, 'rename'])->name('admin.registers.rename');
    Route::post('/admin/registers/{register}/pairing-code', [\App\Http\Controllers\RegisterController::class, 'generateCode'])->name('admin.registers.pairingCode');
    Route::post('/admin/registers/{register}/unpair', [\App\Http\Controllers\RegisterController::class, 'unpair'])->name('admin.registers.unpair');
    Route::delete('/admin/registers/{register}', [\App\Http\Controllers\RegisterController::class, 'destroy'])->name('admin.registers.destroy');
    Route::get('/admin/registers/{register}/terminals', [\App\Http\Controllers\RegisterController::class, 'terminals'])->name('admin.registers.terminals');
    Route::post('/admin/registers/{register}/terminals', [\App\Http\Controllers\RegisterController::class, 'setTerminal'])->name('admin.registers.setTerminal');
});

// ============================================
// ADMIN: ORGANISATION-WIDE TRANSACTIONS — the EFT/SCI transaction ledger across every
// event and Ticket Sales combined (donations/tickets/audit-logs are already org-wide on
// their own existing pages, linked from this one). See OrganisationReportController.
// ============================================
Route::middleware(['auth'])->group(function () {
    Route::get('/admin/transactions', [\App\Http\Controllers\OrganisationReportController::class, 'transactions'])->name('admin.transactions.index');
    Route::get('/admin/transactions/tickets', [\App\Http\Controllers\OrganisationReportController::class, 'tickets'])->name('admin.transactions.tickets');
    Route::get('/admin/card-terminals/log', [\App\Http\Controllers\OrganisationReportController::class, 'terminalLog'])->name('admin.transactions.terminals');
    Route::get('/admin/transactions/export/excel', [\App\Http\Controllers\OrganisationReportController::class, 'exportExcel'])->name('admin.transactions.export.excel');
    Route::get('/admin/transactions/export/pdf', [\App\Http\Controllers\OrganisationReportController::class, 'exportPdf'])->name('admin.transactions.export.pdf');
});

// ============================================
// ADMIN: PORTALS HUB — every portal (each event's own, plus the Pooja Portal) as one card
// grid, each card opening that portal's existing, unchanged admin view. See
// PortalController's own docblock — presentation only, no logic change.
// ============================================
Route::middleware(['auth'])->group(function () {
    Route::get('/admin/portals', [\App\Http\Controllers\PortalController::class, 'index'])->name('admin.portals.index');
});