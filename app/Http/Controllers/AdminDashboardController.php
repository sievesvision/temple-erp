<?php

namespace App\Http\Controllers;

use App\Models\RolePermission;
use App\Services\AdminDashboard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * /admin/dashboard — the Admin overview (period KPIs, what needs attention, live events,
 * trends, quick actions), plus the Support Chats / Previous Chats tabs (?tab=chats /
 * ?tab=prev_chats, reachable by any role the 'chats' permission covers) and the profile
 * tab (?tab=profile).
 *
 * A wrong-role visitor is sent to login rather than a dead-end 403, matching every other
 * role-gated section (RoleMiddleware) — re-authenticating re-resolves the account's
 * actual destination.
 */
class AdminDashboardController extends Controller
{
    public function index(Request $request)
    {
        $user = Auth::user();
        $activeRole = session('active_role', $user->role ?? null);
        $tab = $request->get('tab');

        if (in_array($tab, ['chats', 'prev_chats'], true)) {
            if (!RolePermission::can($activeRole, 'chats', 'view')) {
                return redirect()->route('login')->with('error', 'Please sign in again to continue.');
            }
            return view('admin.dashboard', ['tab' => $tab, 'd' => null]);
        }
        if ($activeRole !== 'Admin') {
            return redirect()->route('login')->with('error', 'Please sign in again to continue.');
        }
        if ($tab === 'profile') {
            return view('admin.dashboard', ['tab' => $tab, 'd' => null]);
        }

        $d = AdminDashboard::build(
            $request->get('period'),
            $request->get('from'),
            $request->get('to'),
            $activeRole,
        );

        return view('admin.dashboard', ['tab' => null, 'd' => $d]);
    }
}
