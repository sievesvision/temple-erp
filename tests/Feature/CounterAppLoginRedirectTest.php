<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

/** Inside the SSVK Counter app, logout and session time-outs land on the counter PIN login. */
class CounterAppLoginRedirectTest extends TestCase
{
    private const APP_UA = 'Mozilla/5.0 (Linux; Android 16; TB373FU; wv) AppleWebKit/537.36 Chrome/131 Safari/537.36 SsvkCounterApp/1.0.0';

    public function test_logout_inside_the_app_goes_to_the_counter_login(): void
    {
        $user = User::factory()->create(['role' => 'Admin', 'mobile' => fake()->unique()->numerify('04########')]);

        $this->actingAs($user)->withHeader('User-Agent', self::APP_UA)->get('/logout')->assertRedirect(route('pos.login'));
    }

    public function test_logout_in_a_browser_still_goes_to_the_normal_login(): void
    {
        $user = User::factory()->create(['role' => 'Admin', 'mobile' => fake()->unique()->numerify('04########')]);

        $this->actingAs($user)->get('/logout')->assertRedirect(route('login'));
    }

    public function test_a_signed_out_admin_page_inside_the_app_goes_to_the_counter_login(): void
    {
        $this->withHeader('User-Agent', self::APP_UA)->get('/admin/dashboard')->assertRedirect(route('pos.login'));
        $this->withHeader('User-Agent', 'Mozilla/5.0 Chrome/131')->get('/admin/dashboard')->assertRedirect(route('login'));
    }
}
