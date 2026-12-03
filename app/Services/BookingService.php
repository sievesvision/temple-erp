<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingPayment;
use App\Models\BookingStatusLog;
use App\Models\Devotee;
use App\Models\Pooja;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * The one shared creation/cancellation path for every pooja-booking entry point (devotee
 * self-booking, public no-login booking, Pooja Portal, Ticket POS, Priest Portal) — see
 * the Pooja Bookings plan's Phase A. Existing callers (BookingController::storeBooking(),
 * StaffController::counterBookPooja()) keep their own duplicated insert logic for now and
 * are refactored onto this service as a separate, explicit step so each change stays small
 * and independently verifiable; new entry points (Phases C-F) call this from day one.
 */
class BookingService
{
    /**
     * Creator roles that have already vetted the booking at creation time (staff on a
     * till, an admin/committee member on the Pooja Portal, a priest booking their own
     * slot) — their bookings skip the Pending review step and start life Confirmed. A
     * Devotee or an unauthenticated public booker's booking always starts Pending.
     */
    private const CONFIRMED_ON_CREATE_ROLES = ['Priest', 'Admin', 'Committee', 'Ticket Controller', 'Staff'];

    /**
     * Matches an existing account by email or mobile first (same pattern
     * SystemUserController::store() already uses for "Add X" flows), so a repeat walk-in
     * or public booker is recognised rather than issued a second account. A brand-new
     * match gets a real User+Devotee and a password-setup link — replacing the old
     * offline_{mobile}_{uniqid}@templeconnect.com fake-email pattern everywhere this
     * service is used.
     */
    public function findOrCreateDevotee(string $name, string $mobile, string $email): Devotee
    {
        $user = User::where('email', $email)->orWhere('mobile', $mobile)->first();

        if (!$user) {
            $user = User::create([
                'name' => $name,
                'email' => $email,
                'mobile' => $mobile,
                'password' => Hash::make(Str::random(40)),
                'role' => 'Devotee',
                'status' => 'Active',
            ]);
            $user->email_verified_at = now();
            $user->save();

            AccountSetupService::sendPasswordSetupLink($user);
        }

        $devotee = Devotee::where('user_id', $user->id)->first();
        if (!$devotee) {
            $devotee = Devotee::create([
                'user_id' => $user->id,
                'address' => 'Not Specified',
                'gothra' => 'Not Specified',
                'nakshatra' => 'Not Specified',
                'gender' => 'Not Specified',
                'dob' => null,
                'verified' => 1,
            ]);
        }

        return $devotee;
    }

    /**
     * Creates one pooja booking. $data keys: pooja_id, booking_date, booking_time,
     * booking_type (Offline|Online, default Offline), delivery_address (required if
     * Online), payment_method, priest_id (explicit assignment — e.g. a priest booking
     * their own slot) OR priest_option (auto|preferred) + preferred_priest_id, devotee_id
     * (already-known devotee, e.g. the logged-in devotee wizard) OR devotee_name +
     * devotee_mobile + devotee_email (routed through findOrCreateDevotee()), payment_status
     * (default Pending), remarks (optional, logged on the initial status row).
     *
     * Custom pooja (something not in the catalog — the counter enters its own description
     * and fee at booking time): pass custom_pooja_label (string) and custom_fee (numeric);
     * $data['pooja_id'] must still point at the permanent "Custom Pooja" catalog row
     * (Setting::get('custom_pooja_id')) so every existing join on pooja_id keeps working.
     * custom_fee overrides the catalog fee outright and skips the membership discount
     * (there's no sensible "% off" on a one-off improvised price); custom_pooja_label
     * overrides the pooja's own name everywhere this booking is displayed or emailed.
     *
     * participant_details (optional, free text): who the booking actually covers and
     * what they plan to do — e.g. several family members' names, gothram, nakshatram —
     * rather than a repeating structured field per person. Shown as-is to staff/priest.
     *
     * $applyMembershipDiscount defaults to true (a devotee's own membership discount is
     * real and should apply everywhere they're recognised); StaffController's counter-
     * booking refactor passes false to keep its pre-existing "no discount for walk-ins"
     * behaviour unchanged.
     */
    public function create(array $data, string $createdByRole, ?int $createdByUserId, bool $applyMembershipDiscount = true): Booking
    {
        $pooja = Pooja::where('pooja_id', $data['pooja_id'])->first();
        if (!$pooja || $pooja->status !== 'Active') {
            throw new \RuntimeException('Selected pooja is inactive or not found.');
        }

        $bookingType = $data['booking_type'] ?? 'Offline';
        if ($bookingType === 'Online' && !$pooja->online_allowed) {
            throw new \RuntimeException("Online bookings are not supported for {$pooja->pooja_name}.");
        }

        $date = $data['booking_date'];
        $time = $data['booking_time'];

        if (!empty($data['devotee_id'])) {
            $devotee = Devotee::where('devotee_id', $data['devotee_id'])->first();
            if (!$devotee) {
                throw new \RuntimeException('Devotee profile not found.');
            }
        } else {
            $devotee = $this->findOrCreateDevotee($data['devotee_name'], $data['devotee_mobile'], $data['devotee_email']);
        }

        // The office's own closures (Operations › Slots & blocks) apply to every entry point.
        // The counter's calendar also passes enforce_slots, which adds the weekly pattern,
        // the notice period and the booking window on top (see BookingSlots::whyNotBookable()).
        $slotStart = substr((string) $time, 0, 5);
        if (!empty($data['enforce_slots'])) {
            $why = BookingSlots::whyNotBookable($date, $slotStart, $pooja, $data['priest_id'] ?? null);
            if ($why !== null) {
                throw new \RuntimeException($why);
            }
        } elseif ($block = BookingSlots::blockOverlapping($date, $slotStart, \Carbon\Carbon::parse("$date $slotStart")->addMinutes(BookingSlots::durationMinutes($pooja))->format('H:i'))) {
            throw new \RuntimeException('That time is blocked by the office: ' . $block->reason . '.');
        }

        $assignedPriestId = $this->resolvePriest($data, $pooja->pooja_id, $date, $time);
        if (!empty($data['priest_id']) && $assignedPriestId === null && !empty($data['require_priest'])) {
            throw new \RuntimeException('That priest is not free at this time — pick another priest or slot.');
        }

        $customPoojaLabel = trim((string) ($data['custom_pooja_label'] ?? ''));
        $customFee = isset($data['custom_fee']) && $data['custom_fee'] !== '' ? (float) $data['custom_fee'] : null;
        $displayName = $customPoojaLabel !== '' ? $customPoojaLabel : $pooja->pooja_name;

        $discountPercentage = 0;
        if ($customFee === null && $applyMembershipDiscount && $devotee->membership_id) {
            $membership = DB::table('memberships')->where('membership_id', $devotee->membership_id)->first();
            if ($membership && $membership->status === 'Active') {
                $discountPercentage = $membership->discount_percentage ?? 0;
            }
        }

        $amount = $customFee ?? $pooja->pooja_fee;
        $discountAmount = round(($amount * $discountPercentage) / 100, 2);
        $shippingCharge = ($bookingType === 'Online') ? 200.00 : 0.00;
        $totalAmount = $amount - $discountAmount + $shippingCharge;

        // The counter decides explicitly: confirmed now (the priest agreed in person or by
        // phone) or held as Pending until the priest or the office confirms.
        $bookingStatus = in_array($data['booking_status'] ?? null, ['Pending', 'Confirmed'], true)
            ? $data['booking_status']
            : (in_array($createdByRole, self::CONFIRMED_ON_CREATE_ROLES, true) ? 'Confirmed' : 'Pending');
        $paymentMethod = $data['payment_method'] ?? 'Cash';
        $paymentStatus = $data['payment_status'] ?? 'Pending';

        DB::beginTransaction();
        try {
            $booking = Booking::create([
                'devotee_id' => $devotee->devotee_id,
                'pooja_id' => $pooja->pooja_id,
                'custom_pooja_label' => $customPoojaLabel !== '' ? $customPoojaLabel : null,
                'participant_details' => $data['participant_details'] ?? null,
                'priest_id' => $assignedPriestId,
                'booking_date' => $date,
                'booking_time' => $time,
                'booking_type' => $bookingType,
                'delivery_address' => $data['delivery_address'] ?? null,
                'shipping_charge' => $shippingCharge,
                'amount' => $amount,
                'discount_amount' => $discountAmount,
                'total_amount' => $totalAmount,
                'payment_method' => $paymentMethod,
                'payment_status' => $paymentStatus,
                'booking_status' => $bookingStatus,
            ]);

            BookingStatusLog::create([
                'booking_id' => $booking->booking_id,
                'status_from' => null,
                'status_to' => $bookingStatus,
                'changed_by' => $createdByUserId,
                'remarks' => $data['remarks'] ?? "Booking created by {$createdByRole}.",
            ]);

            BookingPayment::create([
                'booking_id' => $booking->booking_id,
                'payment_method' => $paymentMethod,
                'transaction_id' => strtoupper($createdByRole === 'Devotee' || $createdByRole === 'Public' ? 'TXN' . uniqid() : 'OFFLINE-' . uniqid()),
                'amount' => $totalAmount,
                'status' => $paymentStatus,
            ]);

            $devoteeUserId = $devotee->user_id;
            NotificationService::notify($devoteeUserId, "Your pooja booking for {$displayName} on {$date} has been placed. Status: {$bookingStatus}.");
            NotificationService::notifyAdmin("New booking created by {$createdByRole} (Booking ID #{$booking->booking_id}).");
            if ($assignedPriestId) {
                $priestUserId = DB::table('priests')->where('priest_id', $assignedPriestId)->value('user_id');
                if ($priestUserId) {
                    NotificationService::notify($priestUserId, "You've been assigned pooja booking #{$booking->booking_id} ({$displayName}) on {$date} at {$time}.");
                }
            }

            AuditLogService::log("Pooja booking #{$booking->booking_id} created by {$createdByRole} for Devotee ID {$devotee->devotee_id}.", $createdByUserId);

            DB::commit();

            // Only one email per booking: a Pending one (devotee self-service/public,
            // nobody has vetted it yet) gets the admin "needs attention" email so someone
            // actually reviews it — a Confirmed one (POS/Portal/Priest, already vetted by
            // whoever created it) skips that entirely and goes straight to the devotee's
            // own confirmation, which already covers paid/due and every other detail.
            // defer_confirmation_email: the counter confirmed it and is taking payment right
            // now — the one email goes out once it's paid (see markPaid()).
            if ($bookingStatus === 'Confirmed' && !empty($data['defer_confirmation_email'])) {
                // nothing yet
            } elseif ($bookingStatus === 'Confirmed') {
                BookingNotificationService::sendConfirmation($booking);
            } else {
                BookingNotificationService::notifyCreated($booking, $createdByRole);
            }

            return $booking;
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Cancels a booking already created via create() (or the pre-existing storeBooking()/
     * counterBookPooja() insert paths — this doesn't care who created it). Devotee/Priest
     * self-service callers must check ownership themselves before calling this; this
     * method only enforces the status-transition rule (can't cancel what's already
     * Completed or Cancelled).
     */
    public function cancel(Booking $booking, string $cancelledByRole, ?int $cancelledByUserId, ?string $remarks = null): Booking
    {
        if (in_array($booking->booking_status, ['Completed', 'Cancelled'], true)) {
            throw new \RuntimeException("Booking #{$booking->booking_id} is already {$booking->booking_status} and cannot be cancelled.");
        }

        $previousStatus = $booking->booking_status;

        DB::beginTransaction();
        try {
            $booking->booking_status = 'Cancelled';
            $booking->save();

            BookingStatusLog::create([
                'booking_id' => $booking->booking_id,
                'status_from' => $previousStatus,
                'status_to' => 'Cancelled',
                'changed_by' => $cancelledByUserId,
                'remarks' => $remarks ?? "Cancelled by {$cancelledByRole}.",
            ]);

            $devoteeUserId = DB::table('devotees')->where('devotee_id', $booking->devotee_id)->value('user_id');
            if ($devoteeUserId) {
                NotificationService::notify($devoteeUserId, "Your pooja booking #{$booking->booking_id} has been cancelled.");
            }
            if ($booking->priest_id) {
                $priestUserId = DB::table('priests')->where('priest_id', $booking->priest_id)->value('user_id');
                if ($priestUserId) {
                    NotificationService::notify($priestUserId, "Pooja assignment #{$booking->booking_id} has been cancelled.");
                }
            }
            NotificationService::notifyAdmin("Pooja Booking #{$booking->booking_id} has been cancelled by {$cancelledByRole}.");

            AuditLogService::log("Pooja booking #{$booking->booking_id} cancelled by {$cancelledByRole}.", $cancelledByUserId);

            DB::commit();

            return $booking;
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Pending → Confirmed. $priestId (optional) assigns or changes the priest at the same
     * time; $how is recorded on the status log, e.g. "Confirmed verbally with X at the
     * counter". Emails the devotee the confirmation, as confirmAndNotify() does.
     */
    public function confirm(Booking $booking, ?string $priestId, ?int $userId, string $how): Booking
    {
        if ($booking->booking_status !== 'Pending') {
            throw new \RuntimeException("Booking #{$booking->booking_id} is already {$booking->booking_status}.");
        }

        if ($priestId && (string) $priestId !== (string) $booking->priest_id) {
            if (!PriestAvailabilityService::isPriestAvailable($priestId, $booking->pooja_id, $booking->booking_date, $booking->booking_time)) {
                throw new \RuntimeException('That priest is not free at this time.');
            }
            $booking->priest_id = $priestId;
        }

        DB::transaction(function () use ($booking, $userId, $how) {
            $booking->booking_status = 'Confirmed';
            $booking->save();

            BookingStatusLog::create([
                'booking_id' => $booking->booking_id,
                'status_from' => 'Pending',
                'status_to' => 'Confirmed',
                'changed_by' => $userId,
                'remarks' => $how,
            ]);

            AuditLogService::log("Pooja booking #{$booking->booking_id} confirmed: {$how}", $userId);
        });

        if ($booking->priest_id) {
            $priestUserId = DB::table('priests')->where('priest_id', $booking->priest_id)->value('user_id');
            if ($priestUserId) {
                NotificationService::notify($priestUserId, "Pooja booking #{$booking->booking_id} on {$booking->booking_date} is confirmed with you.");
            }
        }

        BookingNotificationService::sendConfirmation($booking->fresh());

        return $booking;
    }

    /**
     * Records payment of a booking taken at the counter or on a terminal. Only a confirmed
     * booking can be paid — the priest agrees first. Safe to call twice for the same
     * payment (an EFT approval can be seen by both the browser and the server poll).
     */
    public function markPaid(Booking $booking, string $method, ?string $reference, ?int $userId): Booking
    {
        if ($booking->payment_status === 'Paid') {
            return $booking;
        }
        if ($booking->booking_status !== 'Confirmed' && $booking->booking_status !== 'Completed') {
            throw new \RuntimeException("Booking #{$booking->booking_id} must be confirmed by the priest before it is paid.");
        }

        DB::transaction(function () use ($booking, $method, $reference, $userId) {
            $booking->payment_status = 'Paid';
            $booking->payment_method = $method;
            $booking->save();

            $payment = BookingPayment::where('booking_id', $booking->booking_id)->latest('id')->first();
            $values = [
                'payment_method' => $method,
                'amount' => $booking->total_amount,
                'status' => 'Paid',
            ];
            if ($reference) {
                $values['transaction_id'] = $reference;
            }
            if ($payment) {
                $payment->update($values);
            } else {
                BookingPayment::create($values + ['booking_id' => $booking->booking_id, 'transaction_id' => $reference ?: 'OFFLINE-' . strtoupper(uniqid())]);
            }

            BookingStatusLog::create([
                'booking_id' => $booking->booking_id,
                'status_from' => $booking->booking_status,
                'status_to' => $booking->booking_status,
                'changed_by' => $userId,
                'remarks' => "Paid {$booking->total_amount} by {$method}" . ($reference ? " ({$reference})" : '') . '.',
            ]);

            AuditLogService::log("Pooja booking #{$booking->booking_id} paid by {$method}.", $userId);
        });

        NotificationService::notifyAdmin("Payment completed for Pooja Booking #{$booking->booking_id}.");

        // The devotee's confirmation now shows it as paid — it doubles as their receipt.
        BookingNotificationService::sendConfirmation($booking->fresh());

        return $booking;
    }

    /**
     * Changes a booking that is still Pending (awaiting the priest): date, time, priest,
     * and notes for the priest. Confirmed bookings are changed from the main portal.
     */
    public function updatePending(Booking $booking, array $data, ?int $userId): Booking
    {
        if ($booking->booking_status !== 'Pending') {
            throw new \RuntimeException('Only bookings awaiting the priest can be changed at the counter. Ask the office to change a confirmed booking.');
        }

        $pooja = Pooja::where('pooja_id', $booking->pooja_id)->first();
        $date = $data['booking_date'] ?? $booking->booking_date;
        $time = $data['booking_time'] ?? $booking->booking_time;
        $moved = $date !== $booking->booking_date || substr((string) $time, 0, 5) !== substr((string) $booking->booking_time, 0, 5);
        $priestId = array_key_exists('priest_id', $data) ? ($data['priest_id'] ?: null) : $booking->priest_id;

        if ($moved) {
            $why = BookingSlots::whyNotBookable($date, substr((string) $time, 0, 5), $pooja, $priestId);
            if ($why !== null) {
                throw new \RuntimeException($why);
            }
        }
        if ($priestId && ($moved || (string) $priestId !== (string) $booking->priest_id)) {
            // The booking's own current slot would otherwise count against its own priest.
            $originalPriest = $booking->priest_id;
            DB::table('pooja_bookings')->where('booking_id', $booking->booking_id)->update(['priest_id' => null]);
            $free = PriestAvailabilityService::isPriestAvailable($priestId, $booking->pooja_id, $date, $time);
            DB::table('pooja_bookings')->where('booking_id', $booking->booking_id)->update(['priest_id' => $originalPriest]);
            if (!$free) {
                throw new \RuntimeException('That priest is not free at this time.');
            }
        }

        $changes = [];
        DB::transaction(function () use ($booking, $data, $date, $time, $priestId, $userId, &$changes) {
            if ($date !== $booking->booking_date || $time !== $booking->booking_time) {
                $changes[] = "moved to {$date} " . substr((string) $time, 0, 5);
            }
            if ((string) $priestId !== (string) $booking->priest_id) {
                $changes[] = $priestId ? "priest set to {$priestId}" : 'priest unassigned';
            }
            if (array_key_exists('participant_details', $data) && $data['participant_details'] !== $booking->participant_details) {
                $changes[] = 'notes updated';
                $booking->participant_details = $data['participant_details'];
            }
            $booking->booking_date = $date;
            $booking->booking_time = $time;
            $booking->priest_id = $priestId;
            $booking->save();

            if ($changes) {
                BookingStatusLog::create([
                    'booking_id' => $booking->booking_id,
                    'status_from' => 'Pending',
                    'status_to' => 'Pending',
                    'changed_by' => $userId,
                    'remarks' => 'Changed at the counter: ' . implode(', ', $changes) . '.',
                ]);
                AuditLogService::log("Pooja booking #{$booking->booking_id} changed at the counter: " . implode(', ', $changes) . '.', $userId);
            }
        });

        return $booking;
    }

    /**
     * Priest assignment is never mandatory — a booking is still created even when nobody
     * can be resolved (left unassigned, priest_id null; an admin can assign one later from
     * Manage Bookings' "Reassign Priest" action). Explicit priest_id wins (a priest booking
     * their own slot); otherwise the same preferred-vs-auto choice storeBooking() already
     * offers the devotee wizard. A specific choice that turns out to be unavailable falls
     * back to unassigned rather than blocking the whole booking, same as "no one available"
     * on auto-assign.
     */
    private function resolvePriest(array $data, $poojaId, $date, $time): ?string
    {
        if (!empty($data['priest_id'])) {
            return PriestAvailabilityService::isPriestAvailable($data['priest_id'], $poojaId, $date, $time)
                ? $data['priest_id']
                : null;
        }

        $priestOption = $data['priest_option'] ?? 'auto';

        if ($priestOption === 'preferred' && !empty($data['preferred_priest_id'])) {
            return PriestAvailabilityService::isPriestAvailable($data['preferred_priest_id'], $poojaId, $date, $time)
                ? $data['preferred_priest_id']
                : null;
        }

        return PriestAvailabilityService::autoAssignPriest($poojaId, $date, $time);
    }
}
