<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\EventTicketOrder;
use App\Models\EventTicketQuestion;
use App\Models\EventTicketSession;
use App\Models\EventTicketSetting;
use App\Models\EventTicketWaitlist;
use App\Models\Setting;
use App\Services\EventTicketService;
use App\Services\EventTicketStripe;
use App\Services\StripeConfigService;
use App\Services\RecaptchaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/** The public side: buy tickets online, pay with Stripe, view/download tickets, waitlist. */
class EventTicketPublicController extends Controller
{
    private function event(string $slug): Event
    {
        $event = Event::where('slug', $slug)->first();
        if (!$event) {
            abort(404);
        }

        return $event;
    }

    public function show(Request $request, string $slug)
    {
        $event = $this->event($slug);
        $settings = EventTicketSetting::forEvent($event);
        // Never a 404 for a real event: before sales start the page says tickets open soon,
        // and once sales are over it says they have closed.
        EventTicketService::expireHolds($event->event_id);

        $temple = Setting::templeBranding();
        $eventTheme = $event->themeColors($temple);
        $sessions = EventTicketService::sessions($event);
        $selling = EventTicketService::isSelling($event, 'online', $settings);
        $promo = $request->query('code') ? EventTicketService::findPromo($event, $request->query('code')) : null;
        $offers = [];
        foreach ($sessions->isEmpty() ? [null] : $sessions->all() as $session) {
            $offers[$session?->id ?? 0] = EventTicketService::offer($event, 'online', $session, $promo)->map(fn ($o) => [
                'id' => $o['type']->id,
                'name' => $o['type']->name,
                'description' => $o['type']->description,
                'category' => $o['type']->category,
                'price' => $o['price'],
                'full_price' => (float) $o['type']->price,
                'early_bird' => $o['early_bird'],
                'early_bird_until' => $o['type']->early_bird_until?->format('j M Y'),
                'seats' => $o['type']->seats(),
                'seat_labels' => $o['type']->seatLabelList(),
                'remaining' => $o['remaining'],
                'min' => max(1, (int) $o['type']->min_per_order),
                'max' => $o['type']->max_per_order,
                'hidden' => (bool) $o['type']->hidden,
            ])->values();
        }
        $soldOut = collect($offers)->every(fn ($list) => $list->isNotEmpty() && $list->every(fn ($o) => $o['remaining'] === 0));
        $questions = EventTicketQuestion::where('event_id', $event->event_id)->active()->orderBy('sort_order')->get();
        $stripeReady = EventTicketStripe::available($settings);
        $salesStatus = $selling ? 'open' : EventTicketService::closedStatus($event, $settings);
        $testMode = $selling && (bool) $settings->stripe_test_mode;

        return view('event-tickets.public', compact('event', 'settings', 'temple', 'eventTheme', 'sessions', 'selling', 'offers', 'soldOut', 'questions', 'stripeReady', 'promo', 'salesStatus', 'testMode'));
    }

    /** Live price check for the buy page (AJAX). */
    public function quote(Request $request, string $slug)
    {
        $event = $this->event($slug);
        $p = $this->cartFromRequest($request, $event);
        try {
            $q = EventTicketService::quote($event, $p['cart'], 'online', $p['session'], $p['promo_code'], $p['donation']);
        } catch (RuntimeException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()]);
        }

        return response()->json([
            'ok' => true,
            'subtotal' => $q['subtotal'], 'discount' => $q['discount'], 'donation' => $q['donation'],
            'fee' => $q['fee'], 'total' => $q['total'], 'seats' => $q['seats'], 'tickets' => $q['tickets'],
            'promo' => $q['promo']?->code,
            'unlocks' => $q['promo'] ? array_values((array) $q['promo']->unlocks) : [],
        ]);
    }

    private function cartFromRequest(Request $request, Event $event): array
    {
        $cart = [];
        foreach ((array) $request->input('qty', []) as $typeId => $qty) {
            if ((int) $qty > 0) {
                $cart[(int) $typeId] = min(500, (int) $qty);
            }
        }
        $session = $request->filled('session_id')
            ? EventTicketSession::where('event_id', $event->event_id)->active()->find((int) $request->input('session_id'))
            : null;

        return [
            'cart' => $cart,
            'session' => $session,
            'promo_code' => $request->input('promo_code'),
            'donation' => max(0, min(100000, (float) $request->input('donation', 0))),
        ];
    }

    public function checkout(Request $request, string $slug)
    {
        $event = $this->event($slug);
        $settings = EventTicketSetting::forEvent($event);
        if (!EventTicketService::isSelling($event, 'online', $settings)) {
            return back()->with('error', 'Online ticket sales are closed.')->withInput();
        }
        // Simple bot trap: a hidden field people never see or fill in.
        if (trim((string) $request->input('website', '')) !== '') {
            return back()->with('error', 'Something went wrong. Please try again.');
        }
        if (!RecaptchaService::verify($request->input('g-recaptcha-response'), $request->ip())) {
            return back()->withErrors(['g-recaptcha-response' => 'Please complete the reCAPTCHA verification.'])->withInput();
        }

        $v = $request->validate([
            'customer_name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'mobile' => ($settings->require_mobile ? 'required' : 'nullable') . '|string|max:30',
            'session_id' => 'nullable|integer',
            'qty' => 'required|array',
            'promo_code' => 'nullable|string|max:40',
            'donation' => 'nullable|numeric|min:0|max:100000',
            'answers' => 'nullable|array',
            'attendees' => 'nullable|array',
            'accept_terms' => ($settings->terms ? 'accepted' : 'nullable'),
        ]);

        $sessions = EventTicketService::sessions($event);
        $p = $this->cartFromRequest($request, $event);
        if ($sessions->isNotEmpty() && !$p['session']) {
            return back()->with('error', 'Please choose a session.')->withInput();
        }

        try {
            $quote = EventTicketService::quote($event, $p['cart'], 'online', $p['session'], $p['promo_code'], $p['donation']);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }

        $bookingAnswers = array_map(fn ($a) => is_string($a) ? mb_substr(trim($a), 0, 1000) : '', (array) ($v['answers'] ?? []));
        $attendees = [];
        foreach (array_values((array) ($v['attendees'] ?? [])) as $a) {
            $attendees[] = [
                'name' => mb_substr(trim((string) ($a['name'] ?? '')), 0, 255),
                'answers' => array_map(fn ($x) => is_string($x) ? mb_substr(trim($x), 0, 1000) : '', (array) ($a['answers'] ?? [])),
            ];
        }
        $errors = EventTicketService::answerErrors($event, $bookingAnswers, $attendees, $quote['seats'], $settings->attendee_names === 'each');
        if ($errors) {
            return back()->with('error', implode(' ', array_slice($errors, 0, 3)))->withInput();
        }

        if ($quote['total'] > 0 && !EventTicketStripe::available($settings)) {
            return back()->with('error', 'Online payment is not available right now. Please buy at the counter.')->withInput();
        }

        try {
            $order = EventTicketService::createOrder($event, [
                'channel' => 'online',
                'status' => $quote['total'] > 0 ? 'Held' : 'Paid',
                'payment_method' => $quote['total'] > 0 ? 'Stripe' : 'Free',
                'session_id' => $p['session']?->id,
                'cart' => $p['cart'],
                'promo_code' => $p['promo_code'],
                'donation' => $p['donation'],
                'customer_name' => trim($v['customer_name']),
                'email' => trim($v['email']),
                'mobile' => $v['mobile'] ?? null,
                'answers' => ['booking' => $bookingAnswers, 'attendees' => $attendees],
            ]);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }

        if ($order->status === 'Paid') {
            return redirect()->route('event-tickets.view', ['reference' => $order->reference, 'token' => $order->access_token])->with('success', 'Your tickets are booked and on their way to your email.');
        }

        try {
            return redirect()->away(EventTicketStripe::startCheckout($order));
        } catch (\Throwable $e) {
            Log::error('Stripe ticket checkout failed: ' . $e->getMessage());
            EventTicketService::cancel($order, null, 'Online payment could not be started', null);

            return back()->with('error', 'We could not start the online payment. Please try again in a moment.')->withInput();
        }
    }

    public function stripeSuccess(Request $request)
    {
        $sessionId = (string) $request->query('session_id', '');
        $order = $sessionId !== '' ? EventTicketStripe::reconcile($sessionId) : null;
        if (!$order) {
            abort(404);
        }
        $message = $order->status === 'Paid'
            ? 'Payment received. Your tickets are below and have been emailed to you.'
            : 'We are confirming your payment. This page will show your tickets once it is confirmed.';

        return redirect()->route('event-tickets.view', ['reference' => $order->reference, 'token' => $order->access_token])->with('success', $message);
    }

    /**
     * Webhook for an extra Stripe account (not the main one, which uses /stripe/webhook).
     * Signed with that account's own webhook secret. Without a secret the payload is never
     * trusted: the ticket module asks Stripe for the session instead.
     */
    public function stripeAccountWebhook(Request $request, string $account)
    {
        if ($account === StripeConfigService::MAIN || StripeConfigService::normalizeAccount($account) !== $account) {
            abort(404);
        }
        // One address serves both the live and the test (sandbox) webhook of the account:
        // the event is trusted in whichever mode's signing secret it verifies against.
        $modes = array_values(array_unique([StripeConfigService::mode(), 'test', 'live']));
        $modes = array_values(array_filter($modes, fn ($m) => StripeConfigService::resolveMode($m) === $m && StripeConfigService::secretFor($account, $m)));
        if (!$modes) {
            return response('Account not configured', 503);
        }
        $payload = $request->getContent();
        $event = null;
        $mode = null;
        $error = null;
        foreach ($modes as $m) {
            $secret = StripeConfigService::webhookSecretFor($account, $m);
            if (!$secret) {
                continue;
            }
            try {
                $event = \Stripe\Webhook::constructEvent($payload, (string) $request->header('Stripe-Signature'), $secret);
                $mode = $m;
                break;
            } catch (\Stripe\Exception\SignatureVerificationException|\UnexpectedValueException $e) {
                $error = $e->getMessage();
            }
        }
        if (!$event) {
            if ($error !== null) {
                Log::warning("Stripe webhook ({$account}) signature verification failed: " . $error);

                return response('Invalid signature', 400);
            }
            // No signing secret set for any mode: the payload is never trusted as-is (the
            // ticket module asks Stripe for the session instead).
            $event = json_decode($payload);
            $mode = isset($event->livemode) && $event->livemode === false ? 'test' : StripeConfigService::mode();
        }
        $object = $event->data->object ?? null;
        $metadata = is_object($object) ? ($object->metadata ?? null) : null;
        $flow = is_object($metadata) ? ($metadata->flow ?? null) : (is_array($metadata) ? ($metadata['flow'] ?? null) : null);
        if ($flow === EventTicketStripe::FLOW && !empty($object->id)) {
            EventTicketStripe::handleWebhook((string) ($event->type ?? ''), $object, $account, $mode);
        }

        return response('OK', 200);
    }

    public function stripeCancel(string $reference, string $token)
    {
        $order = EventTicketOrder::where('reference', $reference)->firstOrFail();
        if (!hash_equals($order->access_token, $token)) {
            abort(404);
        }
        if ($order->status === 'Held') {
            EventTicketService::cancel($order, null, 'Buyer left the payment page', null);
        }

        return redirect()->route('event-tickets.show', $order->event->slug)->with('error', 'Payment cancelled — no money was taken and your seats were released.');
    }

    private function orderFor(string $reference, string $token): EventTicketOrder
    {
        $order = EventTicketOrder::where('reference', $reference)->with(['items', 'passes.attendees', 'passes.type', 'event', 'session'])->first();
        if (!$order || !hash_equals($order->access_token, $token)) {
            abort(404);
        }

        return $order;
    }

    public function view(string $reference, string $token)
    {
        $order = $this->orderFor($reference, $token);
        if ($order->status === 'Held' && $order->stripe_session_id) {
            $order = EventTicketStripe::reconcile($order->stripe_session_id)?->load(['items', 'passes.attendees', 'passes.type', 'event', 'session']) ?? $order;
        }
        $event = $order->event;
        $settings = EventTicketSetting::forEvent($event);
        $temple = Setting::templeBranding();
        $eventTheme = $event->themeColors($temple);

        return view('event-tickets.view', compact('order', 'event', 'settings', 'temple', 'eventTheme', 'token'));
    }

    public function pdf(string $reference, string $token)
    {
        $order = $this->orderFor($reference, $token);
        if ($order->status !== 'Paid') {
            abort(404);
        }

        return \App\Mail\EventTicketsMail::pdf($order)->download('Tickets-' . $order->reference . '.pdf');
    }

    /** The booking's invoice (tax invoice when the temple is registered for GST). */
    public function invoice(string $reference, string $token)
    {
        $order = $this->orderFor($reference, $token);
        if ($order->status !== 'Paid' || (float) $order->total_amount <= 0) {
            abort(404);
        }

        return \App\Mail\EventTicketsMail::invoicePdf($order)->download(\App\Mail\EventTicketsMail::invoiceFilename($order));
    }

    /** An .ics file so Apple Calendar (or any calendar app) can add the event. */
    public function calendar(string $reference, string $token)
    {
        $order = $this->orderFor($reference, $token);
        $ics = \App\Services\EventTicketCalendar::ics($order);
        if ($ics === null) {
            abort(404);
        }

        return response($ics, 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="' . $order->reference . '.ics"',
        ]);
    }

    public function appleWallet(string $reference, string $token)
    {
        $order = $this->orderFor($reference, $token);
        if (!\App\Services\EventTicketWallet::appleReady() || !\App\Services\EventTicketWallet::eligible($order)) {
            abort(404);
        }
        try {
            [$bytes, $mime, $name] = \App\Services\EventTicketWallet::applePasses($order);
        } catch (\Throwable $e) {
            report($e);

            return redirect()->route('event-tickets.view', ['reference' => $reference, 'token' => $token])
                ->with('error', 'Apple Wallet is not available right now. Please use the PDF or this page at the door.');
        }

        return response($bytes, 200, ['Content-Type' => $mime, 'Content-Disposition' => 'attachment; filename="' . $name . '"']);
    }

    public function googleWallet(string $reference, string $token)
    {
        $order = $this->orderFor($reference, $token);
        if (!\App\Services\EventTicketWallet::googleReady() || !\App\Services\EventTicketWallet::eligible($order)) {
            abort(404);
        }
        try {
            return redirect()->away(\App\Services\EventTicketWallet::googleSaveUrl($order));
        } catch (\Throwable $e) {
            report($e);

            return redirect()->route('event-tickets.view', ['reference' => $reference, 'token' => $token])
                ->with('error', 'Google Wallet is not available right now. Please use the PDF or this page at the door.');
        }
    }

    public function find(Request $request, string $slug)
    {
        $event = $this->event($slug);
        $temple = Setting::templeBranding();
        $eventTheme = $event->themeColors($temple);
        $sent = false;
        if ($request->isMethod('post')) {
            $v = $request->validate(['email' => 'required|email|max:255', 'reference' => 'nullable|string|max:30']);
            $orders = EventTicketOrder::where('event_id', $event->event_id)->where('status', 'Paid')
                ->whereRaw('LOWER(email) = ?', [strtolower(trim($v['email']))])
                ->when(!empty($v['reference']), fn ($q) => $q->where('reference', strtoupper(trim($v['reference']))))
                ->limit(10)->get();
            foreach ($orders as $order) {
                EventTicketService::sendTickets($order);
            }
            // Same answer whether or not anything matched, so this can't be used to probe emails.
            $sent = true;
        }

        return view('event-tickets.find', compact('event', 'temple', 'eventTheme', 'sent'));
    }

    public function joinWaitlist(Request $request, string $slug)
    {
        $event = $this->event($slug);
        $settings = EventTicketSetting::forEvent($event);
        if (!$settings->enabled || $settings->sold_out_action !== 'waitlist') {
            abort(404);
        }
        if (trim((string) $request->input('website', '')) !== '') {
            return back();
        }
        $v = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'mobile' => 'nullable|string|max:30',
            'quantity' => 'required|integer|min:1|max:50',
            'session_id' => 'nullable|integer',
        ]);
        $exists = EventTicketWaitlist::where('event_id', $event->event_id)->whereRaw('LOWER(email) = ?', [strtolower($v['email'])])
            ->where('status', 'waiting')->exists();
        if (!$exists) {
            EventTicketWaitlist::create([
                'event_id' => $event->event_id,
                'session_id' => EventTicketSession::where('event_id', $event->event_id)->find($v['session_id'] ?? 0)?->id,
                'name' => $v['name'],
                'email' => $v['email'],
                'mobile' => $v['mobile'] ?? null,
                'quantity' => $v['quantity'],
            ]);
        }

        return back()->with('success', 'You are on the waitlist. We will email you if tickets become available.');
    }
}
