<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use App\Services\AccountSetupService;
use App\Services\StripeConfigService;
use App\Models\Setting;
use App\Models\RolePermission;
use App\Models\User;
use Stripe\StripeClient;


class DevoteeController extends Controller
{

public function dashboard(Request $request)
{
    if ($request->get('tab') === 'membership' && !RolePermission::can('Devotee', 'membership', 'view')) {
        return redirect()->route('devotee.dashboard')->with('error', 'Membership self-service is not available. Please contact the temple office.');
    }

    $user = Auth::user();


    $devotee = DB::table('devotees')
        ->where('user_id',$user->id)
        ->first();


    if(!$devotee)
{
    return view('devotee.dashboard',[
        'user' => $user,
        'devotee' => null,
        'membership' => null,
        'poojaCount' => 0,
        'upcomingPoojas' => 0,
        'totalDonation' => 0,
        'recentDonations' => collect(),
        'recentBookings' => collect(),
        'events' => DB::table('events')
                        ->where('status','Upcoming')
                        ->limit(3)
                        ->get()
    ]);
}


    $this->initializeDevoteeMembershipDates($devotee);

    $membership = DB::table('memberships')
        ->where('membership_id',$devotee->membership_id)
        ->first();



    $poojaCount = DB::table('pooja_bookings')
        ->where('devotee_id',$devotee->devotee_id)
        ->count();



    $upcomingPoojas = DB::table('pooja_bookings')
        ->where('devotee_id',$devotee->devotee_id)
        ->where('booking_date','>=',date('Y-m-d'))
        ->count();



    $totalDonation = DB::table('donations')
        ->where('devotee_id',$devotee->devotee_id)
        ->where('payment_status', 'Paid')
        ->sum('amount');



    $recentDonations = DB::table('donations')
        ->where('devotee_id',$devotee->devotee_id)
        ->orderBy('donation_date','desc')
        ->limit(3)
        ->get();



    $recentBookings = DB::table('pooja_bookings')
        ->join('poojas', 'pooja_bookings.pooja_id', '=', 'poojas.pooja_id')
        ->leftJoin('priests', 'pooja_bookings.priest_id', '=', 'priests.priest_id')
        ->leftJoin('users as priest_user', 'priests.user_id', '=', 'priest_user.id')
        ->where('pooja_bookings.devotee_id', $devotee->devotee_id)
        ->select(
            'pooja_bookings.booking_id',
            'poojas.pooja_name',
            'pooja_bookings.booking_date',
            'pooja_bookings.booking_time',
            'pooja_bookings.booking_type',
            'pooja_bookings.payment_status',
            'pooja_bookings.booking_status',
            'priest_user.name as priest_name'
        )
        ->orderBy('pooja_bookings.booking_date', 'desc')
        ->orderBy('pooja_bookings.booking_time', 'desc')
        ->get();



    $events = DB::table('events')
        ->where('status','Upcoming')
        ->limit(3)
        ->get();



    $daysRemaining = null;
    if ($devotee && $devotee->membership_id && $devotee->membership_end_date) {
        $endDate = strtotime($devotee->membership_end_date);
        $diff = $endDate - strtotime(date('Y-m-d'));
        $daysRemaining = max(0, intval(round($diff / (60 * 60 * 24))));
    }

    return view(
        'devotee.dashboard',
        compact(
            'user',
            'devotee',
            'membership',
            'poojaCount',
            'upcomingPoojas',
            'totalDonation',
            'recentDonations',
            'recentBookings',
            'events',
            'daysRemaining'
        )
    );
}

    // ============================================
    // ADMIN DEVOTEE CRUD OPERATIONS
    // ============================================

    public function manageDevotees(Request $request)
    {
        $user = Auth::user();
        if (!$user || !RolePermission::can(session('active_role', $user->role), 'devotees', 'view')) {
            abort(403, 'Unauthorized access.');
        }
        $canAdd = RolePermission::can(session('active_role', $user->role), 'devotees', 'add');
        $canEdit = RolePermission::can(session('active_role', $user->role), 'devotees', 'edit');
        $canDelete = RolePermission::can(session('active_role', $user->role), 'devotees', 'delete');

        $status = $request->get('verification_status');

        $query = DB::table('devotees')
            ->join('users', 'devotees.user_id', '=', 'users.id')
            ->leftJoin('memberships', 'devotees.membership_id', '=', 'memberships.membership_id')
            ->select(
                'devotees.*',
                'users.name',
                'users.email',
                'users.mobile',
                'users.email_verified_at',
                'memberships.membership_name'
            );

        if ($status === 'Verified') {
            $query->whereNotNull('users.email_verified_at');
        } elseif ($status === 'Unverified') {
            $query->whereNull('users.email_verified_at');
        }

        $devotees = $query->get();

        $memberships = DB::table('memberships')->where('status', 'Active')->get();

        return view('admin.manage-devotees', compact('devotees', 'memberships', 'status', 'canAdd', 'canEdit', 'canDelete'));
    }

    public function addDevoteePage()
    {
        $user = Auth::user();
        if (!$user || !RolePermission::can(session('active_role', $user->role), 'devotees', 'add')) {
            abort(403, 'Unauthorized access.');
        }
        $memberships = DB::table('memberships')->where('status', 'Active')->get();
        return view('admin.add-devotee', compact('memberships'));
    }

    public function storeDevotee(Request $request)
    {
        $user = Auth::user();
        if (!$user || !RolePermission::can(session('active_role', $user->role), 'devotees', 'add')) {
            return redirect()->back()->with('error', 'Unauthorized access.');
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'mobile' => 'required|string|max:15|unique:users,mobile',
            'gender' => 'nullable|string|in:Male,Female,Other',
            'dob' => 'nullable|date',
            'gothra' => 'nullable|string|max:100',
            'nakshatra' => 'nullable|string|max:100',
            'address' => 'nullable|string',
            'membership_id' => 'nullable|exists:memberships,membership_id',
            'verified' => 'required|boolean',
        ]);

        // Never shown or emailed anywhere — the account is only reachable via the
        // password-setup link sent below (AccountSetupService), never this value.
        $password = Str::random(40);

        DB::beginTransaction();

        try {
            $existingUser = DB::table('users')
                ->where('email', $request->email)
                ->orWhere('mobile', $request->mobile)
                ->first();

            if ($existingUser) {
                $existingDevotee = DB::table('devotees')
                    ->where('user_id', $existingUser->id)
                    ->first();

                if ($existingDevotee) {
                    DB::rollBack();
                    return redirect()->back()
                        ->with('error', 'This user is already registered as a Devotee.')
                        ->withInput();
                }

                DB::table('users')
                    ->where('id', $existingUser->id)
                    ->update([
                        'role' => 'Devotee',
                        'status' => 'Active',
                        'email_verified_at' => now(),
                        'updated_at' => now()
                    ]);

                $userId = $existingUser->id;
            } else {
                $userId = DB::table('users')->insertGetId([
                    'name' => $request->name,
                    'email' => $request->email,
                    'mobile' => $request->mobile,
                    'password' => \Illuminate\Support\Facades\Hash::make($password),
                    'role' => 'Devotee',
                    'status' => 'Active',
                    'must_change_password' => 1,
                    'email_verified_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now()
                ]);
            }

            // Membership dates calculation
            $membershipStartDate = null;
            $membershipEndDate = null;
            if ($request->membership_id) {
                $membership = DB::table('memberships')->where('membership_id', $request->membership_id)->first();
                if ($membership) {
                    $membershipStartDate = date('Y-m-d');
                    $months = $membership->duration_months ?? 1;
                    $membershipEndDate = date('Y-m-d', strtotime("+$months months"));
                }
            }

            DB::table('devotees')->insert([
                'user_id' => $userId,
                'gothra' => $request->gothra,
                'nakshatra' => $request->nakshatra,
                'gender' => $request->gender,
                'dob' => $request->dob,
                'address' => $request->address,
                'membership_id' => $request->membership_id,
                'membership_start_date' => $membershipStartDate,
                'membership_end_date' => $membershipEndDate,
                'verified' => $request->verified,
                'created_at' => now(),
                'updated_at' => now()
            ]);

            DB::commit();

            // An existing user's real password is never touched (see the $existingUser
            // branch above) — no setup link is needed, they already have working credentials.
            if ($existingUser) {
                return redirect()->route('admin.devotees.index')->with('success', 'User promoted to Devotee successfully!');
            }

            $setup = AccountSetupService::sendPasswordSetupLink(User::find($userId));
            $message = 'Devotee Added Successfully!' . ($setup['emailed'] ? ' A password setup link has been emailed to them.' : '');

            if ($setup['show_link']) {
                return redirect()->route('admin.devotees.index')
                    ->with('success', $message)
                    ->with('success_user_created', [
                        'name' => $request->name,
                        'email' => $request->email,
                        'setup_url' => $setup['url'],
                        'role' => 'Devotee'
                    ]);
            }

            return redirect()->route('admin.devotees.index')->with('success', $message);

        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()
                ->with('error', 'Failed to add devotee: ' . $e->getMessage())
                ->withInput();
        }
    }

    public function updateDevotee(Request $request, $id)
    {
        $user = Auth::user();
        if (!$user || !RolePermission::can(session('active_role', $user->role), 'devotees', 'edit')) {
            return redirect()->back()->with('error', 'Unauthorized access.');
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'mobile' => 'required|string|max:15',
            'email' => 'required|email',
            'gothra' => 'nullable|string|max:100',
            'nakshatra' => 'nullable|string|max:100',
            'gender' => 'nullable|string|in:Male,Female,Other',
            'dob' => 'nullable|date',
            'address' => 'nullable|string',
            'membership_id' => 'nullable|exists:memberships,membership_id',
            'verified' => 'required|boolean',
        ]);

        DB::beginTransaction();

        try {
            $devotee = DB::table('devotees')->where('devotee_id', $id)->first();
            if (!$devotee) {
                return redirect()->back()->with('error', 'Devotee not found.');
            }

            // Verify unique email/mobile among other users
            $dupEmail = DB::table('users')->where('email', $request->email)->where('id', '!=', $devotee->user_id)->first();
            if ($dupEmail) {
                return redirect()->back()->with('error', 'Email address is already in use.')->withInput();
            }

            $dupMobile = DB::table('users')->where('mobile', $request->mobile)->where('id', '!=', $devotee->user_id)->first();
            if ($dupMobile) {
                return redirect()->back()->with('error', 'Mobile number is already in use.')->withInput();
            }

            $membershipStartDate = $devotee->membership_start_date;
            $membershipEndDate = $devotee->membership_end_date;

            if ($request->membership_id != $devotee->membership_id) {
                if ($request->membership_id) {
                    $membership = DB::table('memberships')->where('membership_id', $request->membership_id)->first();
                    if ($membership) {
                        $membershipStartDate = date('Y-m-d');
                        $months = $membership->duration_months ?? 1;
                        $membershipEndDate = date('Y-m-d', strtotime("+$months months"));
                    }
                } else {
                    $membershipStartDate = null;
                    $membershipEndDate = null;
                }
            }

            DB::table('devotees')
                ->where('devotee_id', $id)
                ->update([
                    'gothra' => $request->gothra,
                    'nakshatra' => $request->nakshatra,
                    'gender' => $request->gender,
                    'dob' => $request->dob,
                    'address' => $request->address,
                    'membership_id' => $request->membership_id,
                    'membership_start_date' => $membershipStartDate,
                    'membership_end_date' => $membershipEndDate,
                    'verified' => $request->verified,
                    'updated_at' => now()
                ]);

            DB::table('users')
                ->where('id', $devotee->user_id)
                ->update([
                    'name' => $request->name,
                    'mobile' => $request->mobile,
                    'email' => $request->email,
                    'updated_at' => now()
                ]);

            DB::commit();

            return redirect()->route('admin.devotees.index')
                ->with('success', 'Devotee Updated Successfully');

        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()
                ->with('error', 'Failed to update devotee: ' . $e->getMessage())
                ->withInput();
        }
    }

    public function deleteDevotee($id)
    {
        $user = Auth::user();
        if (!$user || !RolePermission::can(session('active_role', $user->role), 'devotees', 'delete')) {
            return redirect()->back()->with('error', 'Unauthorized access.');
        }

        DB::beginTransaction();

        try {
            $devotee = DB::table('devotees')
                ->where('devotee_id', $id)
                ->first();

            if (!$devotee) {
                return redirect()->back()->with('error', 'Devotee not found.');
            }

            DB::table('devotees')
                ->where('devotee_id', $id)
                ->delete();

            DB::table('users')
                ->where('id', $devotee->user_id)
                ->delete();

            DB::commit();

            return redirect()->route('admin.devotees.index')
                ->with('success', 'Devotee Deleted Successfully');

        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()
                ->with('error', 'Failed to delete devotee: ' . $e->getMessage());
        }
    }

    private function initializeDevoteeMembershipDates($devotee)
    {
        if ($devotee && $devotee->membership_id && !$devotee->membership_end_date) {
            $membership = DB::table('memberships')
                ->where('membership_id', $devotee->membership_id)
                ->first();
            $months = $membership ? ($membership->duration_months ?? 1) : 1;
            $startDate = date('Y-m-d');
            $endDate = date('Y-m-d', strtotime("+$months months"));
            DB::table('devotees')
                ->where('devotee_id', $devotee->devotee_id)
                ->update([
                    'membership_start_date' => $startDate,
                    'membership_end_date' => $endDate,
                    'updated_at' => now()
                ]);
            $devotee->membership_start_date = $startDate;
            $devotee->membership_end_date = $endDate;
        }
    }

    private function getMembershipLevel($membershipId)
    {
        if ($membershipId == 1) return 1; // Silver
        if ($membershipId == 2) return 2; // Gold
        if ($membershipId == 3) return 3; // Platinum
        return 0;
    }

    /**
     * Starts a Stripe Checkout session for a pending pooja booking or a membership
     * purchase — replaces the old UPI QR code page, which only ever trusted the devotee's
     * own "I've paid" click with no actual payment verification. Mirrors
     * DonationController::startStripeCheckout()'s own pattern, redirecting straight to
     * Stripe rather than rendering an intermediate page.
     */
    public function showPaymentPage(Request $request)
    {
        $user = Auth::user();
        $devotee = DB::table('devotees')->where('user_id', $user->id)->first();
        if (!$devotee) {
            return redirect()->route('devotee.dashboard')->with('error', 'Devotee profile not found.');
        }

        $this->initializeDevoteeMembershipDates($devotee);

        $type = $request->get('type');
        $amount = 0;
        $title = '';
        $remarks = '';
        $metadata = [
            'flow' => 'devotee_payment',
            'devotee_payment_type' => $type,
            'devotee_id' => (string) $devotee->devotee_id,
            'devotee_user_id' => (string) $user->id,
        ];

        if ($type === 'pooja') {
            $bookingIds = array_filter(explode(',', $request->get('booking_ids', '')));
            $bookings = DB::table('pooja_bookings')
                ->whereIn('booking_id', $bookingIds)
                ->where('devotee_id', $devotee->devotee_id)
                ->get();

            if ($bookings->isEmpty()) {
                return redirect()->route('devotee.dashboard')->with('error', 'No valid pending bookings found.');
            }
            if ($bookings->contains(fn ($b) => $b->payment_status === 'Paid')) {
                return redirect()->route('devotee.dashboard')->with('error', 'One or more of these bookings has already been paid.');
            }

            $amount = $bookings->sum('total_amount');
            $title = 'Pooja Booking Payment';
            $remarks = 'Pooja Booking #' . implode(', #', $bookingIds);
            $metadata['booking_ids'] = implode(',', $bookingIds);
        } elseif ($type === 'membership') {
            if (!RolePermission::can('Devotee', 'membership', 'add')) {
                return redirect()->route('devotee.dashboard')->with('error', 'Membership self-service is not available. Please contact the temple office.');
            }

            $membershipId = $request->get('membership_id');
            $membershipPlan = DB::table('memberships')->where('membership_id', $membershipId)->first();
            if (!$membershipPlan) {
                return redirect()->route('devotee.dashboard')->with('error', 'Invalid membership plan.');
            }

            // Check active membership compatibility
            $daysRemaining = null;
            if ($devotee->membership_id && $devotee->membership_end_date) {
                $endDate = strtotime($devotee->membership_end_date);
                $diff = $endDate - strtotime(date('Y-m-d'));
                $daysRemaining = max(0, intval(round($diff / (60 * 60 * 24))));
            }

            $activeLevel = 0;
            if ($devotee->membership_id && $daysRemaining > 0) {
                $activeLevel = $this->getMembershipLevel($devotee->membership_id);
            }

            $newLevel = $this->getMembershipLevel($membershipId);

            if ($activeLevel > 0 && $newLevel <= $activeLevel) {
                return redirect()->route('devotee.dashboard')->with('error', 'You cannot purchase a plan lower than or equal to your current active tier until it expires.');
            }

            // 'price' is the real column (see database/migrations/2026_06_21_000000_create_core_domain_tables.php) —
            // this used to read a 'membership_fee' column that doesn't exist, which silently
            // priced every subscription at $0 under the old honor-system "QR scanned" flow.
            // That never surfaced because nothing actually verified payment; it would have
            // surfaced immediately once real Stripe charges went through this page.
            $amount = $membershipPlan->price;
            $title = $membershipPlan->membership_name . ' Membership Subscription';
            $remarks = $membershipPlan->membership_name . ' subscription';
            $metadata['membership_id'] = (string) $membershipId;
        } else {
            return redirect()->route('devotee.dashboard')->with('error', 'Invalid payment type.');
        }

        if (!Setting::get('stripe_enabled', true) || !StripeConfigService::secret()) {
            return redirect()->route('devotee.dashboard')->with('error', 'Online payment is currently unavailable. Please contact the temple office.');
        }

        $currency = strtolower(Setting::get('currency_code', 'AUD'));
        $templeName = Setting::get('temple_name', 'Temple Donation');

        try {
            $stripe = new StripeClient(StripeConfigService::secret());
            $session = $stripe->checkout->sessions->create([
                'mode' => 'payment',
                'payment_method_types' => ['card'],
                'customer_email' => $user->email,
                'line_items' => [[
                    'price_data' => [
                        'currency' => $currency,
                        'unit_amount' => (int) round($amount * 100),
                        'product_data' => [
                            'name' => $title . ' — ' . $templeName,
                            'description' => $remarks,
                        ],
                    ],
                    'quantity' => 1,
                ]],
                'success_url' => route('devotee.payment.stripe.success') . '?session_id={CHECKOUT_SESSION_ID}',
                'cancel_url' => route('devotee.payment.stripe.cancel'),
                'metadata' => $metadata,
            ]);
        } catch (\Exception $e) {
            Log::error('Devotee Stripe checkout session creation failed: ' . $e->getMessage());
            return redirect()->route('devotee.dashboard')->with('error', 'Unable to start the online payment right now. Please try again later.');
        }

        return redirect($session->url);
    }

    /**
     * Stripe redirects the devotee here after a successful Checkout Session.
     */
    public function stripeSuccess(Request $request)
    {
        $sessionId = $request->query('session_id');
        if (!$sessionId) {
            return redirect()->route('devotee.dashboard')->with('error', 'Missing payment session.');
        }

        try {
            $stripe = new StripeClient(StripeConfigService::secret());
            $session = $stripe->checkout->sessions->retrieve($sessionId);
        } catch (\Exception $e) {
            Log::error('Devotee Stripe session verification failed: ' . $e->getMessage());
            return redirect()->route('devotee.dashboard')->with('error', 'Could not verify your payment. Please contact the temple office if you were charged.');
        }

        if ($session->payment_status !== 'paid') {
            return redirect()->route('devotee.dashboard')->with('error', 'Payment was not completed.');
        }

        $result = $this->confirmDevoteeStripePayment((array) $session->metadata, $sessionId);

        return redirect()->route('devotee.dashboard')->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    /**
     * Stripe redirects the devotee here if they abandon Checkout without paying — the
     * booking/membership itself is left exactly as it was (still Pending), same as any
     * other unpaid booking, so they can retry "Pay Now" or settle it at the temple office.
     */
    public function stripeCancel(Request $request)
    {
        return redirect()->route('devotee.dashboard')->with('error', 'Payment was cancelled — no charge was made.');
    }

    /**
     * Authoritative confirmation shared by stripeSuccess() above and DonationController::
     * stripeWebhook()'s devotee_payment branch, so a booking/membership is confirmed
     * whichever of the two reaches it first — and only once. A pooja booking has its own
     * payment_status to guard on (same pattern as donations); a membership purchase has no
     * equivalent per-purchase row, so the Checkout Session id itself is the idempotency key.
     */
    public function confirmDevoteeStripePayment(array $metadata, string $sessionId): array
    {
        if (!Cache::add('stripe_session_processed:' . $sessionId, true, now()->addDay())) {
            return ['success' => true, 'message' => 'Payment already processed.'];
        }

        $type = $metadata['devotee_payment_type'] ?? null;

        if ($type === 'pooja') {
            $bookingIds = array_filter(explode(',', $metadata['booking_ids'] ?? ''));
            if (!$bookingIds) {
                return ['success' => false, 'message' => 'Payment confirmed but no booking reference was found — please contact the temple office.'];
            }

            $justConfirmed = DB::table('pooja_bookings')
                ->whereIn('booking_id', $bookingIds)
                ->where('payment_status', '!=', 'Paid')
                ->update(['payment_status' => 'Paid', 'booking_status' => 'Confirmed', 'updated_at' => now()]);

            if ($justConfirmed) {
                DB::table('booking_payments')->whereIn('booking_id', $bookingIds)->update(['status' => 'Paid', 'updated_at' => now()]);
                foreach ($bookingIds as $bId) {
                    DB::table('booking_status_logs')->insert([
                        'booking_id' => $bId, 'status_from' => 'Pending', 'status_to' => 'Confirmed',
                        'changed_by' => isset($metadata['devotee_user_id']) ? (int) $metadata['devotee_user_id'] : null,
                        'remarks' => 'Payment completed via Stripe. Status auto-confirmed.',
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }

            return ['success' => true, 'message' => 'Payment successful! Your bookings have been paid and confirmed.'];
        }

        if ($type === 'membership') {
            $membershipId = $metadata['membership_id'] ?? null;
            $devoteeId = $metadata['devotee_id'] ?? null;
            $membershipPlan = $membershipId ? DB::table('memberships')->where('membership_id', $membershipId)->first() : null;
            $devotee = $devoteeId ? DB::table('devotees')->where('devotee_id', $devoteeId)->first() : null;

            if (!$membershipPlan || !$devotee) {
                return ['success' => false, 'message' => 'Payment confirmed but the membership plan could not be found — please contact the temple office.'];
            }

            $daysRemaining = null;
            if ($devotee->membership_id && $devotee->membership_end_date) {
                $endDate = strtotime($devotee->membership_end_date);
                $diff = $endDate - strtotime(date('Y-m-d'));
                $daysRemaining = max(0, intval(round($diff / (60 * 60 * 24))));
            }

            $activeLevel = ($devotee->membership_id && $daysRemaining > 0) ? $this->getMembershipLevel($devotee->membership_id) : 0;
            $newLevel = $this->getMembershipLevel($membershipId);
            $isUpgrade = $activeLevel > 0 && $newLevel > $activeLevel;

            $months = $membershipPlan->duration_months ?? 1;
            $startDate = date('Y-m-d');
            $endDate = $isUpgrade ? date('Y-m-d', strtotime("+$months months +5 days")) : date('Y-m-d', strtotime("+$months months"));

            DB::table('devotees')->where('devotee_id', $devotee->devotee_id)->update([
                'membership_id' => $membershipId,
                'membership_start_date' => $startDate,
                'membership_end_date' => $endDate,
                'updated_at' => now(),
            ]);

            $bonusMsg = $isUpgrade ? ' with a bonus of 5 extra days!' : '.';
            return ['success' => true, 'message' => 'Subscription successful! You are now a ' . $membershipPlan->membership_name . ' member' . $bonusMsg];
        }

        return ['success' => false, 'message' => 'Payment confirmed but the purchase type was not recognised — please contact the temple office.'];
    }
}