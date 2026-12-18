<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Services\AuditLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Finance › Xero — the configuration the integration needs, ready before it is switched on:
 *
 *   Connection     the temple's own Xero app (client id / secret) and the redirect URI to
 *                  register with it; the connection status once linked
 *   Account mapping  each category / payment method → Xero account and tax type, approved
 *                  by the treasurer (any change needs approving again)
 *   Sync settings  manual or scheduled, daily summaries or per-donation records, record type
 *   History        sync batches (empty until syncing is switched on)
 *
 * Connecting and sending are not built yet: nothing here calls Xero. Admin only.
 */
class XeroController extends Controller
{
    /** Sync options and their defaults (stored in settings as xero_<key>). */
    public const SYNC_DEFAULTS = [
        'enabled' => '0',
        'mode' => 'manual',             // manual | scheduled
        'schedule_time' => '02:00',
        'summary_level' => 'daily_method_category', // daily_method | daily_method_category
        'donations_individual' => '0',  // send each donation on its own record
        'record_type' => 'bank_transaction', // bank_transaction | manual_journal
        'require_approval' => '1',
        'start_date' => '',
    ];

    private function guard(): void
    {
        abort_unless(Auth::check() && session('active_role', Auth::user()->role) === 'Admin', 403, 'Unauthorized access.');
    }

    public static function sync(): array
    {
        $out = [];
        foreach (self::SYNC_DEFAULTS as $k => $default) {
            $out[$k] = (string) Setting::get('xero_' . $k, $default);
        }
        return $out;
    }

    public function index(Request $request)
    {
        $this->guard();
        $mappings = DB::table('xero_account_mappings')->orderBy('sort_order')->get();
        $approvedBy = Setting::get('xero_mapping_approved_by');

        return view('admin.xero.index', [
            'tab' => in_array($request->get('tab'), ['connection', 'mapping', 'sync', 'history'], true) ? $request->get('tab') : 'connection',
            'connection' => DB::table('xero_connections')->latest('id')->first(),
            'clientId' => (string) Setting::get('xero_client_id', ''),
            'hasSecret' => (string) Setting::get('xero_client_secret', '') !== '',
            'redirectUri' => route('admin.xero.callback'),
            'mappings' => $mappings,
            'mapped' => $mappings->whereNotNull('account_code')->where('account_code', '!=', '')->count(),
            'approvedBy' => $approvedBy ? DB::table('users')->where('id', $approvedBy)->value('name') : null,
            'approvedAt' => Setting::get('xero_mapping_approved_at'),
            'sync' => self::sync(),
            'batches' => DB::table('xero_sync_batches')->orderByDesc('id')->limit(50)->get(),
        ]);
    }

    public function saveConnection(Request $request)
    {
        $this->guard();
        $data = $request->validate([
            'client_id' => 'nullable|string|max:100',
            'client_secret' => 'nullable|string|max:200',
            'clear_secret' => 'nullable|boolean',
        ]);
        Setting::set('xero_client_id', trim((string) ($data['client_id'] ?? '')));
        if ($request->boolean('clear_secret')) {
            Setting::set('xero_client_secret', '');
        } elseif (!empty($data['client_secret'])) {
            Setting::set('xero_client_secret', Crypt::encryptString(trim($data['client_secret'])));
        }
        AuditLogService::log('Xero app credentials updated');

        return redirect()->route('admin.xero.index', ['tab' => 'connection'])->with('success', 'Xero app details saved.');
    }

    public function saveMappings(Request $request)
    {
        $this->guard();
        $data = $request->validate([
            'map' => 'array',
            'map.*.account_code' => 'nullable|string|max:20',
            'map.*.account_name' => 'nullable|string|max:255',
            'map.*.tax_type' => 'nullable|string|max:40',
            'map.*.tracking_category' => 'nullable|string|max:255',
            'map.*.tracking_option' => 'nullable|string|max:255',
        ]);
        $changed = 0;
        foreach (DB::table('xero_account_mappings')->get() as $m) {
            $in = $data['map'][$m->id] ?? null;
            if ($in === null) {
                continue;
            }
            $new = array_map(fn ($v) => ($v = trim((string) $v)) === '' ? null : $v, [
                'account_code' => $in['account_code'] ?? null, 'account_name' => $in['account_name'] ?? null,
                'tax_type' => $in['tax_type'] ?? null, 'tracking_category' => $in['tracking_category'] ?? null,
                'tracking_option' => $in['tracking_option'] ?? null,
            ]);
            $old = ['account_code' => $m->account_code, 'account_name' => $m->account_name, 'tax_type' => $m->tax_type,
                'tracking_category' => $m->tracking_category, 'tracking_option' => $m->tracking_option];
            if ($new !== $old) {
                DB::table('xero_account_mappings')->where('id', $m->id)->update($new + ['updated_by' => Auth::id(), 'updated_at' => now()]);
                $changed++;
            }
        }
        $msg = $changed ? "{$changed} " . ($changed === 1 ? 'mapping' : 'mappings') . ' saved.' : 'No changes.';
        if ($changed && Setting::get('xero_mapping_approved_by')) {
            // A changed mapping must be looked at again before anything is sent.
            Setting::set('xero_mapping_approved_by', '');
            Setting::set('xero_mapping_approved_at', '');
            $msg .= ' The mapping needs approving again.';
        }
        if ($changed) {
            AuditLogService::log("Xero account mapping changed ({$changed})");
        }

        return redirect()->route('admin.xero.index', ['tab' => 'mapping'])->with('success', $msg);
    }

    public function approveMappings()
    {
        $this->guard();
        $missing = DB::table('xero_account_mappings')->where('group', '!=', 'other')
            ->where(fn ($q) => $q->whereNull('account_code')->orWhere('account_code', ''))->pluck('label');
        if ($missing->isNotEmpty()) {
            return redirect()->route('admin.xero.index', ['tab' => 'mapping'])
                ->with('error', 'Map every income and clearing account first: ' . $missing->implode(', ') . '.');
        }
        Setting::set('xero_mapping_approved_by', (string) Auth::id());
        Setting::set('xero_mapping_approved_at', now()->toDateTimeString());
        AuditLogService::log('Xero account mapping approved');

        return redirect()->route('admin.xero.index', ['tab' => 'mapping'])->with('success', 'Mapping approved.');
    }

    public function saveSync(Request $request)
    {
        $this->guard();
        $data = $request->validate([
            'mode' => 'required|in:manual,scheduled',
            'schedule_time' => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'summary_level' => 'required|in:daily_method,daily_method_category',
            'record_type' => 'required|in:bank_transaction,manual_journal',
            'start_date' => 'nullable|date',
        ]);
        $values = $data + [
            'enabled' => $request->boolean('enabled') ? '1' : '0',
            'donations_individual' => $request->boolean('donations_individual') ? '1' : '0',
            'require_approval' => $request->boolean('require_approval') ? '1' : '0',
        ];
        foreach (self::SYNC_DEFAULTS as $k => $default) {
            Setting::set('xero_' . $k, (string) ($values[$k] ?? $default));
        }
        AuditLogService::log('Xero sync settings updated');

        return redirect()->route('admin.xero.index', ['tab' => 'sync'])->with('success', 'Sync settings saved.');
    }

    /** The OAuth redirect URI registered with the temple's Xero app. Connecting isn't switched on yet. */
    public function callback()
    {
        $this->guard();
        return redirect()->route('admin.xero.index')->with('error', 'Connecting to Xero isn\'t switched on yet. Your settings are saved and ready.');
    }
}
