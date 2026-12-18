<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Devotee;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use App\Mail\OtpMail;

class AuthController extends Controller
{
    public function showRegister()
    {
        return view('auth.register');
    }

    public function register(Request $request)
    {
        $request->validate([
            'name' => 'required|regex:/^[A-Za-z ]+$/',
            'email' => 'required|email|unique:users,email',
            'mobile' => 'required|digits:10|unique:users,mobile',
            'gender' => 'required',
            'dob' => 'required|date',
            'password' => 'required|confirmed|min:6',
        ], [
            'name.required' => 'Name is required.',
            'name.regex' => 'Only letters and spaces allowed.',
            'email.required' => 'Email is required.',
            'email.email' => 'Enter a valid email.',
            'email.unique' => 'Email already registered.',
            'mobile.required' => 'Mobile number is required.',
            'mobile.digits' => 'Mobile number must be exactly 10 digits.',
            'mobile.unique' => 'Mobile number already registered.',
            'gender.required' => 'Please select gender.',
            'dob.required' => 'Date of birth is required.',
            'password.required' => 'Password is required.',
            'password.min' => 'Password must be at least 6 characters.',
            'password.confirmed' => 'Passwords do not match.',
        ]);

        // See login()'s own comment: a manual check, not a validate() rule, since a Closure
        // rule is silently skipped when the field is entirely absent from the request.
        if (!\App\Services\RecaptchaService::verify($request->input('g-recaptcha-response'), $request->ip())) {
            return back()->withErrors(['g-recaptcha-response' => 'Please complete the reCAPTCHA verification.'])->withInput();
        }

        // Generate 6-digit OTP
        $otp = sprintf("%06d", mt_rand(100000, 999999));

        // Store registration data & OTP temporarily in session
        session([
            'registration_data' => [
                'name' => $request->name,
                'email' => $request->email,
                'mobile' => $request->mobile,
                'password' => Hash::make($request->password), // Hash it here before saving
                'address' => $request->address,
                'gothra' => $request->gothra,
                'nakshatra' => $request->nakshatra,
                'gender' => $request->gender,
                'dob' => $request->dob,
            ],
            'registration_otp_hash' => Hash::make($otp),
            'registration_otp_expires_at' => now()->addMinutes(10),
            'registration_otp_attempts' => 0,
            'registration_email' => $request->email,
            'resend_cooldown_expires_at' => now()->addSeconds(60),
            'resend_attempts' => 0
        ]);

        // Send verification mail
        try {
            Mail::to($request->email)->send(new OtpMail($otp, '10 minutes', $request->name));
        } catch (\Exception $e) {
            // Clear session data if mail failed to send
            session()->forget([
                'registration_data',
                'registration_otp_hash',
                'registration_otp_expires_at',
                'registration_otp_attempts',
                'registration_email',
                'resend_cooldown_expires_at',
                'resend_attempts'
            ]);
            return back()->withErrors(['email' => 'Failed to send verification email: ' . $e->getMessage()])->withInput();
        }

        return redirect()->route('register.verify-otp')
            ->with('success', 'Verification code sent to ' . $request->email);
    }

    public function showVerifyOtp()
    {
        if (!session()->has('registration_data')) {
            return redirect()->route('register')->withErrors(['email' => 'Please register first.']);
        }

        $email = session('registration_email');
        return view('auth.verify_otp', compact('email'));
    }

    public function verifyOtp(Request $request)
    {
        $request->validate([
            'otp' => 'required|digits:6',
        ]);

        if (!session()->has('registration_data')) {
            return redirect()->route('register')->withErrors(['email' => 'Session expired. Please register again.']);
        }

        $expiresAt = session('registration_otp_expires_at');
        if (!$expiresAt || now()->greaterThan($expiresAt)) {
            return back()->withErrors(['otp' => 'OTP has expired. Please request a new one.']);
        }

        // Limit verify attempts to prevent brute force
        $attempts = session('registration_otp_attempts', 0);
        if ($attempts >= 5) {
            session()->forget([
                'registration_data',
                'registration_otp_hash',
                'registration_otp_expires_at',
                'registration_otp_attempts',
                'registration_email',
                'resend_cooldown_expires_at',
                'resend_attempts'
            ]);
            return redirect()->route('register')->withErrors(['email' => 'Too many failed verification attempts. Please register again.']);
        }
        session(['registration_otp_attempts' => $attempts + 1]);

        $otpHash = session('registration_otp_hash');
        if (!Hash::check($request->otp, $otpHash)) {
            return back()->withErrors(['otp' => 'Invalid OTP. Please check the code and try again.']);
        }

        // Successful verify
        $regData = session('registration_data');

        // Check unique constraints one more time
        if (User::where('email', $regData['email'])->exists() || User::where('mobile', $regData['mobile'])->exists()) {
            session()->forget([
                'registration_data',
                'registration_otp_hash',
                'registration_otp_expires_at',
                'registration_otp_attempts',
                'registration_email',
                'resend_cooldown_expires_at',
                'resend_attempts'
            ]);
            return redirect()->route('register')->withErrors(['email' => 'Account email or mobile was registered by another user.']);
        }

        // Create user
        $user = User::create([
            'name' => $regData['name'],
            'email' => $regData['email'],
            'mobile' => $regData['mobile'],
            'password' => $regData['password'],
            'role' => 'Devotee',
            'status' => 'Active',
        ]);
        $user->email_verified_at = now();
        $user->save();

        // Create devotee record
        Devotee::create([
            'user_id' => $user->id,
            'address' => $regData['address'] ?? 'Auto-created Devotee Profile',
            'gothra' => $regData['gothra'] ?? 'Not Specified',
            'nakshatra' => $regData['nakshatra'] ?? 'Not Specified',
            'gender' => $regData['gender'],
            'dob' => $regData['dob'],
            'verified' => 1,
        ]);

        // Clear session data
        session()->forget([
            'registration_data',
            'registration_otp_hash',
            'registration_otp_expires_at',
            'registration_otp_attempts',
            'registration_email',
            'resend_cooldown_expires_at',
            'resend_attempts'
        ]);

        return redirect()->route('login')
            ->with('success', 'Registration completed successfully. Please login.');
    }

    public function resendOtp(Request $request)
    {
        if (!session()->has('registration_data')) {
            return response()->json([
                'success' => false,
                'message' => 'Session expired. Please register again.'
            ], 400);
        }

        $cooldown = session('resend_cooldown_expires_at');
        if ($cooldown && now()->lessThan($cooldown)) {
            $remaining = $cooldown->diffInSeconds(now());
            return response()->json([
                'success' => false,
                'message' => "Please wait {$remaining} seconds before requesting a new OTP."
            ], 400);
        }

        $attempts = session('resend_attempts', 0);
        if ($attempts >= 5) {
            return response()->json([
                'success' => false,
                'message' => 'Maximum resend attempts reached. Please register again.'
            ], 400);
        }

        $otp = sprintf("%06d", mt_rand(100000, 999999));

        session([
            'registration_otp_hash' => Hash::make($otp),
            'registration_otp_expires_at' => now()->addMinutes(10),
            'registration_otp_attempts' => 0,
            'resend_cooldown_expires_at' => now()->addSeconds(60),
            'resend_attempts' => $attempts + 1
        ]);

        try {
            $email = session('registration_email');
            Mail::to($email)->send(new OtpMail($otp, '10 minutes', session('registration_data.name')));
            return response()->json([
                'success' => true,
                'message' => 'A new OTP has been sent to your email.'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to send verification email: ' . $e->getMessage()
            ], 500);
        }
    }

    public function showLogin()
    {
        return response()->view('auth.login', ['step' => 1])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache')
            ->header('Expires', 'Sat, 01 Jan 2000 00:00:00 GMT');
    }

    /**
     * The POS-only login landing page — same step-1 form as showLogin() but a dedicated,
     * counter-appropriate view (no registration/forgot-password links, no public navbar).
     * Posts to the same login.post route, so completeLogin() below (unchanged) still decides
     * the post-login destination purely from the account's role/level — this page's own
     * destination-specific heading is purely cosmetic (which physical counter a bookmarked
     * URL is meant for), never a restriction on who may sign in through it.
     *
     * Three ways to reach it: the plain generic page (pos.login), one bookmarked per event —
     * by its {slug}, matching the public events.show route's own readable-URL convention, not
     * the numeric event_id (pos.login.event/{slug} — "{Event Name} — Event Donation POS") —
     * and one for ticket sales (pos.login.tickets — "Ticket Sales POS"). A counter terminal is
     * expected to have its OWN one of these bookmarked/pinned, rather than everyone sharing
     * the one generic URL and having to recognise their own counter after signing in.
     *
     * Routed under /pos/* — "kiosk" is reserved for a separate, fully locked-down single-page
     * app planned for later, so this POS login feature never claims that name/URL space.
     */
    public function showPosLogin(Request $request, $slug = null)
    {
        $posDestinationLabel = null;
        $contextType = null;
        $contextSlug = null;
        $routeName = $request->route()?->getName();

        if ($routeName === 'pos.login.event' && $slug) {
            $eventName = \Illuminate\Support\Facades\DB::table('events')->where('slug', $slug)->value('event_name');
            if ($eventName) {
                $posDestinationLabel = $eventName . ' — Event Donation POS';
                // Carried through as hidden fields on the PIN form (see pos-login.blade.php)
                // so attemptPosPinLogin() can land a matching account straight on THIS
                // destination instead of the generic auto-select/picker logic — what makes
                // "quick staff switching" at a fixed, bookmarked counter fast.
                $contextType = 'event';
                $contextSlug = $slug;
            }
        } elseif ($routeName === 'pos.login.tickets') {
            $posDestinationLabel = 'Ticket Sales POS';
            $contextType = 'tickets';
        }

        // No "PIN login is disabled" pre-check here — lockout is per-account now (see
        // attemptPosPinLogin()), so which account might be locked isn't knowable until a
        // username is actually submitted. The PIN panel is always offered by default.
        return response()->view('auth.pos-login', [
                'posDestinationLabel' => $posDestinationLabel,
                'contextType' => $contextType,
                'contextSlug' => $contextSlug,
            ])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache')
            ->header('Expires', 'Sat, 01 Jan 2000 00:00:00 GMT');
    }

    /**
     * A POS terminal's login screen realistically sits open far longer than a normal login
     * page — hours, sometimes overnight — and two things silently invalidate the CSRF token
     * that was baked into the page's HTML at load time, well before SESSION_LIFETIME would
     * ever be a factor on its own: (1) the session simply idles past SESSION_LIFETIME and
     * gets garbage-collected, and (2) — the one that actually explains a "continuous"/frequent
     * report rather than an overnight edge case — Laravel's SessionGuard::login() calls
     * session()->regenerate(true) on EVERY successful login, anywhere; since browser tabs
     * share one cookie jar per domain, an admin (or the POS terminal itself) logging in from a
     * SECOND tab of the SAME browser rotates the session/token out from under this already-
     * open POS tab, with no visible sign anything changed until the next submit fails.
     * The POS page polls this endpoint (see its own script) to keep its embedded token
     * continuously in sync with whatever the current one actually is, so a stale-token 419
     * becomes rare rather than routine — the recovery redirect in bootstrap/app.php stays in
     * place as a last-resort safety net, not the primary way this is expected to behave.
     */
    public function refreshPosCsrfToken(Request $request)
    {
        return response()->json(['token' => csrf_token()]);
    }

    /**
     * Step 2 of login for a 2FA-enabled account — "Enter your OTP". Requires the pending
     * login state startLoginOtp() stashed in session; falls back to the plain login form if
     * that's missing (e.g. the user navigated here directly or the session already expired).
     */
    public function showLoginVerifyOtp(Request $request)
    {
        if (!session()->has('login_otp_user_id')) {
            return redirect()->route('login');
        }

        return response()->view('auth.login', ['step' => 2])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache')
            ->header('Expires', 'Sat, 01 Jan 2000 00:00:00 GMT');
    }

    /**
     * Verifies the login OTP and, on success, runs the same completeLogin() tail the
     * non-2FA path uses — this is the only place a 2FA account's session actually gets
     * established.
     */
    public function verifyLoginOtp(Request $request)
    {
        $request->validate([
            'otp' => 'required|digits:6',
        ]);

        if (!session()->has('login_otp_user_id')) {
            return redirect()->route('login')->withErrors(['email' => 'Session expired. Please login again.']);
        }

        $expiresAt = session('login_otp_expires_at');
        if (!$expiresAt || now()->greaterThan($expiresAt)) {
            return redirect()->route('login.verify-otp')->withErrors(['otp' => 'OTP has expired. Please request a new one.']);
        }

        $attempts = session('login_otp_attempts', 0);
        if ($attempts >= 5) {
            session()->forget(['login_otp_user_id', 'login_otp_hash', 'login_otp_expires_at', 'login_otp_attempts', 'login_otp_resend_cooldown_expires_at', 'login_otp_resend_attempts']);
            return redirect()->route('login')->withErrors(['email' => 'Too many failed verification attempts. Please login again.']);
        }
        session(['login_otp_attempts' => $attempts + 1]);

        $hash = session('login_otp_hash');
        if (!Hash::check($request->otp, $hash)) {
            return redirect()->route('login.verify-otp')->withErrors(['otp' => 'Invalid OTP. Please check the code and try again.']);
        }

        $user = User::find(session('login_otp_user_id'));
        session()->forget(['login_otp_user_id', 'login_otp_hash', 'login_otp_expires_at', 'login_otp_attempts', 'login_otp_resend_cooldown_expires_at', 'login_otp_resend_attempts']);

        if (!$user) {
            return redirect()->route('login')->withErrors(['email' => 'Account no longer exists.']);
        }

        return $this->completeLogin($user);
    }

    /**
     * Resend the login OTP — mirrors forgotPasswordResend()'s cooldown/attempt-cap shape.
     */
    public function loginOtpResend(Request $request)
    {
        $userId = session('login_otp_user_id');
        if (!$userId) {
            return response()->json(['success' => false, 'message' => 'Session expired. Please login again.'], 400);
        }

        $cooldown = session('login_otp_resend_cooldown_expires_at');
        if ($cooldown && now()->lessThan($cooldown)) {
            $remaining = $cooldown->diffInSeconds(now());
            return response()->json(['success' => false, 'message' => "Please wait {$remaining} seconds before requesting a new OTP."], 400);
        }

        $attempts = session('login_otp_resend_attempts', 0);
        if ($attempts >= 5) {
            return response()->json(['success' => false, 'message' => 'Maximum resend attempts reached. Please login again.'], 400);
        }

        $user = User::find($userId);
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Account no longer exists.'], 400);
        }

        $otp = sprintf("%06d", mt_rand(100000, 999999));

        session([
            'login_otp_hash' => Hash::make($otp),
            'login_otp_expires_at' => now()->addMinutes(10),
            'login_otp_attempts' => 0,
            'login_otp_resend_cooldown_expires_at' => now()->addSeconds(60),
            'login_otp_resend_attempts' => $attempts + 1,
        ]);

        try {
            Mail::to($user->email)->send(new \App\Mail\LoginOtpMail($otp, '10 minutes', $user->name));
            return response()->json(['success' => true, 'message' => 'A new OTP has been sent to your email.']);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Failed to send verification email: ' . $e->getMessage()], 500);
        }
    }

    /**
     * The dashboard route for a given active role — shared by login() (always lands on the
     * account's stored/default role) and switchRole() (lands on whichever role was just
     * switched to).
     */
    private function dashboardRouteForRole(string $role): string
    {
        return match ($role) {
            'Admin' => 'admin.dashboard',
            'Priest' => 'priest.dashboard',
            'Trustee' => 'trustee.dashboard',
            'Staff' => 'staff.dashboard',
            'Accountant' => 'accountant.dashboard',
            'Committee' => 'committee.dashboard',
            'Event Coordinator' => 'event-coordinator.my-events',
            // Same landing route as Admin/Committee reaching the Pooja Portal
            // (admin.tickets.index) — TicketController::manageTickets() itself redirects a
            // view/entry-level Ticket Controller straight to the Ticket POS, the same way
            // EventConsoleController::show() redirects a pos-level Event Coordinator.
            'Ticket Controller' => 'admin.tickets.index',
            default => 'devotee.dashboard',
        };
    }

    public function login(Request $request)
    {
        // Not 'email' — this field also accepts a POS-assigned username, which isn't a
        // valid email address.
        $request->validate([
            'email' => 'required|string|max:255',
            'password' => 'required',
        ]);

        // A plain manual check (not a validate() rule) because a Closure validation rule is
        // silently skipped by Laravel when the field is entirely absent from the request —
        // exactly the case for a request with no g-recaptcha-response at all, which must
        // still be rejected once reCAPTCHA is enabled, not pass through undetected.
        if (!\App\Services\RecaptchaService::verify($request->input('g-recaptcha-response'), $request->ip())) {
            return back()->withErrors(['g-recaptcha-response' => 'Please complete the reCAPTCHA verification.'])->withInput();
        }

        // The "email" field also accepts a POS-assigned username (e.g. an Event
        // Coordinator/Ticket Controller signing in from a regular browser, not the POS PIN
        // pad) — registration/password-reset/OTP stay email-only, this is the only lookup
        // that needs to accept either.
        $user = User::where('email', $request->email)
            ->orWhere('username', strtolower($request->email))
            ->first();

        // Check if user exists
        if (!$user) {
            return back()
                ->withErrors(['email' => 'No account found with this email or username.'])
                ->withInput();
        }

        // Check password
        if (!Hash::check($request->password, $user->password)) {
            return back()
                ->withErrors(['password' => 'Incorrect password.'])
                ->withInput();
        }

        // Email Verification Protection
        if (is_null($user->email_verified_at)) {
            return back()
                ->withErrors(['email' => 'Your email address has not been verified. Please complete email verification before logging in.'])
                ->withInput();
        }

        // A locked account (e.g. via the Event Coordinators "Lock" action) can't sign in at
        // all, regardless of role — 'status' otherwise defaults to 'Active' for everyone.
        if ($user->status !== 'Active') {
            return back()
                ->withErrors(['email' => 'This account has been locked. Please contact the temple office.'])
                ->withInput();
        }

        // A 2FA-enabled account doesn't get a session yet — credentials are correct, but
        // login only completes once the emailed OTP is verified (see verifyLoginOtp()).
        if ($user->two_factor_enabled) {
            return $this->startLoginOtp($user);
        }

        return $this->completeLogin($user);
    }

    /**
     * Generates and emails a login OTP, stashes the pending user id in session (mirrors
     * forgot-password's session-based OTP state), and sends the user to the "Enter OTP"
     * step of the login view instead of completing authentication immediately.
     */
    private function startLoginOtp(User $user)
    {
        // If a still-valid OTP was already emailed to this same account very recently — e.g.
        // they resubmitted the login form because the first email hadn't arrived yet — don't
        // fire another one. Just send them back to the same pending verification step instead
        // of re-sending; repeated logins used to email the same recipient again on every
        // single attempt with no cooldown at all, which is exactly the kind of burst pattern
        // that gets a sending mailbox flagged as abusive.
        $alreadyPending = session('login_otp_user_id') === $user->id
            && session('login_otp_expires_at')
            && now()->lessThan(session('login_otp_expires_at'))
            && session('login_otp_resend_cooldown_expires_at')
            && now()->lessThan(session('login_otp_resend_cooldown_expires_at'));

        if ($alreadyPending) {
            return redirect()->route('login.verify-otp');
        }

        $otp = sprintf("%06d", mt_rand(100000, 999999));

        session([
            'login_otp_user_id' => $user->id,
            'login_otp_hash' => Hash::make($otp),
            'login_otp_expires_at' => now()->addMinutes(10),
            'login_otp_attempts' => 0,
            'login_otp_resend_cooldown_expires_at' => now()->addSeconds(60),
            'login_otp_resend_attempts' => 0,
        ]);

        try {
            Mail::to($user->email)->send(new \App\Mail\LoginOtpMail($otp, '10 minutes', $user->name));
        } catch (\Exception $e) {
            session()->forget(['login_otp_user_id', 'login_otp_hash', 'login_otp_expires_at', 'login_otp_attempts', 'login_otp_resend_cooldown_expires_at', 'login_otp_resend_attempts']);
            return back()->withErrors(['email' => 'Failed to send login verification email: ' . $e->getMessage()])->withInput();
        }

        return redirect()->route('login.verify-otp');
    }

    /**
     * Every "no-navigation POS page" this specific account can reach, regardless of which
     * role is primary — reused by completeLogin() (decide where to land) and
     * showPosSelect() (render the picker, recomputed fresh rather than trusting anything
     * stashed at login time). Returns [] the instant EITHER side of the account isn't purely
     * POS-only — a coordinator holding an 'entry' or 'view' assignment anywhere, or a ticket
     * controller at 'admin' level — rather than a partial list, since a non-POS capability
     * anywhere means this account already has real navigation elsewhere and should keep using
     * today's existing (unmodified) redirect for that side, not be funnelled into this picker.
     *
     * 'pos' and 'admin'-level Event Coordinator assignments both qualify (an admin-level
     * coordinator can sign in with a PIN too, same as a pos-level one) — posDestinationUrl()
     * always sends every one of these to the POS donation page regardless of level, since the
     * whole point of PIN login is the fastest possible counter entry; an admin-level
     * coordinator still reaches the full console from there via that page's own "Back to
     * console" button (PosDonationController's $canReturnToConsole).
     *
     * $includeAdminLevel defaults to true for every PIN-related caller. completeLogin() alone
     * passes false for its OWN "more than one POS-only destination → make them pick" check —
     * that check exists only because the POS/ticket pages have no navigation between
     * destinations, which isn't true of an admin-level coordinator (the console already has its
     * own "Switch Event" menu), so an admin-level assignment must never cause that email+
     * password login path to divert to the POS picker grid instead of its own existing
     * earliest-event-first console logic further down completeLogin().
     *
     * @return array<int, array{type: 'event', event_id: int, slug: string, label: string, date: string}|array{type: 'tickets', label: string}>
     */
    public function possiblePosDestinations(User $user, bool $includeAdminLevel = true): array
    {
        // 'view' is deliberately left out even on the $includeAdminLevel=true branch — PIN
        // login always lands directly on the POS donation page (see redirectToPosDestination()'s
        // own docblock), and that page itself requires at least 'entry' level
        // (EventCoordinatorLevel::atLeast(..., 'entry')); a 'view'-level coordinator's PIN would
        // just land them on a page that immediately 403s. 'entry'/'pos'/'admin' coordinators can
        // all actually use that page, so all three get a POS PIN, same as 'admin' already did.
        $allowedCoordinatorLevels = $includeAdminLevel ? ['pos', 'entry', 'admin'] : ['pos'];

        // Filtered per-row, not all-or-nothing — a user who coordinates one event at
        // 'pos' level and another at 'view' level still gets the 'pos' one; the 'view'
        // assignment is simply omitted, not a reason to hide every destination they
        // otherwise qualify for. (This used to reject the whole list if even one
        // assignment didn't qualify, which was a real bug for anyone with mixed levels.)
        $coordinatorRows = \Illuminate\Support\Facades\DB::table('event_coordinators')
            ->join('events', 'event_coordinators.event_id', '=', 'events.event_id')
            ->where('event_coordinators.user_id', $user->id)
            ->whereIn('event_coordinators.level', $allowedCoordinatorLevels)
            ->orderBy('events.event_date')
            ->select('events.event_id', 'events.event_name', 'events.event_date', 'events.slug', 'event_coordinators.level')
            ->get();

        $ticketRow = \Illuminate\Support\Facades\DB::table('ticket_controllers')->where('user_id', $user->id)->first();
        $ticketQualifies = $ticketRow && in_array($ticketRow->level, ['view', 'entry'], true);

        $destinations = [];
        foreach ($coordinatorRows as $row) {
            $destinations[] = ['type' => 'event', 'event_id' => $row->event_id, 'slug' => $row->slug, 'label' => $row->event_name, 'date' => $row->event_date];
        }
        if ($ticketQualifies) {
            $destinations[] = ['type' => 'tickets', 'label' => 'Ticket Sales'];
        }

        return $destinations;
    }

    /**
     * The all-or-nothing check completeLogin()'s own POS-only fast-path needs — distinct
     * from possiblePosDestinations()'s per-row filtering, which is right for "what can this
     * account actually reach" but wrong for "is this account's WHOLE footprint POS-only"
     * (one admin-level assignment mixed in must disqualify the fast-path entirely, not just
     * have that one assignment quietly dropped from the list).
     */
    private function isPurelyPosOnly(User $user): bool
    {
        $coordinatorLevels = \Illuminate\Support\Facades\DB::table('event_coordinators')->where('user_id', $user->id)->pluck('level');
        if ($coordinatorLevels->isNotEmpty() && $coordinatorLevels->contains(fn ($level) => $level !== 'pos')) {
            return false;
        }

        $ticketLevel = \Illuminate\Support\Facades\DB::table('ticket_controllers')->where('user_id', $user->id)->value('level');

        return $ticketLevel === null || in_array($ticketLevel, ['view', 'entry'], true);
    }

    /**
     * Also sets active_role to match the destination's own required role — necessary because
     * completeLogin() has already set active_role to the account's PRIMARY role before this
     * ever runs, and both PosDonationController::show() and TicketController::posShow()
     * check the *active* role literally ('Event Coordinator'/'Ticket Controller') to look up
     * the coordinator level / ticket controller level, not just whichever role the route's own
     * middleware happened to allow through. Without this, a primary Event Coordinator whose
     * only reachable destination is their secondary Ticket Controller grant (or vice versa)
     * would 403 inside the destination page even though they legitimately hold that access.
     */
    private function redirectToPosDestination(array $destination)
    {
        session(['active_role' => $destination['type'] === 'event' ? 'Event Coordinator' : 'Ticket Controller']);

        return redirect($this->posDestinationUrl($destination));
    }

    /**
     * Every POS/PIN login destination always opens in POS mode, even for an admin-level
     * coordinator — the whole point of PIN login is the fastest possible counter entry, and
     * the full console's multi-pane UI defeats that. An admin-level coordinator isn't stuck
     * there: the POS page's own "Back to console" button (PosDonationController's
     * $canReturnToConsole, already true for anyone above pos level) reaches the full console
     * from there whenever they actually need it. completeLogin()'s own direct email+password
     * landing logic (further down, unrelated to this helper) is what still sends an
     * admin-level coordinator straight to the console on a normal login.
     */
    private function posDestinationUrl(array $destination): string
    {
        return $destination['type'] === 'event'
            ? route('admin.events.pos', $destination['event_id'])
            : route('admin.tickets.pos');
    }

    /**
     * The "choose your counter" grid for an account that reached completeLogin() with more
     * than one POS-only destination — recomputes fresh from the DB rather than trusting
     * anything stashed at login time, so a stale bookmark or a since-changed assignment never
     * shows a degenerate one-tile (or empty) grid: it just redirects straight past this page.
     */
    public function showPosSelect()
    {
        $user = Auth::user();
        $destinations = $this->possiblePosDestinations($user);

        if (count($destinations) > 1) {
            return view('auth.pos-select', ['destinations' => $destinations]);
        }
        if (count($destinations) === 1) {
            return $this->redirectToPosDestination($destinations[0]);
        }

        $role = session('active_role', $user->role);
        return redirect()->route($this->dashboardRouteForRole($role));
    }

    /**
     * Handles a tile tap on the "choose your counter" grid. Re-validates the chosen
     * destination against possiblePosDestinations() rather than trusting the posted
     * type/event_id at face value — a POST is the only way to reach this (not a plain link),
     * specifically so redirectToPosDestination() can switch active_role to match before
     * redirecting (see its own docblock for why that's required).
     */
    public function selectPosDestination(Request $request)
    {
        $user = Auth::user();
        $validated = $request->validate([
            'type' => 'required|in:event,tickets',
            'event_id' => 'required_if:type,event|nullable|integer',
        ]);

        $destinations = $this->possiblePosDestinations($user);
        $match = collect($destinations)->first(function ($d) use ($validated) {
            if ($d['type'] !== $validated['type']) {
                return false;
            }
            return $d['type'] !== 'event' || (int) $d['event_id'] === (int) $validated['event_id'];
        });

        if (!$match) {
            abort(403, 'Unauthorized access.');
        }

        return $this->redirectToPosDestination($match);
    }

    private const POS_PIN_MAX_ATTEMPTS = 5;

    // Self-healing lockout — after this long with no admin intervention, a locked account
    // can try again on its own rather than being stuck until someone with console access
    // notices. The per-attempt generic error message and the account-scoped (not global)
    // nature of the lockout are unaffected.
    private const POS_PIN_LOCKOUT_MINUTES = 15;

    private function clearPosPinLockout(User $user): void
    {
        $user->update(['pos_pin_failed_attempts' => 0, 'pos_pin_locked_at' => null]);
    }

    /**
     * Finishes a PIN login for a destination that's already known — deliberately bypasses
     * completeLogin()'s "land on primary role, branch on destination count" logic, since
     * there is nothing left to pick.
     */
    private function finishDirectPosLogin(User $user, array $destination)
    {
        Auth::login($user);
        $user->update(['last_login_at' => now()]);

        return $this->redirectToPosDestination($destination);
    }

    /**
     * PIN login for POS-only accounts — a faster alternative to email+password on a counter
     * terminal. One organisation-level PIN per account (users.pos_pin), checked once; which
     * destination(s) it opens is resolved fresh from the account's own current role grants
     * (possiblePosDestinations()), never from anything the PIN itself "remembers" — unlike
     * the old per-destination PosPin design, the same PIN works everywhere this account is
     * authorised, and revoking an assignment takes effect immediately without touching the
     * PIN at all.
     *
     * Every failure — unknown username, wrong PIN — returns the exact same generic message,
     * so a locked-out account can never be distinguished from a merely-wrong guess, and the
     * lockout itself is scoped to that one account (clearable by that account's own next
     * successful email login, by waiting out POS_PIN_LOCKOUT_MINUTES, or by an admin — see
     * SystemUserController::resetPosPinLockout()).
     */
    public function attemptPosPinLogin(Request $request)
    {
        $request->validate([
            'username' => 'required|string|max:10',
            'pin' => 'required|digits:6',
        ]);

        $genericError = ['pin' => 'Incorrect username or PIN.'];

        $user = User::where('username', strtolower($request->username))->where('status', 'Active')->first();
        if (!$user) {
            return back()->withErrors($genericError);
        }

        if ($user->pos_pin_locked_at) {
            if ($user->pos_pin_locked_at->lt(now()->subMinutes(self::POS_PIN_LOCKOUT_MINUTES))) {
                $this->clearPosPinLockout($user);
            } else {
                return back()->withErrors(['pin' => 'Too many incorrect attempts. Please try again later, or sign in with your email and password.']);
            }
        }

        if (!$user->pos_pin || !Hash::check($request->pin, $user->pos_pin)) {
            $attempts = $user->pos_pin_failed_attempts + 1;
            $user->pos_pin_failed_attempts = $attempts;
            if ($attempts >= self::POS_PIN_MAX_ATTEMPTS) {
                $user->pos_pin_locked_at = now();
            }
            $user->save();

            return $attempts >= self::POS_PIN_MAX_ATTEMPTS
                ? back()->withErrors(['pin' => 'Too many incorrect attempts. Please sign in with your email and password.'])
                : back()->withErrors($genericError);
        }

        $this->clearPosPinLockout($user);

        $destinations = $this->possiblePosDestinations($user);

        // Reached through a destination-scoped bookmark (pos.login.event/{slug} or
        // pos.login.tickets — see showPosLogin()) and this account is actually authorised
        // for it right now: land there directly, skipping the auto-select/picker logic
        // below entirely. This is what makes staff switching at a fixed counter fast — the
        // register's browser stays on its own bookmarked URL; only the username+PIN change.
        $contextMatch = null;
        if ($request->input('context_type') === 'event' && $request->filled('context_slug')) {
            $contextMatch = collect($destinations)->first(fn ($d) => $d['type'] === 'event' && $d['slug'] === $request->input('context_slug'));
        } elseif ($request->input('context_type') === 'tickets') {
            $contextMatch = collect($destinations)->first(fn ($d) => $d['type'] === 'tickets');
        }
        if ($contextMatch) {
            return $this->finishDirectPosLogin($user, $contextMatch);
        }

        if (count($destinations) === 0) {
            // The PIN was correct — this is deliberately a distinct, specific message, not
            // the generic credential-failure one, since nothing about it helps an attacker
            // guess a PIN (it only ever shows after a correct one).
            return back()->withErrors(['pin' => 'This account has no POS access configured. Please contact your administrator.']);
        }
        if (count($destinations) === 1) {
            return $this->finishDirectPosLogin($user, $destinations[0]);
        }

        Auth::login($user);
        $user->update(['last_login_at' => now()]);

        return redirect()->route('pos.select');
    }

    /**
     * One-time, expiring PIN activation/reset link — the only way anyone other than the
     * account holder can get a PIN set, and even then, the admin who triggers it (see
     * AccountSetupService::sendPosPinSetupLink()) never sees or chooses the actual digits;
     * only the person opening this link does, same as a password-reset link.
     */
    public function showPosPinActivate(Request $request, $userId, $token)
    {
        [$user, $valid] = $this->resolvePosPinSetupToken($userId, $token);

        return view('auth.pos-pin-activate', [
            'valid' => $valid,
            'userId' => $userId,
            'token' => $token,
            'name' => $user?->name,
        ]);
    }

    public function submitPosPinActivate(Request $request, $userId, $token)
    {
        [$user, $valid] = $this->resolvePosPinSetupToken($userId, $token);
        if (!$valid) {
            return back()->withErrors(['new_pin' => 'This link is invalid or has expired. Please ask for a new one.']);
        }

        $request->validate(['new_pin' => 'digits:6|confirmed']);

        $user->update([
            'pos_pin' => Hash::make($request->new_pin),
            'pos_pin_set_at' => now(),
            'pos_pin_failed_attempts' => 0,
            'pos_pin_locked_at' => null,
        ]);
        \Illuminate\Support\Facades\DB::table('pos_pin_setup_tokens')->where('user_id', $userId)->delete();
        \App\Services\AuditLogService::log('Activated/reset POS PIN via setup link for ' . $user->email);

        return redirect()->route('pos.login')->with('success', 'Your POS PIN has been set. You can now sign in at the counter.');
    }

    /**
     * @return array{0: ?User, 1: bool}
     */
    private function resolvePosPinSetupToken($userId, string $token): array
    {
        $user = User::find($userId);
        if (!$user) {
            return [null, false];
        }

        $tokenRow = \Illuminate\Support\Facades\DB::table('pos_pin_setup_tokens')->where('user_id', $userId)->first();
        $valid = $tokenRow && Hash::check($token, $tokenRow->token) && now()->lt($tokenRow->expires_at);

        return [$user, (bool) $valid];
    }

    /**
     * The self-service "set/change my PIN" screen — reached from a topbar icon on the
     * POS pages themselves (there is no dashboard for a pos-level Event Coordinator or a
     * view/entry Ticket Controller to embed this in, per ProfileController's own role
     * branches; an admin-level Event Coordinator does have a console dashboard, but this same
     * screen still covers their PIN setup too, reached the same way). Locked to accounts that
     * currently resolve at least one POS destination via possiblePosDestinations(). One PIN,
     * one status — the username itself is admin-assigned, shown read-only here.
     */
    public function showPosPinSettings()
    {
        $user = Auth::user();
        $destinations = $this->possiblePosDestinations($user);
        if (!$destinations) {
            abort(403, 'Unauthorized access.');
        }

        // The counter-specific landing page for each destination — shown so whoever sets up
        // a physical counter device knows which URL to bookmark on it, instead of everyone
        // sharing the one generic /pos/login page. Purely informational now that there's
        // only one PIN; it no longer drives a per-destination PIN form.
        foreach ($destinations as &$destination) {
            $destination['landing_url'] = $destination['type'] === 'event'
                ? route('pos.login.event', $destination['slug'])
                : route('pos.login.tickets');
        }
        unset($destination);

        // Not bare url()->previous() — this page's own form posts back to itself, which
        // would overwrite the session's tracked "previous URL" with this same page on the
        // very next load, turning "Back to counter" into a loop. Instead, the referrer is
        // captured into a dedicated session key ONLY when it's genuinely one of this
        // account's own destination pages — true on the first real visit (linked from that
        // POS page), never true on a reload of /pos/pin itself — so the stash is
        // self-correcting: it's set once from a real POS page and never gets overwritten
        // by this settings page's own URL. This is what lets a multi-destination account
        // return to the SPECIFIC counter they came from, not just the grid.
        $referrer = url()->previous();
        $destinationUrls = collect($destinations)->map(fn ($d) => $this->posDestinationUrl($d));
        if ($destinationUrls->contains($referrer)) {
            session(['pos_pin_return_url' => $referrer]);
        }

        // Re-validated the same way on the way out too — a stashed URL from a destination
        // this account no longer holds (revoked since it was stashed) is never trusted.
        $stashed = session('pos_pin_return_url');
        $backUrl = ($stashed && $destinationUrls->contains($stashed))
            ? $stashed
            : (count($destinations) === 1 ? $this->posDestinationUrl($destinations[0]) : route('pos.select'));

        return view('auth.pos-pin-settings', ['user' => $user, 'destinations' => $destinations, 'backUrl' => $backUrl]);
    }

    /**
     * Setting or changing a PIN always requires the real password IN THIS SAME REQUEST, not
     * just an active session — a session started by PIN login could otherwise reach this
     * same form, and a compromised/guessed PIN must never be enough to install a new one.
     * Submitting the password alone (no new PIN) is a valid, deliberate "just clear the
     * lockout" action.
     */
    public function updatePosPinSettings(Request $request)
    {
        $user = Auth::user();
        $destinations = $this->possiblePosDestinations($user);
        if (!$destinations) {
            abort(403, 'Unauthorized access.');
        }

        $request->validate([
            'current_password' => 'required',
        ]);

        if (!Hash::check($request->current_password, $user->password)) {
            return back()->withErrors(['current_password' => 'That password is incorrect.']);
        }

        $this->clearPosPinLockout($user);

        if ($request->filled('new_pin')) {
            $request->validate([
                'new_pin' => 'digits:6|confirmed',
            ]);

            $user->update(['pos_pin' => Hash::make($request->new_pin), 'pos_pin_set_at' => now()]);
            \App\Services\AuditLogService::log('Updated POS PIN.');

            return back()->with('success', 'Your POS PIN has been updated.');
        }

        return back()->with('success', 'Password verified.');
    }

    /**
     * The shared "credentials/OTP are both good, finish signing them in" tail — used by both
     * the plain login() path (no 2FA) and verifyLoginOtp() (2FA verified) so the actual
     * session/role/redirect logic only exists once.
     */
    private function completeLogin(User $user)
    {
        // A successful sign-in through the real credential (email+password, or its OTP
        // step) is exactly what "revoke by using the email login" means for this account's
        // PIN-login lockout: it proves the front door still works, so there's no reason to
        // keep the faster PIN path shut for them.
        $this->clearPosPinLockout($user);

        // Login always lands on the account's stored/default role — a user holding
        // additional roles (Committee, Event Coordinator, etc. via grant tables) switches
        // to them afterwards from the topbar menu (see switchRole()), rather than picking
        // at the login screen.
        $role = $user->role;
        session(['active_role' => $role]);

        // Auto create devotee profile if their default role is Devotee and one doesn't exist
        if ($role === 'Devotee') {
            $devoteeExists = \Illuminate\Support\Facades\DB::table('devotees')->where('user_id', $user->id)->exists();
            if (!$devoteeExists) {
                \Illuminate\Support\Facades\DB::table('devotees')->insert([
                    'user_id' => $user->id,
                    'address' => 'Auto-created Devotee Profile',
                    'gothra' => 'Not Specified',
                    'nakshatra' => 'Not Specified',
                    'gender' => 'Male',
                    'dob' => '2000-01-01',
                    'verified' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        // Login the user
        Auth::login($user);
        $user->update(['last_login_at' => now()]);

        // An account that is PURELY POS-only (every event assignment is 'pos' level, or a
        // 'view'/'entry' Ticket Controller) may hold more than one such destination at once
        // (two events, or an event plus ticket access) — neither POS page has any
        // navigation to switch between them, so with more than one reachable destination the
        // account picks at login instead of one being silently guessed. Only engages for
        // these two roles — an Admin/Staff/etc. account holding the same grants as a
        // secondary role keeps using the topbar's "Switch Role" as today, since it already
        // has full navigation available.
        //
        // isPurelyPosOnly() is a deliberate all-or-nothing gate, unlike
        // possiblePosDestinations()'s own per-row filtering — a coordinator with even one
        // non-pos assignment mixed in must fall through to the normal console-login logic
        // below entirely, not have that one assignment silently dropped from a fast-path
        // that assumes full POS-only navigation.
        if (in_array($role, ['Event Coordinator', 'Ticket Controller'], true) && $this->isPurelyPosOnly($user)) {
            $destinations = $this->possiblePosDestinations($user, includeAdminLevel: false);
            if (count($destinations) > 1) {
                return redirect()->route('pos.select');
            }
            if (count($destinations) === 1) {
                return $this->redirectToPosDestination($destinations[0]);
            }
            // Zero POS-only destinations for this role — falls through to the existing
            // role-specific logic below, unchanged.
        }

        // An Event Coordinator always lands straight on their workspace — the console for
        // view/entry/admin level, or the counter-style POS page for pos level — rather than a
        // list to click through first. With more than one assigned event, the earliest (by
        // event date) is the default; both pages have their own "Switch Event" menu for the
        // rest. A pos-level coordinator never reaches the console at all — this is their
        // only page.
        if ($role === 'Event Coordinator') {
            $firstAssignment = \Illuminate\Support\Facades\DB::table('event_coordinators')
                ->join('events', 'event_coordinators.event_id', '=', 'events.event_id')
                ->where('event_coordinators.user_id', $user->id)
                ->orderBy('events.event_date')
                ->select('events.event_id', 'events.slug', 'event_coordinators.level')
                ->first();
            if ($firstAssignment) {
                return $firstAssignment->level === 'pos'
                    ? redirect()->route('admin.events.pos', $firstAssignment->event_id)
                    : redirect()->route('admin.events.portal', $firstAssignment->slug ?? $firstAssignment->event_id);
            }
            return redirect()->route('event-coordinator.my-events');
        }

        return redirect()->route($this->dashboardRouteForRole($role));
    }

    /**
     * Switches the session's active role without re-authenticating — reachable from the
     * topbar's "Switch Role" menu for anyone holding more than one granted role. Still
     * enforces the same eligibility (grantedRoles()) and authority-ceiling checks login()
     * used to apply to its role choice, so this can't be used to escalate beyond what the
     * account actually holds.
     */
    public function switchRole(Request $request)
    {
        $request->validate(['role' => 'required|string']);

        $user = Auth::user();
        $grantedRoles = $user->grantedRoles();

        if (!in_array($request->role, $grantedRoles, true)) {
            return redirect()->back()->with('error', 'You are not authorised for the ' . $request->role . ' role.');
        }

        $requestedLevel = \App\Models\RolePermission::levels()[$request->role] ?? PHP_INT_MAX;
        if ($requestedLevel < $user->authorisedLevel()) {
            return redirect()->back()->with('error', 'You are not authorised for that role.');
        }

        session(['active_role' => $request->role]);

        return redirect()->route($this->dashboardRouteForRole($request->role));
    }

    public function logout(Request $request)
    {
        // The SSVK Counter Android app (its user agent carries "SsvkCounterApp") always
        // returns to the counter PIN login, whichever page Logout was tapped on.
        $fromPos = $request->query('from') === 'pos' || str_contains((string) $request->userAgent(), 'SsvkCounterApp');

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route($fromPos ? 'pos.login' : 'login')
            ->with('success', 'Logged out successfully.');
    }

    public function showForgotPassword(Request $request)
    {
        if ($request->has('restart')) {
            session()->forget(['forgot_email', 'forgot_otp_hash', 'forgot_otp_expires_at', 'forgot_otp_attempts', 'forgot_step', 'forgot_otp_verified']);
        }
        
        return response()->view('auth.forgot_password', ['step' => 1])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache')
            ->header('Expires', 'Sat, 01 Jan 2000 00:00:00 GMT');
    }

    public function forgotPassword(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
        ]);

        $user = User::where('email', $request->email)->first();
        if (!$user) {
            return redirect()->route('forgot-password')->withInput()->withErrors(['email' => 'Account does not exist.']);
        }

        $otp = sprintf("%06d", mt_rand(100000, 999999));

        session([
            'forgot_email' => $request->email,
            'forgot_otp_hash' => Hash::make($otp),
            'forgot_otp_expires_at' => now()->addMinutes(10),
            'forgot_otp_attempts' => 0,
        ]);

        try {
            Mail::to($request->email)->send(new \App\Mail\ForgotPasswordMail($otp, '10 minutes', $user->name));
        } catch (\Exception $e) {
            return redirect()->route('forgot-password')->withInput()->withErrors(['email' => 'Failed to send OTP email: ' . $e->getMessage()]);
        }

        return redirect()->route('forgot-password.verify')->with('success', 'A 6-digit OTP code has been sent to ' . $request->email);
    }

    public function showVerifyForgotPasswordOtp(Request $request)
    {
        if (!session()->has('forgot_email')) {
            return redirect()->route('forgot-password');
        }

        return response()->view('auth.forgot_password', ['step' => 2])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache')
            ->header('Expires', 'Sat, 01 Jan 2000 00:00:00 GMT');
    }

    public function verifyForgotPasswordOtp(Request $request)
    {
        $request->validate([
            'otp' => 'required|digits:6',
        ]);

        if (!session()->has('forgot_email')) {
            return redirect()->route('forgot-password')->withErrors(['email' => 'Session expired. Please restart.']);
        }

        $expiresAt = session('forgot_otp_expires_at');
        if (!$expiresAt || now()->greaterThan($expiresAt)) {
            return redirect()->route('forgot-password.verify')->withErrors(['otp' => 'OTP has expired. Please request a new one.']);
        }

        $attempts = session('forgot_otp_attempts', 0);
        if ($attempts >= 5) {
            session()->forget(['forgot_email', 'forgot_otp_hash', 'forgot_otp_expires_at', 'forgot_otp_attempts', 'forgot_step', 'forgot_otp_verified']);
            return redirect()->route('forgot-password')->withErrors(['email' => 'Too many failed attempts. Reset restarted.']);
        }
        session(['forgot_otp_attempts' => $attempts + 1]);

        $hash = session('forgot_otp_hash');
        if (!Hash::check($request->otp, $hash)) {
            return redirect()->route('forgot-password.verify')->withErrors(['otp' => 'Invalid OTP. Please try again.']);
        }

        // Receiving and confirming this OTP already proves ownership of the email,
        // so an account that was never verified (e.g. created by an admin) becomes
        // verified here too — otherwise it would be locked out of login permanently
        // with no way to complete verification.
        $user = User::where('email', session('forgot_email'))->first();
        if ($user && is_null($user->email_verified_at)) {
            $user->email_verified_at = now();
            $user->save();
        }

        session([
            'forgot_otp_verified' => true,
        ]);

        return redirect()->route('forgot-password.reset')->with('success', 'OTP verified successfully. Please set a new password.');
    }

    public function showResetPassword(Request $request)
    {
        if (!session('forgot_otp_verified')) {
            return redirect()->route('forgot-password');
        }

        return response()->view('auth.forgot_password', ['step' => 3])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache')
            ->header('Expires', 'Sat, 01 Jan 2000 00:00:00 GMT');
    }

    public function resetPassword(Request $request)
    {
        if (!session('forgot_otp_verified')) {
            return redirect()->route('forgot-password');
        }

        $request->validate([
            'password' => 'required|confirmed|min:6',
        ], [
            'password.required' => 'New Password is required.',
            'password.confirmed' => 'Confirm Password does not match.',
            'password.min' => 'Password must be at least 6 characters.',
        ]);

        $email = session('forgot_email');
        $user = User::where('email', $email)->first();
        if (!$user) {
            return redirect()->route('forgot-password');
        }

        $user->password = Hash::make($request->password);
        $user->password_changed_at = now();
        $user->save();

        try {
            Mail::to($user->email)->send(new \App\Mail\PasswordChangedMail($user->name));
        } catch (\Exception $e) {
            // Ignore mail errors
        }

        session()->forget(['forgot_email', 'forgot_otp_hash', 'forgot_otp_expires_at', 'forgot_otp_attempts', 'forgot_step', 'forgot_otp_verified']);

        return redirect()->route('login')->with('success', 'Password updated successfully. Please login.');
    }

    /**
     * Landing page for the link an admin sends via SystemUserController::sendResetLink() —
     * distinct from the self-service OTP flow above. Uses Laravel's built-in password
     * broker (token hashed/expired/throttled/single-use for free), not the OTP session flow.
     */
    public function showResetPasswordLink(Request $request, string $token)
    {
        return view('auth.set-new-password', [
            'token' => $token,
            'email' => $request->query('email'),
        ]);
    }

    public function resetPasswordLink(Request $request)
    {
        $request->validate([
            'token' => 'required',
            'email' => 'required|email',
            'password' => 'required|confirmed|min:6',
        ], [
            'password.required' => 'New Password is required.',
            'password.confirmed' => 'Confirm Password does not match.',
            'password.min' => 'Password must be at least 6 characters.',
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function ($user, $password) {
                $user->password = Hash::make($password);
                $user->password_changed_at = now();
                $user->save();

                try {
                    Mail::to($user->email)->send(new \App\Mail\PasswordChangedMail($user->name));
                } catch (\Exception $e) {
                    // Ignore mail errors
                }
            }
        );

        return $status === Password::PASSWORD_RESET
            ? redirect()->route('login')->with('success', 'Password updated successfully. Please login.')
            : back()->withErrors(['email' => __($status)])->withInput($request->only('email'));
    }

    public function forgotPasswordResend(Request $request)
    {
        $email = session('forgot_email');
        if (!$email) {
            return response()->json(['success' => false, 'message' => 'Session expired. Reset restarted.'], 400);
        }

        $otp = sprintf("%06d", mt_rand(100000, 999999));

        session([
            'forgot_otp_hash' => Hash::make($otp),
            'forgot_otp_expires_at' => now()->addMinutes(10),
            'forgot_otp_attempts' => 0,
        ]);

        try {
            $user = User::where('email', $email)->first();
            Mail::to($email)->send(new \App\Mail\ForgotPasswordMail($otp, '10 minutes', $user->name ?? null));
            return response()->json(['success' => true, 'message' => 'A new OTP has been sent to your email.']);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Failed to send verification email: ' . $e->getMessage()], 500);
        }
    }
}