<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Services\DonationReceiptService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** A donation email that fails to send is logged (it used to be swallowed silently). */
class DonationEmailFailureLoggedTest extends TestCase
{
    public function test_a_failed_receipt_email_is_logged_and_does_not_throw(): void
    {
        Setting::set('system_mode', 'Live Mode');
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP down'));
        Log::spy();

        DonationReceiptService::send([
            'donor_name' => 'Test Donor', 'donor_email' => 'donor@example.com', 'amount' => 51,
            'payment_method' => 'Cash', 'donation_date' => now()->toDateString(), 'receipt_number' => 'G-000001',
        ], false);
        app()->terminate(); // runs the after-response send

        Log::shouldHaveReceived('warning')->withArgs(fn ($msg) => str_contains($msg, 'Donation email failed') && str_contains($msg, 'SMTP down'))->once();
    }
}
