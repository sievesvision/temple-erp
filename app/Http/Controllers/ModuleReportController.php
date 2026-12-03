<?php

namespace App\Http\Controllers;

use App\Models\RolePermission;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Operational reports, each on its own module (moved out of Finance › Reports, which is
 * money only). Reached by the "Report" button on the module's own page:
 *
 *   Events › Report           events by status, the latest 20
 *   Pooja bookings › Report   completed poojas, paid bookings per month
 *   Inventory › Report        low stock, latest stock movements
 *   Salaries › Report         attendance, salaries paid, priest / staff wallets
 *
 * Each needs the module's own "view" permission.
 */
class ModuleReportController extends Controller
{
    private function guard(string $module): void
    {
        $user = Auth::user();
        abort_unless($user && RolePermission::can(session('active_role', $user->role), $module, 'view'), 403, 'Unauthorized access.');
    }

    private function show(string $module, string $title, string $back, string $backLabel, array $data)
    {
        return view('admin.module-report', compact('module', 'title', 'back', 'backLabel') + $data);
    }

    public function events()
    {
        $this->guard('events');
        return $this->show('events', 'Events report', route('admin.events.index'), 'Events', [
            'eventsCountSummary' => DB::table('events')->select('status', DB::raw('count(*) as count'))->groupBy('status')->get(),
            'recentEventsList' => DB::table('events')->orderBy('event_date', 'desc')->orderBy('start_time', 'desc')->limit(20)->get(),
        ]);
    }

    public function bookings()
    {
        $this->guard('bookings');
        return $this->show('bookings', 'Pooja bookings report', route('admin.bookings.index'), 'Pooja bookings', [
            'poojaCompletionSummary' => DB::table('pooja_bookings')
                ->join('poojas', 'pooja_bookings.pooja_id', '=', 'poojas.pooja_id')
                ->select('poojas.pooja_name', DB::raw('COUNT(*) as completed_count'), DB::raw('SUM(pooja_bookings.total_amount) as total_amount'))
                ->where('pooja_bookings.booking_status', 'Completed')
                ->groupBy('poojas.pooja_name')->orderBy('completed_count', 'desc')->get(),
            // Grouped in PHP, so it runs the same on MySQL and SQLite.
            'bookingsEarnings' => DB::table('pooja_bookings')->where('payment_status', 'Paid')
                ->select('booking_date', 'total_amount')->get()
                ->groupBy(fn ($b) => substr((string) $b->booking_date, 0, 7))
                ->map(fn ($rows, $month) => (object) ['month' => $month, 'total_earnings' => (float) $rows->sum('total_amount')])
                ->sortKeysDesc()->values(),
        ]);
    }

    public function inventory()
    {
        $this->guard('inventory');
        return $this->show('inventory', 'Inventory report', route('admin.inventory.index'), 'Inventory', [
            'inventoryLowStockList' => Schema::hasTable('inventories')
                ? DB::table('inventories')->whereRaw('quantity <= minimum_threshold')->orderBy('quantity')->get() : collect(),
            'inventoryTransactionsList' => Schema::hasTable('inventory_transactions')
                ? DB::table('inventory_transactions')
                    ->join('inventories', 'inventory_transactions.item_id', '=', 'inventories.item_id')
                    ->select('inventory_transactions.*', 'inventories.item_name', 'inventories.unit')
                    ->orderBy('transaction_date', 'desc')->orderBy('inventory_transactions.created_at', 'desc')
                    ->limit(30)->get()
                : collect(),
        ]);
    }

    public function staff()
    {
        $this->guard('salaries');
        $attendance = fn (string $role) => DB::table('attendances')
            ->join('users', 'attendances.user_id', '=', 'users.id')
            ->select('attendances.date as attendance_date', DB::raw('COUNT(DISTINCT attendances.user_id) as present_count'), DB::raw('SUM(attendances.worked_minutes) / 60 as total_hours'))
            ->where('users.role', $role)->groupBy('attendances.date')->orderBy('attendances.date', 'desc')->limit(30)->get();
        $wallet = fn (string $table) => DB::table($table)
            ->select(DB::raw('DATE(created_at) as date'), DB::raw("SUM(CASE WHEN transaction_type='Credit' THEN amount ELSE 0 END) as credits"), DB::raw("SUM(CASE WHEN transaction_type='Debit' THEN amount ELSE 0 END) as debits"))
            ->groupBy(DB::raw('DATE(created_at)'))->orderBy('date', 'desc')->limit(30)->get();

        return $this->show('staff', 'Staff & payroll report', route('admin.salaries.index'), 'Salaries', [
            'priestAttendance' => $attendance('Priest'),
            'staffAttendance' => $attendance('Staff'),
            // total_paid already includes the wallet share, so wallet = total − base.
            'salaryPayoutsSummary' => DB::table('salary_payouts')
                ->select('salary_month', DB::raw('SUM(base_salary) as total_base'), DB::raw('SUM(total_paid - base_salary) as total_wallet'), DB::raw('SUM(total_paid) as total_paid'))
                ->groupBy('salary_month')->orderBy('salary_month', 'desc')->get(),
            'priestWalletTx' => $wallet('priest_wallet_transactions'),
            'staffWalletTx' => $wallet('staff_wallet_transactions'),
        ]);
    }
}
