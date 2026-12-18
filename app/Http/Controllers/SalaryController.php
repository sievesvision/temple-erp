<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use App\Models\Setting;
use App\Models\RolePermission;

class SalaryController extends Controller
{
    /**
     * Show salary status and payout history.
     */
    public function index(Request $request)
    {
        $user = Auth::user();
        if (!$user || !RolePermission::can(session('active_role', $user->role), 'salaries', 'view')) {
            abort(403, 'Unauthorized access.');
        }

        // Determine previous month name/value
        $prevMonthVal = date('Y-m', strtotime('first day of last month'));
        $prevMonthName = date('F Y', strtotime('first day of last month'));

        // Fetch Priests with status and wallets
        $priests = DB::table('priests')
            ->join('users', 'priests.user_id', '=', 'users.id')
            ->select('users.id as user_id', 'users.name', 'priests.monthly_salary as base_salary', 'priests.wallet_balance', 'users.role')
            ->get();

        // Fetch Staff
        $staff = DB::table('staff')
            ->join('users', 'staff.user_id', '=', 'users.id')
            ->select('users.id as user_id', 'users.name', 'staff.salary as base_salary', 'staff.wallet_balance', 'users.role')
            ->get();

        // Fetch Accountants
        $accountants = DB::table('accountants')
            ->join('users', 'accountants.user_id', '=', 'users.id')
            ->select('users.id as user_id', 'users.name', 'accountants.salary as base_salary', DB::raw('0.00 as wallet_balance'), 'users.role')
            ->get();

        $employees = $priests->concat($staff)->concat($accountants);

        // Check who has already been paid for previous month
        $paidUserIds = DB::table('salary_payouts')
            ->where('salary_month', $prevMonthVal)
            ->pluck('user_id')
            ->toArray();

        // Calculate total amount required to pay the previous month's salary (excluding already sanctioned)
        $totalRequiredPrevMonth = 0;
        foreach ($employees as $emp) {
            $isPaid = in_array($emp->user_id, $paidUserIds);
            if (!$isPaid) {
                $totalRequiredPrevMonth += max(0.00, $emp->base_salary + $emp->wallet_balance);
            }
        }

        // Generate list of 4 recent months (e.g. 2 months ago, previous month, current month, next month)
        $monthsList = [];
        for ($i = -2; $i <= 1; $i++) {
            $mTime = strtotime("{$i} month");
            $mVal = date('Y-m', $mTime);
            $mName = date('F Y', $mTime);
            
            // Check if already paid
            $isPaid = DB::table('salary_payouts')->where('salary_month', $mVal)->exists();
            
            if ($isPaid) {
                $amount = DB::table('salary_payouts')->where('salary_month', $mVal)->sum('total_paid');
                $status = 'Sanctioned & Paid';
            } else {
                // If not paid, estimate based on current employee database
                $priestAmt = DB::table('priests')->sum('monthly_salary') + DB::table('priests')->sum('wallet_balance');
                $staffAmt = DB::table('staff')->sum('salary') + DB::table('staff')->sum('wallet_balance');
                $accAmt = DB::table('accountants')->sum('salary');
                $amount = max(0.00, $priestAmt) + max(0.00, $staffAmt) + $accAmt;
                
                if ($mVal >= date('Y-m')) {
                    $status = 'Accruing (Payable on ' . date('M 1, Y', strtotime('+1 month', strtotime($mVal . '-01'))) . ')';
                } else {
                    $status = 'Pending Sanction';
                }
            }

            // Can be sanctioned if it is a past month and not paid
            $canSanction = ($mVal < date('Y-m')) && !$isPaid;

            $monthsList[] = [
                'val' => $mVal,
                'name' => $mName,
                'amount' => $amount,
                'status' => $status,
                'is_paid' => $isPaid,
                'can_sanction' => $canSanction,
                'payable_date' => date('Y-m-d', strtotime('+1 month', strtotime($mVal . '-01')))
            ];
        }

        // Payout history
        $payoutHistory = DB::table('salary_payouts')
            ->join('users', 'salary_payouts.user_id', '=', 'users.id')
            ->select('salary_payouts.*', 'users.name')
            ->orderBy('salary_payouts.created_at', 'desc')
            ->get();

        return view('admin.salaries', compact(
            'employees',
            'prevMonthVal',
            'prevMonthName',
            'paidUserIds',
            'totalRequiredPrevMonth',
            'monthsList',
            'payoutHistory'
        ));
    }

    public function sanction(Request $request)
    {
        $user = Auth::user();
        if (!$user || !RolePermission::can(session('active_role', $user->role), 'salaries', 'add')) {
            return redirect()->back()->with('error', 'Unauthorized access.');
        }

        $request->validate([
            'salary_month' => 'required|date_format:Y-m',
        ]);

        $salaryMonth = $request->input('salary_month');
        $currentMonth = date('Y-m');

        if ($salaryMonth >= $currentMonth) {
            $payableDate = date('F 1, Y', strtotime('+1 month', strtotime($salaryMonth . '-01')));
            return redirect()->back()->with('error', "Salary for " . date('F Y', strtotime($salaryMonth . '-01')) . " is not payable yet. It will become payable on " . $payableDate . ".");
        }

        $monthName = date('F Y', strtotime($salaryMonth . '-01'));

        $alreadyPaid = DB::table('salary_payouts')
            ->where('salary_month', $salaryMonth)
            ->exists();

        if ($alreadyPaid) {
            return redirect()->back()->with('error', "Salary payouts for {$monthName} have already been sanctioned.");
        }

        // Fetch Priests, Staff and Accountants
        $priests = DB::table('priests')
            ->join('users', 'priests.user_id', '=', 'users.id')
            ->select('users.id as user_id', 'priests.priest_id', 'priests.monthly_salary as base_salary', 'priests.wallet_balance', 'users.role')
            ->get();

        $staff = DB::table('staff')
            ->join('users', 'staff.user_id', '=', 'users.id')
            ->select('users.id as user_id', 'staff.staff_id', 'staff.salary as base_salary', 'staff.wallet_balance', 'users.role')
            ->get();

        $accountants = DB::table('accountants')
            ->join('users', 'accountants.user_id', '=', 'users.id')
            ->select('users.id as user_id', 'accountants.salary as base_salary', DB::raw('0.00 as wallet_balance'), 'users.role')
            ->get();

        DB::beginTransaction();
        try {
            $sanctionedCount = 0;

            // Process Priests
            foreach ($priests as $p) {
                $walletAmount = $p->wallet_balance;
                $totalPaid = max(0.00, $p->base_salary + $walletAmount);

                DB::table('salary_payouts')->insert([
                    'user_id' => $p->user_id,
                    'role' => 'Priest',
                    'salary_month' => $salaryMonth,
                    'base_salary' => $p->base_salary,
                    'wallet_amount' => $walletAmount,
                    'total_paid' => $totalPaid,
                    'payment_date' => date('Y-m-d'),
                    'payment_status' => 'Paid',
                    'remarks' => "Salary sanctioned for {$monthName}. Wallet balance of " . Setting::get('currency_code', 'AUD') . " {$walletAmount} adjusted and cleared.",
                    'created_at' => now()
                ]);

                // Clear Priest Wallet
                DB::table('priests')->where('priest_id', $p->priest_id)->update([
                    'wallet_balance' => 0.00,
                    'updated_at' => now()
                ]);

                // Insert wallet clearance transaction log
                if ($walletAmount != 0) {
                    DB::table('priest_wallet_transactions')->insert([
                        'priest_id' => $p->priest_id,
                        'amount' => abs($walletAmount),
                        'transaction_type' => ($walletAmount > 0) ? 'Debit' : 'Credit',
                        'remarks' => "Wallet balance cleared to 0.00 upon salary sanction for {$monthName}",
                        'created_at' => now()
                    ]);
                }

                $sanctionedCount++;
            }

            // Process Staff
            foreach ($staff as $s) {
                $walletAmount = $s->wallet_balance;
                $totalPaid = max(0.00, $s->base_salary + $walletAmount);

                DB::table('salary_payouts')->insert([
                    'user_id' => $s->user_id,
                    'role' => 'Staff',
                    'salary_month' => $salaryMonth,
                    'base_salary' => $s->base_salary,
                    'wallet_amount' => $walletAmount,
                    'total_paid' => $totalPaid,
                    'payment_date' => date('Y-m-d'),
                    'payment_status' => 'Paid',
                    'remarks' => "Salary sanctioned for {$monthName}. Wallet balance of " . Setting::get('currency_code', 'AUD') . " {$walletAmount} adjusted and cleared.",
                    'created_at' => now()
                ]);

                DB::table('staff')->where('staff_id', $s->staff_id)->update([
                    'wallet_balance' => 0.00,
                    'updated_at' => now()
                ]);

                if ($walletAmount != 0) {
                    DB::table('staff_wallet_transactions')->insert([
                        'staff_id' => $s->staff_id,
                        'amount' => abs($walletAmount),
                        'transaction_type' => ($walletAmount > 0) ? 'Debit' : 'Credit',
                        'remarks' => "Wallet balance cleared to 0.00 upon salary sanction for {$monthName}",
                        'created_at' => now()
                    ]);
                }

                $sanctionedCount++;
            }

            // Process Accountants
            foreach ($accountants as $a) {
                DB::table('salary_payouts')->insert([
                    'user_id' => $a->user_id,
                    'role' => 'Accountant',
                    'salary_month' => $salaryMonth,
                    'base_salary' => $a->base_salary,
                    'wallet_amount' => 0.00,
                    'total_paid' => $a->base_salary,
                    'payment_date' => date('Y-m-d'),
                    'payment_status' => 'Paid',
                    'remarks' => "Salary sanctioned for {$monthName}.",
                    'created_at' => now()
                ]);

                $sanctionedCount++;
            }

            DB::commit();
            return redirect()->back()->with('success', "Successfully sanctioned salary payouts for {$sanctionedCount} employees for {$monthName}.");
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', "Failed to sanction payouts: " . $e->getMessage());
        }
    }

    /**
     * Finance › Reports — the money report for a financial year. Operational reports are
     * on their modules (App\Http\Controllers\ModuleReportController).
     */
    public function reports(Request $request)
    {
        $user = Auth::user();
        if (!$user || !RolePermission::can(session('active_role', $user->role), 'reports', 'view')) {
            abort(403, 'Unauthorized access.');
        }

        // Finance › Reports — money received per day / week / month for one type
        //    (events, general donations, tickets, one event) over the chosen period. The
        //    same numbers as Transactions › Overview (App\Services\TransactionReport).
        $txFy = \App\Services\FinancialYear::fromRequest($request);
        [$txFrom, $txTo] = $txFy === 'all' ? [null, null] : \App\Services\FinancialYear::range($txFy);
        $txType = (string) $request->get('type', '');
        $txGrain = in_array($request->get('grain'), ['day', 'week', 'month'], true) ? $request->get('grain') : 'month';
        $txFilters = ['date_from' => $txFrom, 'date_to' => $txTo, 'event_id' => $txType !== '' ? $txType : null];
        $txReport = \App\Services\TransactionReport::periodBreakdown($txFilters, $txGrain);
        $txByType = \App\Services\TransactionReport::buildCharts(['date_from' => $txFrom, 'date_to' => $txTo])['by_type'];
        $txEvents = DB::table('events')->orderByDesc('event_date')->select('event_id', 'event_name')->get();
        $tab = (string) $request->get('tab', 'transactions');

        return view('admin.reports', compact('txFy', 'txFrom', 'txTo', 'txType', 'txGrain', 'txReport', 'txByType', 'txEvents', 'tab'));
    }
}
