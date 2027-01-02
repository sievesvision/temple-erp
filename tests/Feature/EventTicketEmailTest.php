<?php

namespace Tests\Feature;

use App\Mail\EventTicketsMail;
use App\Models\Event;
use App\Models\EventTicketOrder;
use App\Models\EventTicketSetting;
use App\Models\EventTicketType;
use App\Models\Setting;
use App\Models\User;
use App\Services\EventTicketService;
use App\Services\EventTicketWallet;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;
use ZipArchive;

/**
 * The ticket confirmation email: tickets PDF with the organiser's terms, invoice / tax
 * invoice, add-to-calendar links, and Apple / Google Wallet passes (only when set up).
 */
class EventTicketEmailTest extends TestCase
{
    private Event $event;
    private EventTicketType $adult;
    private array $tmp = [];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();

        $id = DB::table('events')->insertGetId([
            'event_name' => 'Renovation Fundraiser', 'slug' => 'renovation-fundraiser',
            'event_date' => now()->addMonth()->toDateString(), 'start_time' => '17:00:00', 'end_time' => '22:00:00',
            'location' => 'Community Centre, 2 Main St, Hillcrest QLD 4118', 'status' => 'Upcoming',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->event = Event::find($id);
        EventTicketSetting::create([
            'event_id' => $id, 'enabled' => true, 'online_sales' => true, 'counter_sales' => true,
            'capacity' => 50, 'fee_mode' => 'absorb', 'fee_percent' => 0, 'fee_fixed' => 0,
            'max_per_order' => 20, 'hold_minutes' => 30,
            'terms' => 'Children must be accompanied by an adult.', 'refund_policy' => 'Refunds up to 7 days before the event.',
        ]);
        $this->adult = EventTicketType::create(['event_id' => $id, 'name' => 'Adult', 'price' => 55, 'seats_per_ticket' => 1, 'min_per_order' => 1, 'channel' => 'both', 'status' => 'Active']);
    }

    protected function tearDown(): void
    {
        foreach ($this->tmp as $f) {
            @unlink($f);
        }
        parent::tearDown();
    }

    private function order(int $qty = 2, array $extra = []): EventTicketOrder
    {
        return EventTicketService::createOrder($this->event, array_merge([
            'channel' => 'online', 'status' => 'Paid', 'payment_method' => 'Stripe',
            'cart' => [$this->adult->id => $qty], 'customer_name' => 'Test Buyer', 'email' => 'buyer@example.test',
        ], $extra));
    }

    private function keys(EventTicketOrder $o): array
    {
        return ['reference' => $o->reference, 'token' => $o->access_token];
    }

    public function test_email_has_booking_details_calendar_and_both_attachments(): void
    {
        $order = $this->order();
        $mail = new EventTicketsMail($order);
        $html = $mail->render();

        $this->assertStringContainsString('Booking confirmed', $html);
        $this->assertStringContainsString($order->reference, $html);
        $this->assertStringContainsString('calendar.google.com', $html);
        $this->assertStringContainsString('outlook.live.com', $html);
        $this->assertStringContainsString(route('event-tickets.calendar', $this->keys($order)), $html);
        $this->assertStringContainsString('Contact the organiser', $html);
        // No wallet keys on this machine: no wallet buttons.
        $this->assertStringNotContainsString('Apple Wallet', $html);
        $this->assertStringNotContainsString('Google Wallet', $html);

        $names = array_map(fn ($a) => $a->as, $mail->attachments());
        $this->assertSame(['Tickets-' . $order->reference . '.pdf', 'Invoice-' . $order->reference . '.pdf'], $names);
    }

    public function test_free_bookings_get_no_invoice(): void
    {
        $free = EventTicketType::create(['event_id' => $this->event->event_id, 'name' => 'Child', 'price' => 0, 'seats_per_ticket' => 1, 'min_per_order' => 1, 'channel' => 'both', 'status' => 'Active']);
        $order = EventTicketService::createOrder($this->event, ['channel' => 'online', 'status' => 'Paid', 'cart' => [$free->id => 1], 'customer_name' => 'Free Buyer', 'email' => 'free@example.test']);

        $this->assertCount(1, (new EventTicketsMail($order))->attachments());
        $this->get(route('event-tickets.invoice', $this->keys($order)))->assertNotFound();
    }

    public function test_invoice_without_and_with_gst(): void
    {
        $order = $this->order(2);
        $html = view('event-tickets.invoice-pdf', EventTicketsMail::viewData($order))->render();
        $this->assertStringContainsString('INVOICE', $html);
        $this->assertStringNotContainsString('TAX INVOICE', $html);
        $this->assertStringContainsString('not registered for GST', $html);
        $this->assertStringContainsString('$110.00', $html);

        Setting::set('gst_registered', '1');
        $html = view('event-tickets.invoice-pdf', EventTicketsMail::viewData($order->fresh()))->render();
        $this->assertStringContainsString('TAX INVOICE', $html);
        $this->assertStringContainsString('GST (10%)', $html);
        $this->assertStringContainsString('$10.00', $html);  // 110 / 11
        $this->assertSame('Tax-invoice-' . $order->reference . '.pdf', EventTicketsMail::invoiceFilename($order));

        $res = $this->get(route('event-tickets.invoice', $this->keys($order)));
        $res->assertOk();
        $this->assertSame('application/pdf', $res->headers->get('Content-Type'));
    }

    public function test_only_a_system_admin_changes_gst_registration(): void
    {
        $coord = User::factory()->create(['role' => 'Event Coordinator', 'mobile' => '0400000011']);
        DB::table('event_coordinators')->insert(['user_id' => $coord->id, 'event_id' => $this->event->event_id, 'level' => 'admin', 'created_at' => now(), 'updated_at' => now()]);
        $form = ['sold_out_action' => 'closed', 'max_per_order' => 20, 'hold_minutes' => 30, 'fee_mode' => 'absorb', 'fee_percent' => 0, 'fee_fixed' => 0, 'fee_label' => 'Booking fee', 'attendee_names' => 'booking', 'gst_registered' => '1'];

        $this->actingAs($coord)->withSession(['active_role' => 'Event Coordinator'])->post(route('admin.events.tickets.settings', $this->event->slug), $form)->assertRedirect();
        $this->assertFalse(EventTicketsMail::gstRegistered());

        $admin = User::factory()->create(['role' => 'Admin', 'mobile' => '0400000012']);
        $this->actingAs($admin)->withSession(['active_role' => 'Admin'])->post(route('admin.events.tickets.settings', $this->event->slug), $form)->assertRedirect();
        $this->assertTrue(EventTicketsMail::gstRegistered());
    }

    public function test_tickets_pdf_ends_with_the_organiser_terms(): void
    {
        $order = $this->order(1);
        $html = view('event-tickets.pdf', EventTicketsMail::viewData($order))->render();
        $this->assertStringContainsString('Organiser terms and conditions', $html);
        $this->assertStringContainsString('Children must be accompanied by an adult.', $html);
        $this->assertStringContainsString('Refunds up to 7 days before the event.', $html);
        $this->assertStringContainsString($order->reference, $html);
    }

    public function test_calendar_file(): void
    {
        $order = $this->order(1);
        $res = $this->get(route('event-tickets.calendar', $this->keys($order)));
        $res->assertOk();
        $this->assertStringStartsWith('text/calendar', $res->headers->get('Content-Type'));
        $ics = $res->getContent();
        $this->assertStringContainsString('BEGIN:VEVENT', $ics);
        // 5 PM Brisbane (UTC+10) = 07:00 UTC.
        $this->assertStringContainsString('DTSTART:' . now()->addMonth()->format('Ymd') . 'T070000Z', $ics);
        $this->assertStringContainsString('SUMMARY:Renovation Fundraiser', $ics);

        $this->get(route('event-tickets.calendar', ['reference' => $order->reference, 'token' => 'wrong']))->assertNotFound();
    }

    public function test_wallet_links_are_hidden_until_set_up(): void
    {
        $order = $this->order(1);
        $this->get(route('event-tickets.wallet.apple', $this->keys($order)))->assertNotFound();
        $this->get(route('event-tickets.wallet.google', $this->keys($order)))->assertNotFound();
        $this->get(route('event-tickets.view', $this->keys($order)))->assertOk()->assertDontSee('Apple Wallet')->assertSee('Add to calendar');
    }

    /** openssl key options; on Windows PHP needs an openssl.cnf to create keys. */
    private function ssl(): array
    {
        $args = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
        if (!getenv('OPENSSL_CONF')) {
            foreach ([PHP_BINARY ? dirname(PHP_BINARY) . '/extras/ssl/openssl.cnf' : null, 'C:/xampp/php/extras/ssl/openssl.cnf', '/etc/ssl/openssl.cnf', '/usr/lib/ssl/openssl.cnf'] as $cnf) {
                if ($cnf && is_file($cnf)) {
                    $args['config'] = $cnf;
                    break;
                }
            }
        }
        if (!@openssl_pkey_new($args)) {
            $this->markTestSkipped('openssl cannot create keys here.');
        }

        return $args;
    }

    /** A throwaway self-signed certificate stands in for the Apple pass certificate. */
    private function fakeAppleWallet(): void
    {
        $ssl = $this->ssl();
        $key = openssl_pkey_new($ssl);
        $cert = openssl_csr_sign(openssl_csr_new(['commonName' => 'Pass Type ID: pass.test.tickets'], $key, $ssl), null, $key, 30, $ssl);
        $p12 = $this->tmp[] = tempnam(sys_get_temp_dir(), 'p12');
        $pem = $this->tmp[] = tempnam(sys_get_temp_dir(), 'pem');
        openssl_pkcs12_export_to_file($cert, $p12, $key, 'secret');
        openssl_x509_export_to_file($cert, $pem);
        config(['services.apple_wallet' => ['pass_type_id' => 'pass.test.tickets', 'team_id' => 'ABCDE12345', 'certificate' => $p12, 'certificate_password' => 'secret', 'wwdr' => $pem]]);
    }

    public function test_apple_wallet_passes(): void
    {
        $this->fakeAppleWallet();
        $this->assertTrue(EventTicketWallet::appleReady());

        $one = $this->order(1);
        $res = $this->get(route('event-tickets.wallet.apple', $this->keys($one)));
        $res->assertOk();
        $this->assertSame('application/vnd.apple.pkpass', $res->headers->get('Content-Type'));
        $file = $this->tmp[] = tempnam(sys_get_temp_dir(), 'pk');
        file_put_contents($file, $res->getContent());
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($file) === true);
        foreach (['pass.json', 'manifest.json', 'signature', 'icon.png', 'icon@2x.png'] as $name) {
            $this->assertNotFalse($zip->locateName($name), "$name missing");
        }
        $pass = json_decode($zip->getFromName('pass.json'), true);
        $manifest = json_decode($zip->getFromName('manifest.json'), true);
        $this->assertSame(sha1($zip->getFromName('pass.json')), $manifest['pass.json']);
        $this->assertNotEmpty($zip->getFromName('signature'));
        $zip->close();
        $attendee = $one->passes->first()->attendees->first();
        $this->assertSame($attendee->token, $pass['barcodes'][0]['message']);
        $this->assertSame('Renovation Fundraiser', $pass['eventTicket']['primaryFields'][0]['value']);

        // Several tickets come as one .pkpasses bundle, one pass per QR code.
        $three = $this->order(3);
        $res = $this->get(route('event-tickets.wallet.apple', $this->keys($three)));
        $this->assertSame('application/vnd.apple.pkpasses', $res->headers->get('Content-Type'));
        file_put_contents($file, $res->getContent());
        $zip->open($file);
        $this->assertSame(3, $zip->numFiles);
        $zip->close();

        // The email now offers the button.
        $this->assertStringContainsString('Apple Wallet', (new EventTicketsMail($three))->render());
    }

    public function test_google_wallet_link(): void
    {
        $ssl = $this->ssl();
        $key = openssl_pkey_new($ssl);
        openssl_pkey_export($key, $pem, null, $ssl);
        $sa = $this->tmp[] = tempnam(sys_get_temp_dir(), 'sa');
        file_put_contents($sa, json_encode(['client_email' => 'wallet@test.iam.gserviceaccount.com', 'private_key' => $pem]));
        config(['services.google_wallet' => ['issuer_id' => '3388000000012345678', 'service_account' => $sa]]);

        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'tok', 'expires_in' => 3600]),
            'walletobjects.googleapis.com/walletobjects/v1/eventTicketClass/*' => Http::response(['error' => 'not found'], 404),
            'walletobjects.googleapis.com/walletobjects/v1/eventTicketClass' => Http::response(['id' => 'x']),
            'walletobjects.googleapis.com/walletobjects/v1/eventTicketObject' => Http::response(['id' => 'y']),
        ]);

        $order = $this->order(2);
        $res = $this->get(route('event-tickets.wallet.google', $this->keys($order)));
        $res->assertRedirect();
        $this->assertStringStartsWith('https://pay.google.com/gp/v/save/', $res->headers->get('Location'));

        $jwt = explode('.', substr($res->headers->get('Location'), strlen('https://pay.google.com/gp/v/save/')));
        $claims = json_decode(base64_decode(strtr($jwt[1], '-_', '+/')), true);
        $this->assertSame('savetowallet', $claims['typ']);
        $this->assertCount(2, $claims['payload']['eventTicketObjects']);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/eventTicketObject') && $r['barcode']['type'] === 'QR_CODE');
    }
}
