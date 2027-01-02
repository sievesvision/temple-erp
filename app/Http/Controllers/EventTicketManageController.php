<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\EventTicketBook;
use App\Models\EventTicketOrder;
use App\Models\EventTicketPass;
use App\Models\EventTicketPromoCode;
use App\Models\EventTicketQuestion;
use App\Models\EventTicketSession;
use App\Models\EventTicketSetting;
use App\Models\EventTicketSettlement;
use App\Models\EventTicketType;
use App\Models\EventTicketWaitlist;
use App\Models\EventTicketAttendee;
use App\Models\Setting;
use App\Services\AuditLogService;
use App\Services\EventTicketAccess;
use App\Services\EventTicketDesign;
use App\Services\EventTicketService;
use App\Services\EventTicketStripe;
use App\Services\StripeConfigService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use RuntimeException;

/**
 * The event's Tickets manager — dashboard, orders, attendees, ticket types, sessions,
 * promo codes, booking questions, paper books, waitlist, cash hand-over and settings.
 * Everything here reads and writes the event_ticket_* tables only.
 */
class EventTicketManageController extends Controller
{
    public static function resolveEvent($event): Event
    {
        $found = ctype_digit((string) $event) ? Event::find((int) $event) : Event::where('slug', (string) $event)->first();
        if (!$found) {
            abort(404, 'Event not found.');
        }

        return $found;
    }

    private function gate(Event $event, string $level): void
    {
        $user = Auth::user();
        $ok = match ($level) {
            'manage' => EventTicketAccess::canManage($event, $user),
            'coordinate' => EventTicketAccess::canCoordinate($event, $user),
            'sell' => EventTicketAccess::canSell($event, $user),
            default => EventTicketAccess::canView($event, $user),
        };
        if (!$ok) {
            abort(403, 'Unauthorized access.');
        }
    }

    private function back(Event $event, string $tab, string $message, string $kind = 'success')
    {
        return redirect()->to(route('admin.events.tickets', $event->slug ?? $event->event_id) . '?tab=' . $tab)->with($kind, $message);
    }

    public function show(Request $request, $event)
    {
        $event = self::resolveEvent($event);
        $this->gate($event, 'view');
        $user = Auth::user();

        // A pos-level counter user has no business in the manager; send them to the counter.
        if (!EventTicketAccess::canCoordinate($event, $user) && EventTicketAccess::canSell($event, $user)
            && session('active_role', $user->role) === 'Event Coordinator'
            && \App\Services\EventCoordinatorLevel::of($event->event_id, $user->id) === 'pos') {
            return redirect()->route('admin.events.tickets.counter', $event->slug ?? $event->event_id);
        }

        EventTicketService::expireHolds($event->event_id);

        $settings = EventTicketSetting::forEvent($event);
        $summary = EventTicketService::summary($event);
        $types = EventTicketType::where('event_id', $event->event_id)->with('session')->orderBy('sort_order')->orderBy('id')->get();
        $sessions = EventTicketSession::where('event_id', $event->event_id)->orderBy('sort_order')->orderBy('starts_at')->get();
        $promos = EventTicketPromoCode::where('event_id', $event->event_id)->orderBy('code')->get();
        $questions = EventTicketQuestion::where('event_id', $event->event_id)->orderBy('sort_order')->orderBy('id')->get();
        $orders = EventTicketOrder::where('event_id', $event->event_id)->with(['items', 'session', 'seller'])
            ->withCount(['passes'])->orderByDesc('id')->limit(2000)->get();
        $books = EventTicketBook::where('event_id', $event->event_id)->with('type')
            ->withCount(['passes as sold_count' => fn ($q) => $q->where('status', 'valid'),
                'passes as unsold_count' => fn ($q) => $q->where('status', 'unsold'),
                'passes as void_count' => fn ($q) => $q->where('status', 'void')])
            ->orderBy('id')->get();
        $waitlist = EventTicketWaitlist::where('event_id', $event->event_id)->with('type')->orderBy('id')->get();
        $settlements = EventTicketSettlement::where('event_id', $event->event_id)->with('performer')->orderByDesc('id')->get();
        $unsettledCash = EventTicketOrder::where('event_id', $event->event_id)->where('status', 'Paid')
            ->where('payment_method', 'Cash')->whereNull('settlement_id')->get();
        $attendees = EventTicketAttendee::where('event_id', $event->event_id)
            ->whereHas('pass', fn ($q) => $q->where('status', 'valid'))
            ->with(['pass.type', 'pass.order', 'pass.session'])->orderBy('pass_id')->orderBy('seat_no')->limit(5000)->get();

        $temple = Setting::templeBranding();
        $canManage = EventTicketAccess::canManage($event, $user);
        $canCoordinate = EventTicketAccess::canCoordinate($event, $user);
        $canSell = EventTicketAccess::canSell($event, $user);
        $tab = $request->query('tab', 'dashboard');
        $publicUrl = route('event-tickets.show', $event->slug);
        $stripeReady = EventTicketStripe::available($settings);

        return view('event-tickets.manage', compact(
            'event', 'settings', 'summary', 'types', 'sessions', 'promos', 'questions', 'orders', 'books', 'waitlist',
            'settlements', 'unsettledCash', 'attendees', 'temple', 'canManage', 'canCoordinate', 'canSell', 'tab', 'publicUrl', 'stripeReady'
        ));
    }

    // ------------------------------------------------------------------ settings

    public function saveSettings(Request $request, $event)
    {
        $event = self::resolveEvent($event);
        $this->gate($event, 'manage');

        $v = $request->validate([
            'enabled' => 'nullable|boolean',
            'online_sales' => 'nullable|boolean',
            'counter_sales' => 'nullable|boolean',
            'sales_open_at' => 'nullable|date',
            'sales_close_at' => 'nullable|date|after:sales_open_at',
            'capacity' => 'nullable|integer|min:1|max:1000000',
            'sold_out_action' => 'required|in:closed,waitlist',
            'max_per_order' => 'required|integer|min:1|max:500',
            'hold_minutes' => 'required|integer|min:30|max:1440',
            'fee_mode' => 'required|in:buyer,absorb',
            'fee_percent' => 'required|numeric|min:0|max:20',
            'fee_fixed' => 'required|numeric|min:0|max:50',
            'fee_label' => 'required|string|max:60',
            'attendee_names' => 'required|in:booking,each',
            'require_mobile' => 'nullable|boolean',
            'donation_addon' => 'nullable|boolean',
            'donation_addon_label' => 'nullable|string|max:120',
            'donation_link' => ['nullable', 'string', 'max:500', 'regex:#^(/(?!/)\S*|https://\S+)$#i'],
            'refund_policy' => 'nullable|string|max:3000',
            'terms' => 'nullable|string|max:6000',
            'confirmation_message' => 'nullable|string|max:3000',
            'ticket_note' => 'nullable|string|max:255',
            'ticket_color' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'counter_payment_methods' => 'nullable|array',
            'counter_payment_methods.*' => Rule::in(EventTicketSetting::COUNTER_METHODS),
            'reference_prefix' => 'nullable|alpha_num|max:8',
            'stripe_account' => ['nullable', 'string', Rule::in(array_keys(StripeConfigService::accounts()))],
        ]);

        foreach (['enabled', 'online_sales', 'counter_sales', 'require_mobile', 'donation_addon'] as $flag) {
            $v[$flag] = $request->boolean($flag);
        }
        $v['counter_payment_methods'] = array_values($v['counter_payment_methods'] ?? []) ?: null;
        $v['reference_prefix'] = isset($v['reference_prefix']) ? strtoupper($v['reference_prefix']) : null;
        if ($request->has('stripe_account')) {
            $v['stripe_account'] = ($v['stripe_account'] ?? null) === StripeConfigService::MAIN ? null : $v['stripe_account'];
        } else {
            unset($v['stripe_account']);
        }

        // Test mode lets sales run on sandbox keys on the live site, so only a system admin changes it.
        $existing = EventTicketSetting::where('event_id', $event->event_id)->first();
        $wasTest = (bool) ($existing?->stripe_test_mode);
        $v['stripe_test_mode'] = EventTicketAccess::activeRole(Auth::user()) === 'Admin' ? $request->boolean('stripe_test_mode') : $wasTest;

        EventTicketSetting::updateOrCreate(['event_id' => $event->event_id], $v);
        AuditLogService::log('Updated ticket settings for event #' . $event->event_id, null, $event->event_id);
        if ($v['stripe_test_mode'] !== $wasTest) {
            AuditLogService::log('Ticket payments test mode ' . ($v['stripe_test_mode'] ? 'on' : 'off') . ' for event #' . $event->event_id, null, $event->event_id);
        }

        // GST registration is organisation-wide, so only a system admin changes it.
        if (EventTicketAccess::activeRole(Auth::user()) === 'Admin') {
            $gst = $request->boolean('gst_registered');
            if ($gst !== (bool) \App\Models\Setting::get('gst_registered', false)) {
                \App\Models\Setting::set('gst_registered', $gst ? '1' : '0');
                AuditLogService::log('Ticket invoices: GST registered ' . ($gst ? 'on' : 'off'), null, $event->event_id);
            }
        }

        return $this->back($event, 'settings', 'Ticket settings saved.');
    }

    // ------------------------------------------------------------------ ticket design

    private function designRules(): array
    {
        $rules = [
            'template' => ['required', Rule::in(array_keys(EventTicketDesign::TEMPLATES))],
            'text_tone' => 'nullable|in:auto,light,dark',
            'title' => 'nullable|string|max:120',
            'subtitle' => 'nullable|string|max:160',
            'logo_mode' => 'nullable|in:temple,custom,none',
            'background_dim' => 'nullable|integer|min:0|max:85',
            'fine_print' => 'nullable|string|max:255',
            'ticket_note' => 'nullable|string|max:255',
            'ticket_color' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'counter_print' => ['nullable', Rule::in(array_keys(EventTicketDesign::PRINT_FORMATS))],
        ];
        foreach (array_keys(EventTicketDesign::SHOW_FIELDS) as $flag) {
            $rules[$flag] = 'nullable|boolean';
        }

        return $rules;
    }

    /** The design fields from a request, as stored (without pictures). */
    private function designInput(array $v, Request $request): array
    {
        $out = [];
        foreach (['template', 'text_tone', 'title', 'subtitle', 'logo_mode', 'fine_print', 'counter_print'] as $key) {
            if (array_key_exists($key, $v)) {
                $out[$key] = $v[$key] ?? '';
            }
        }
        if (array_key_exists('background_dim', $v)) {
            $out['background_dim'] = (int) $v['background_dim'];
        }
        foreach (array_keys(EventTicketDesign::SHOW_FIELDS) as $flag) {
            if ($request->has($flag)) {
                $out[$flag] = $request->boolean($flag);
            }
        }

        return $out;
    }

    public function saveDesign(Request $request, $event)
    {
        $event = self::resolveEvent($event);
        $this->gate($event, 'manage');
        $v = $request->validate($this->designRules() + [
            'logo' => 'nullable|image|mimes:png,jpg,jpeg,gif,webp|max:4096',
            'background' => 'nullable|image|mimes:png,jpg,jpeg,webp|max:8192',
            'remove_logo' => 'nullable|boolean',
            'remove_background' => 'nullable|boolean',
        ]);
        $settings = EventTicketSetting::forEvent($event);
        $old = is_array($settings->ticket_design) ? $settings->ticket_design : [];
        $design = array_merge(EventTicketDesign::defaults(), $old, $this->designInput($v, $request));
        $accent = $v['ticket_color'] ?? $settings->ticket_color ?? '#6B0F1A';

        if ($request->boolean('remove_logo')) {
            EventTicketDesign::deleteFile($event, $design['logo_path']);
            $design['logo_path'] = null;
        }
        if ($request->hasFile('logo')) {
            EventTicketDesign::deleteFile($event, $design['logo_path']);
            $design['logo_path'] = EventTicketDesign::saveLogo($event, $request->file('logo'));
            $design['logo_mode'] = 'custom';
        }
        if ($design['logo_mode'] === 'custom' && !$design['logo_path']) {
            $design['logo_mode'] = 'temple';
        }

        $redraw = false;
        if ($request->boolean('remove_background')) {
            EventTicketDesign::deleteFile($event, $design['background_path']);
            EventTicketDesign::deleteFile($event, $design['background_render']);
            $design['background_path'] = $design['background_render'] = null;
        }
        if ($request->hasFile('background')) {
            EventTicketDesign::deleteFile($event, $design['background_path']);
            $design['background_path'] = EventTicketDesign::saveBackground($event, $request->file('background'));
            $redraw = true;
        }
        if ($design['background_path']) {
            $redraw = $redraw || !$design['background_render'] || !is_file(public_path($design['background_render']))
                || (int) ($old['background_dim'] ?? -1) !== (int) $design['background_dim']
                || strcasecmp((string) $settings->ticket_color, (string) $accent) !== 0;
            if ($redraw) {
                EventTicketDesign::deleteFile($event, $design['background_render']);
                $design['background_render'] = EventTicketDesign::renderBackground($event, $design['background_path'], $accent, (int) $design['background_dim']);
            }
        }

        EventTicketSetting::updateOrCreate(['event_id' => $event->event_id], [
            'ticket_design' => $design,
            'ticket_color' => $v['ticket_color'] ?? $settings->ticket_color,
            'ticket_note' => array_key_exists('ticket_note', $v) ? $v['ticket_note'] : $settings->ticket_note,
        ]);
        AuditLogService::log('Updated the ticket design for event #' . $event->event_id, null, $event->event_id);

        return $this->back($event, 'design', 'Ticket design saved.');
    }

    /** A sample ticket in the design being edited (unsaved changes come in the query). */
    public function previewDesign(Request $request, $event)
    {
        $event = self::resolveEvent($event);
        $this->gate($event, 'manage');
        $settings = EventTicketSetting::forEvent($event);
        $v = validator($request->query(), array_map(fn ($r) => is_array($r) ? array_map(fn ($x) => $x === 'required' ? 'nullable' : $x, $r) : str_replace('required', 'nullable', $r), $this->designRules()))->valid();
        $overrides = $this->designInput($v, $request);
        if (isset($v['ticket_color'])) {
            $overrides['accent'] = $v['ticket_color'];
        }
        if (array_key_exists('ticket_note', $v)) {
            $overrides['note'] = (string) $v['ticket_note'];
        }
        $design = EventTicketDesign::for($settings, $event, $overrides);
        if ($design['background_path'] && ($bg = EventTicketDesign::previewBackground($design))) {
            $design = EventTicketDesign::for($settings, $event, $overrides + ['background_src' => $bg]);
        }
        $temple = Setting::templeBranding();
        $ticket = EventTicketDesign::sampleTicket($event, $settings);
        $medium = in_array($request->query('medium'), ['screen', 'thermal', 'pdf'], true) ? $request->query('medium') : 'screen';

        if ($medium === 'pdf') {
            return \Barryvdh\DomPDF\Facade\Pdf::loadView('event-tickets.design-preview-pdf', [
                'event' => $event, 'temple' => $temple, 'design' => $design, 'tickets' => [$ticket, array_merge($ticket, ['number' => $settings->prefix() . '-00043', 'name' => 'Second guest'])],
            ])->setPaper('a4', 'portrait')->stream('ticket-design-sample.pdf');
        }

        return view('event-tickets.design-preview', compact('event', 'temple', 'design', 'ticket', 'medium'));
    }

    // ------------------------------------------------------------------ ticket types

    private function typeRules(Event $event): array
    {
        return [
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:1000',
            'category' => 'nullable|string|max:100',
            'price' => 'required|numeric|min:0|max:100000',
            'early_bird_price' => 'nullable|numeric|min:0|max:100000',
            'early_bird_until' => 'nullable|date|required_with:early_bird_price',
            'seats_per_ticket' => 'required|integer|min:0|max:50',
            'seat_labels' => 'nullable|string|max:255',
            'quantity_limit' => 'nullable|integer|min:1|max:1000000',
            'min_per_order' => 'required|integer|min:1|max:100',
            'max_per_order' => 'nullable|integer|min:1|max:500',
            'sales_start_at' => 'nullable|date',
            'sales_end_at' => 'nullable|date',
            'channel' => 'required|in:both,online,counter',
            'hidden' => 'nullable|boolean',
            'color' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'status' => 'required|in:Active,Inactive',
            'sort_order' => 'nullable|integer|min:0|max:10000',
            'session_id' => ['nullable', 'integer', Rule::exists('event_ticket_sessions', 'id')->where('event_id', $event->event_id)],
        ];
    }

    public function storeType(Request $request, $event)
    {
        $event = self::resolveEvent($event);
        $this->gate($event, 'manage');
        $v = $request->validate($this->typeRules($event));
        $v['hidden'] = $request->boolean('hidden');
        $v['sort_order'] = $v['sort_order'] ?? 0;
        $v['event_id'] = $event->event_id;
        EventTicketType::create($v);
        AuditLogService::log("Added ticket type '{$v['name']}' ({$v['price']})", null, $event->event_id);

        return $this->back($event, 'types', 'Ticket type added.');
    }

    public function updateType(Request $request, $event, int $type)
    {
        $event = self::resolveEvent($event);
        $this->gate($event, 'manage');
        $row = EventTicketType::where('event_id', $event->event_id)->findOrFail($type);
        $v = $request->validate($this->typeRules($event));
        $v['hidden'] = $request->boolean('hidden');
        $v['sort_order'] = $v['sort_order'] ?? 0;
        $row->update($v);
        AuditLogService::log("Updated ticket type '{$row->name}'", null, $event->event_id);

        return $this->back($event, 'types', 'Ticket type updated.');
    }

    public function deleteType($event, int $type)
    {
        $event = self::resolveEvent($event);
        $this->gate($event, 'manage');
        $row = EventTicketType::where('event_id', $event->event_id)->findOrFail($type);
        $used = EventTicketPass::where('ticket_type_id', $row->id)->exists()
            || DB::table('event_ticket_order_items')->where('ticket_type_id', $row->id)->exists();
        if ($used) {
            $row->update(['status' => 'Inactive']);

            return $this->back($event, 'types', 'This ticket type has sales, so it was switched off instead of deleted.');
        }
        $row->delete();
        AuditLogService::log("Deleted ticket type '{$row->name}'", null, $event->event_id);

        return $this->back($event, 'types', 'Ticket type deleted.');
    }

    // ------------------------------------------------------------------ sessions

    public function storeSession(Request $request, $event)
    {
        $event = self::resolveEvent($event);
        $this->gate($event, 'manage');
        $v = $request->validate([
            'name' => 'required|string|max:255',
            'starts_at' => 'nullable|date',
            'ends_at' => 'nullable|date',
            'capacity' => 'nullable|integer|min:1|max:1000000',
            'status' => 'required|in:Active,Inactive',
            'sort_order' => 'nullable|integer|min:0',
        ]);
        $v['event_id'] = $event->event_id;
        $v['sort_order'] = $v['sort_order'] ?? 0;
        if ($request->filled('session_id')) {
            EventTicketSession::where('event_id', $event->event_id)->findOrFail((int) $request->input('session_id'))->update($v);
            $message = 'Session updated.';
        } else {
            EventTicketSession::create($v);
            $message = 'Session added.';
        }
        AuditLogService::log("Saved ticket session '{$v['name']}'", null, $event->event_id);

        return $this->back($event, 'sessions', $message);
    }

    public function deleteSession($event, int $session)
    {
        $event = self::resolveEvent($event);
        $this->gate($event, 'manage');
        $row = EventTicketSession::where('event_id', $event->event_id)->findOrFail($session);
        if (EventTicketPass::where('session_id', $row->id)->exists() || EventTicketOrder::where('session_id', $row->id)->exists()) {
            $row->update(['status' => 'Inactive']);

            return $this->back($event, 'sessions', 'This session has bookings, so it was switched off instead of deleted.');
        }
        $row->delete();

        return $this->back($event, 'sessions', 'Session deleted.');
    }

    // ------------------------------------------------------------------ promo codes

    public function storePromo(Request $request, $event)
    {
        $event = self::resolveEvent($event);
        $this->gate($event, 'manage');
        $v = $request->validate([
            'promo_id' => 'nullable|integer',
            'code' => 'required|string|max:40|regex:/^[A-Za-z0-9_-]+$/',
            'description' => 'nullable|string|max:255',
            'discount_type' => 'required|in:percent,amount,none',
            'discount_value' => 'nullable|numeric|min:0|max:100000',
            'applies_to' => 'nullable|array',
            'applies_to.*' => 'integer',
            'unlocks' => 'nullable|array',
            'unlocks.*' => 'integer',
            'max_uses' => 'nullable|integer|min:1',
            'valid_from' => 'nullable|date',
            'valid_until' => 'nullable|date',
            'status' => 'required|in:Active,Inactive',
        ]);
        if ($v['discount_type'] === 'percent' && (float) ($v['discount_value'] ?? 0) > 100) {
            return $this->back($event, 'promos', 'A percentage discount cannot be more than 100%.', 'error');
        }
        $typeIds = EventTicketType::where('event_id', $event->event_id)->pluck('id')->all();
        $data = [
            'event_id' => $event->event_id,
            'code' => EventTicketPromoCode::normalise($v['code']),
            'description' => $v['description'] ?? null,
            'discount_type' => $v['discount_type'],
            'discount_value' => $v['discount_type'] === 'none' ? 0 : (float) ($v['discount_value'] ?? 0),
            'applies_to' => array_values(array_intersect(array_map('intval', $v['applies_to'] ?? []), $typeIds)) ?: null,
            'unlocks' => array_values(array_intersect(array_map('intval', $v['unlocks'] ?? []), $typeIds)) ?: null,
            'max_uses' => $v['max_uses'] ?? null,
            'valid_from' => $v['valid_from'] ?? null,
            'valid_until' => $v['valid_until'] ?? null,
            'status' => $v['status'],
        ];
        $clash = EventTicketPromoCode::where('event_id', $event->event_id)->where('code', $data['code'])
            ->when(!empty($v['promo_id']), fn ($q) => $q->where('id', '!=', $v['promo_id']))->exists();
        if ($clash) {
            return $this->back($event, 'promos', 'That code already exists for this event.', 'error');
        }
        if (!empty($v['promo_id'])) {
            EventTicketPromoCode::where('event_id', $event->event_id)->findOrFail($v['promo_id'])->update($data);
        } else {
            EventTicketPromoCode::create($data);
        }
        AuditLogService::log("Saved ticket promo code {$data['code']}", null, $event->event_id);

        return $this->back($event, 'promos', 'Promo code saved.');
    }

    public function deletePromo($event, int $promo)
    {
        $event = self::resolveEvent($event);
        $this->gate($event, 'manage');
        $row = EventTicketPromoCode::where('event_id', $event->event_id)->findOrFail($promo);
        if (EventTicketOrder::where('promo_code_id', $row->id)->exists()) {
            $row->update(['status' => 'Inactive']);

            return $this->back($event, 'promos', 'This code has been used, so it was switched off instead of deleted.');
        }
        $row->delete();

        return $this->back($event, 'promos', 'Promo code deleted.');
    }

    // ------------------------------------------------------------------ questions

    public function storeQuestion(Request $request, $event)
    {
        $event = self::resolveEvent($event);
        $this->gate($event, 'manage');
        $v = $request->validate([
            'question_id' => 'nullable|integer',
            'label' => 'required|string|max:255',
            'field_type' => ['required', Rule::in(array_keys(EventTicketQuestion::TYPES))],
            'options' => 'nullable|string|max:3000|required_if:field_type,select',
            'required' => 'nullable|boolean',
            'applies_to' => 'required|in:booking,attendee',
            'status' => 'required|in:Active,Inactive',
            'sort_order' => 'nullable|integer|min:0',
        ]);
        $v['required'] = $request->boolean('required');
        $v['sort_order'] = $v['sort_order'] ?? 0;
        $v['event_id'] = $event->event_id;
        unset($v['question_id']);
        if ($request->filled('question_id')) {
            EventTicketQuestion::where('event_id', $event->event_id)->findOrFail((int) $request->input('question_id'))->update($v);
        } else {
            EventTicketQuestion::create($v);
        }

        return $this->back($event, 'questions', 'Question saved.');
    }

    public function deleteQuestion($event, int $question)
    {
        $event = self::resolveEvent($event);
        $this->gate($event, 'manage');
        EventTicketQuestion::where('event_id', $event->event_id)->findOrFail($question)->delete();

        return $this->back($event, 'questions', 'Question deleted. Answers already given stay on their bookings.');
    }

    // ------------------------------------------------------------------ orders

    public function showOrder($event, int $order)
    {
        $event = self::resolveEvent($event);
        $this->gate($event, 'view');
        $order = EventTicketOrder::where('event_id', $event->event_id)->with(['items', 'passes.attendees.checker', 'passes.type', 'session', 'seller', 'book'])->findOrFail($order);
        $settings = EventTicketSetting::forEvent($event);
        $questions = EventTicketQuestion::where('event_id', $event->event_id)->get()->keyBy('id');
        $temple = Setting::templeBranding();
        $canManage = EventTicketAccess::canManage($event, Auth::user());
        $canSell = EventTicketAccess::canSell($event, Auth::user());
        $viewUrl = route('event-tickets.view', ['reference' => $order->reference, 'token' => $order->access_token]);

        return view('event-tickets.order', compact('event', 'order', 'settings', 'questions', 'temple', 'canManage', 'canSell', 'viewUrl'));
    }

    public function resendOrder(Request $request, $event, int $order)
    {
        $event = self::resolveEvent($event);
        $this->gate($event, 'sell');
        $order = EventTicketOrder::where('event_id', $event->event_id)->findOrFail($order);
        $v = $request->validate(['email' => 'nullable|email|max:255']);
        if (!empty($v['email']) && $v['email'] !== $order->email) {
            $order->email = $v['email'];
            $order->save();
        }
        if ($order->status !== 'Paid') {
            return back()->with('error', 'Only paid bookings have tickets to send.');
        }
        if (!$order->email) {
            return back()->with('error', 'Add an email address first.');
        }
        EventTicketService::sendTickets($order);
        AuditLogService::log("Resent tickets for {$order->reference}", null, $event->event_id);

        return back()->with('success', 'Tickets sent to ' . $order->email . '.');
    }

    public function updateOrder(Request $request, $event, int $order)
    {
        $event = self::resolveEvent($event);
        $this->gate($event, 'coordinate');
        $order = EventTicketOrder::where('event_id', $event->event_id)->findOrFail($order);
        $v = $request->validate([
            'customer_name' => 'nullable|string|max:255',
            'email' => 'nullable|email|max:255',
            'mobile' => 'nullable|string|max:30',
            'notes' => 'nullable|string|max:3000',
            'attendee' => 'nullable|array',
            'attendee.*' => 'nullable|string|max:255',
        ]);
        $order->fill(collect($v)->only(['customer_name', 'email', 'mobile', 'notes'])->all());
        $order->save();
        $passIds = $order->passes()->pluck('id');
        foreach ((array) ($v['attendee'] ?? []) as $attendeeId => $name) {
            EventTicketAttendee::whereIn('pass_id', $passIds)->where('id', (int) $attendeeId)->update(['attendee_name' => $name, 'updated_at' => now()]);
        }
        AuditLogService::log("Updated booking details for {$order->reference}", null, $event->event_id);

        return back()->with('success', 'Booking updated. Use "Email tickets" to send the updated tickets.');
    }

    public function cancelOrder(Request $request, $event, int $order)
    {
        $event = self::resolveEvent($event);
        $this->gate($event, 'manage');
        $order = EventTicketOrder::where('event_id', $event->event_id)->findOrFail($order);
        $v = $request->validate([
            'refund_amount' => 'nullable|numeric|min:0',
            'refund_via' => 'required|in:none,stripe,manual',
            'note' => 'nullable|string|max:500',
        ]);
        if (!in_array($order->status, ['Paid', 'Held'], true)) {
            return back()->with('error', 'This booking is already ' . strtolower($order->status) . '.');
        }
        $amount = $v['refund_via'] === 'none' ? null : (float) ($v['refund_amount'] ?? $order->total_amount);
        if ($amount !== null && $amount > (float) $order->total_amount + 0.004) {
            return back()->with('error', 'The refund cannot be more than the amount paid.');
        }
        if ($v['refund_via'] === 'stripe') {
            [$ok, $message] = EventTicketStripe::refund($order, (float) $amount);
            if (!$ok) {
                return back()->with('error', $message);
            }
        }
        $note = trim(($v['refund_via'] === 'manual' ? 'Refunded outside the system. ' : '') . ($v['note'] ?? ''));
        EventTicketService::cancel($order, $amount, $note ?: null, Auth::id());

        return back()->with('success', $amount ? 'Booking refunded and its tickets cancelled.' : 'Booking cancelled and its tickets voided.');
    }

    public function checkStripe($event, int $order)
    {
        $event = self::resolveEvent($event);
        $this->gate($event, 'coordinate');
        $order = EventTicketOrder::where('event_id', $event->event_id)->findOrFail($order);
        if (!$order->stripe_session_id) {
            return back()->with('error', 'This booking has no online payment to check.');
        }
        $order = EventTicketStripe::reconcile($order->stripe_session_id) ?? $order;

        return back()->with('success', 'Stripe says: booking is ' . $order->status . '.');
    }

    public function storeComp(Request $request, $event)
    {
        $event = self::resolveEvent($event);
        $this->gate($event, 'manage');
        $v = $request->validate([
            'customer_name' => 'required|string|max:255',
            'email' => 'nullable|email|max:255',
            'mobile' => 'nullable|string|max:30',
            'session_id' => 'nullable|integer',
            'qty' => 'required|array',
            'qty.*' => 'nullable|integer|min:0|max:500',
            'notes' => 'nullable|string|max:1000',
        ]);
        try {
            $order = EventTicketService::createOrder($event, [
                'channel' => 'comp',
                'status' => 'Paid',
                'session_id' => $v['session_id'] ?? null,
                'cart' => array_filter(array_map('intval', $v['qty'])),
                'customer_name' => $v['customer_name'],
                'email' => $v['email'] ?? null,
                'mobile' => $v['mobile'] ?? null,
                'notes' => $v['notes'] ?? null,
                'sold_by' => Auth::id(),
            ]);
        } catch (RuntimeException $e) {
            return $this->back($event, 'orders', $e->getMessage(), 'error');
        }

        return redirect()->route('admin.events.tickets.order', [$event->slug ?? $event->event_id, $order->id])
            ->with('success', 'Complimentary tickets issued' . ($order->email ? ' and emailed.' : '.'));
    }

    // ------------------------------------------------------------------ books

    public function storeBooks(Request $request, $event)
    {
        $event = self::resolveEvent($event);
        $this->gate($event, 'manage');
        $v = $request->validate([
            'ticket_type_id' => ['required', 'integer', Rule::exists('event_ticket_types', 'id')->where('event_id', $event->event_id)],
            'session_id' => ['nullable', 'integer', Rule::exists('event_ticket_sessions', 'id')->where('event_id', $event->event_id)],
            'books' => 'required|integer|min:1|max:200',
            'per_book' => 'required|integer|min:1|max:200',
            'label' => 'nullable|string|max:40',
        ]);
        $type = EventTicketType::findOrFail($v['ticket_type_id']);
        $settings = EventTicketSetting::forEvent($event);
        $needed = $v['books'] * $v['per_book'] * $type->seats();
        $left = EventTicketService::seatsRemaining($event, $settings, isset($v['session_id']) ? EventTicketSession::find($v['session_id']) : null);
        if ($left !== null && $needed > $left) {
            return $this->back($event, 'books', "Those books need {$needed} seats but only {$left} are left.", 'error');
        }
        EventTicketService::createBooks($event, $type, $v['session_id'] ?? null, $v['books'], $v['per_book'], $v['label'] ?: 'Book', Auth::id());

        return $this->back($event, 'books', "{$v['books']} book(s) created. Print them, then issue each one to a volunteer.");
    }

    public function issueBook(Request $request, $event, int $book)
    {
        $event = self::resolveEvent($event);
        $this->gate($event, 'coordinate');
        $book = EventTicketBook::where('event_id', $event->event_id)->findOrFail($book);
        $v = $request->validate(['issued_to' => 'required|string|max:255', 'issued_to_mobile' => 'nullable|string|max:30']);
        if ($book->status === 'returned') {
            return $this->back($event, 'books', 'This book has already been returned.', 'error');
        }
        $book->update(['issued_to' => $v['issued_to'], 'issued_to_mobile' => $v['issued_to_mobile'] ?? null, 'issued_at' => now(), 'issued_by' => Auth::id(), 'status' => 'issued']);
        AuditLogService::log("Ticket book {$book->label} issued to {$v['issued_to']}", null, $event->event_id);

        return $this->back($event, 'books', "Book {$book->label} issued to {$v['issued_to']}.");
    }

    public function returnBook(Request $request, $event, int $book)
    {
        $event = self::resolveEvent($event);
        $this->gate($event, 'coordinate');
        $book = EventTicketBook::where('event_id', $event->event_id)->findOrFail($book);
        $v = $request->validate([
            'sold' => 'nullable|array',
            'sold.*' => 'integer',
            'cash_received' => 'required|numeric|min:0',
            'note' => 'nullable|string|max:500',
        ]);
        EventTicketService::returnBook($book, $v['sold'] ?? [], (float) $v['cash_received'], $v['note'] ?? null, Auth::id());
        $book = $book->fresh();
        $expected = EventTicketService::bookExpected($book);
        $diff = round((float) $book->cash_received - $expected, 2);
        $msg = "Book {$book->label} returned. Expected " . number_format($expected, 2) . ', received ' . number_format((float) $book->cash_received, 2)
            . (abs($diff) >= 0.01 ? ' (difference ' . number_format($diff, 2) . ').' : '.');

        return $this->back($event, 'books', $msg, abs($diff) >= 0.01 ? 'error' : 'success');
    }

    public function printBook($event, int $book)
    {
        $event = self::resolveEvent($event);
        $this->gate($event, 'coordinate');
        $book = EventTicketBook::where('event_id', $event->event_id)->with(['passes', 'type', 'session'])->findOrFail($book);
        $settings = EventTicketSetting::forEvent($event);
        $temple = Setting::templeBranding();

        return view('event-tickets.book-print', compact('event', 'book', 'settings', 'temple'));
    }

    // ------------------------------------------------------------------ waitlist

    public function waitlistAction(Request $request, $event, int $entry)
    {
        $event = self::resolveEvent($event);
        $this->gate($event, 'coordinate');
        $row = EventTicketWaitlist::where('event_id', $event->event_id)->findOrFail($entry);
        $v = $request->validate(['action' => 'required|in:offer,booked,removed,waiting']);
        if ($v['action'] === 'offer') {
            $url = route('event-tickets.show', $event->slug);
            $name = $row->name;
            $email = $row->email;
            $eventName = $event->event_name;
            dispatch(function () use ($email, $name, $eventName, $url) {
                try {
                    \Illuminate\Support\Facades\Mail::html(
                        '<p>Hi ' . e($name) . ',</p><p>Good news: tickets for <strong>' . e($eventName) . '</strong> are available again. '
                        . 'Places are limited and go to whoever books first.</p><p><a href="' . e($url) . '">Book your tickets</a></p>',
                        fn ($m) => $m->to($email)->subject('Tickets available - ' . $eventName)
                    );
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('Waitlist offer email failed: ' . $e->getMessage());
                }
            })->afterResponse();
            $row->update(['status' => 'offered', 'offered_at' => now()]);

            return $this->back($event, 'waitlist', "Offer emailed to {$row->email}.");
        }
        $row->update(['status' => $v['action']]);

        return $this->back($event, 'waitlist', 'Waitlist updated.');
    }

    // ------------------------------------------------------------------ cash hand-over

    public function settle(Request $request, $event)
    {
        $event = self::resolveEvent($event);
        $this->gate($event, 'coordinate');
        $v = $request->validate([
            'counted_cash' => 'required|numeric|min:0',
            'amount_banked' => 'nullable|numeric|min:0',
            'note' => 'nullable|string|max:1000',
        ]);
        DB::transaction(function () use ($event, $v) {
            $orders = EventTicketOrder::where('event_id', $event->event_id)->where('status', 'Paid')
                ->where('payment_method', 'Cash')->whereNull('settlement_id')->lockForUpdate()->get();
            $expected = round((float) $orders->sum('total_amount'), 2);
            $settlement = EventTicketSettlement::create([
                'event_id' => $event->event_id,
                'expected_cash' => $expected,
                'counted_cash' => $v['counted_cash'],
                'variance' => round((float) $v['counted_cash'] - $expected, 2),
                'amount_banked' => $v['amount_banked'] ?? 0,
                'note' => $v['note'] ?? null,
                'order_count' => $orders->count(),
                'performed_by' => Auth::id(),
            ]);
            EventTicketOrder::whereIn('id', $orders->pluck('id'))->update(['settlement_id' => $settlement->id]);
            AuditLogService::log("Ticket cash hand-over: expected {$expected}, counted {$v['counted_cash']}", null, $event->event_id);
        });

        return $this->back($event, 'cash', 'Cash hand-over recorded.');
    }

    // ------------------------------------------------------------------ export

    public function export(Request $request, $event)
    {
        $event = self::resolveEvent($event);
        $this->gate($event, 'view');
        $kind = $request->query('kind', 'attendees');
        $questions = EventTicketQuestion::where('event_id', $event->event_id)->orderBy('sort_order')->get();
        $filename = 'tickets-' . ($event->slug ?: $event->event_id) . '-' . $kind . '-' . now()->format('Ymd-His') . '.csv';

        return response()->streamDownload(function () use ($event, $kind, $questions) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            if ($kind === 'orders') {
                fputcsv($out, ['Reference', 'Date', 'Status', 'Channel', 'Name', 'Email', 'Mobile', 'Session', 'Tickets', 'Seats', 'Subtotal', 'Discount', 'Promo', 'Donation', 'Fee', 'Total', 'Refunded', 'Payment', 'Transaction', 'Sold by']);
                EventTicketOrder::where('event_id', $event->event_id)->with(['items', 'session', 'seller'])->orderBy('id')->chunk(500, function ($orders) use ($out) {
                    foreach ($orders as $o) {
                        fputcsv($out, [
                            $o->reference, $o->created_at?->format('Y-m-d H:i'), $o->status, $o->channelLabel(), $o->customer_name, $o->email, $o->mobile,
                            $o->session?->name, $o->items->map(fn ($i) => $i->quantity . ' x ' . $i->ticket_name)->implode('; '), $o->seatCount(),
                            $o->subtotal, $o->discount_amount, $o->promo_code, $o->donation_amount, $o->fee_amount, $o->total_amount, $o->refunded_amount,
                            $o->payment_method, $o->transaction_id, $o->seller?->name,
                        ]);
                    }
                });
            } else {
                $head = ['Ticket number', 'Seat', 'Attendee', 'Ticket type', 'Session', 'Booking', 'Booked by', 'Email', 'Mobile', 'Channel', 'Checked in'];
                foreach ($questions as $q) {
                    $head[] = $q->label;
                }
                fputcsv($out, $head);
                EventTicketAttendee::where('event_id', $event->event_id)->whereHas('pass', fn ($q) => $q->where('status', 'valid'))
                    ->with(['pass.type', 'pass.order', 'pass.session'])->orderBy('pass_id')->orderBy('seat_no')
                    ->chunk(500, function ($rows) use ($out, $questions) {
                        foreach ($rows as $a) {
                            $order = $a->pass->order;
                            $row = [
                                $a->pass->pass_number, $a->seat_label ?: $a->seat_no, $a->attendee_name, $a->pass->type?->name, $a->pass->session?->name,
                                $order?->reference, $order?->customer_name, $order?->email, $order?->mobile, $order?->channelLabel(),
                                $a->checked_in_at?->format('Y-m-d H:i'),
                            ];
                            foreach ($questions as $q) {
                                $row[] = $q->applies_to === 'attendee'
                                    ? (($a->answers ?? [])[$q->id] ?? '')
                                    : ((($order?->answers ?? [])['booking'] ?? [])[$q->id] ?? '');
                            }
                            fputcsv($out, $row);
                        }
                    });
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
