<?php

namespace Tests\Feature;

use App\Models\EftTerminal;
use App\Models\Setting;
use App\Models\User;
use Tests\TestCase;

/** Terminal settings: each terminal has a Rename action that changes only its name. */
class EftTerminalRenameTest extends TestCase
{
    public function test_an_admin_sees_rename_and_renaming_keeps_the_pairing(): void
    {
        Setting::set('linkly_mode', 'sandbox');
        $terminal = EftTerminal::factory()->create(['label' => 'Terminal 7', 'secret_sandbox' => 'paired-secret']);
        $admin = User::factory()->create(['role' => 'Admin', 'mobile' => fake()->unique()->numerify('04########')]);

        $page = $this->actingAs($admin)->get('/admin/eft-terminals')->assertOk()->getContent();
        $this->assertStringContainsString('id="renameTerminal' . $terminal->id . '"', $page);
        $this->assertStringContainsString(route('admin.eft-terminals.update', $terminal), $page);

        $this->actingAs($admin)->post(route('admin.eft-terminals.update', $terminal), ['label' => 'KB-1 Main Hall'])->assertRedirect();
        $fresh = $terminal->fresh();
        $this->assertSame('KB-1 Main Hall', $fresh->label);
        $this->assertSame('paired-secret', $fresh->secret_sandbox);
        $this->assertTrue($fresh->isPairedFor('sandbox'));
    }
}
