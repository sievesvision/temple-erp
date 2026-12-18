<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use App\Services\AccountSetupService;
use App\Services\AuditLogService;
use App\Models\RolePermission;
use App\Models\User;

class CommitteeController extends Controller
{
    /**
     * Committee's own landing page — scoped to Donations, Pooja Bookings and Events,
     * which are the only areas they're allowed to manage.
     */
    public function dashboard()
    {
        $donationsTotal = \App\Services\DonationTotals::receivedSum(DB::table('donations'), 'donations') + \App\Services\DonationTotals::receivedSum(DB::table('donations_without_logins'), 'donations_without_logins');
        $bookingsCount = DB::table('pooja_bookings')->count();
        $upcomingEventsCount = DB::table('events')->where('event_date', '>=', now()->toDateString())->count();

        return view('committee.dashboard', compact('donationsTotal', 'bookingsCount', 'upcomingEventsCount'));
    }

    // The committee roster itself (terms, members, positions) lives in
    // CommitteeTermController — Organisation › Committee.
}
