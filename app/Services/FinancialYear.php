<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * The financial year every money page is shown for (the selector at the top of
 * Transactions, Tickets, Donations and Reports). Australian year: 1 July – 30 June,
 * shown as "FY 2026–27". A year is identified by the calendar year it starts in.
 *
 *   ?fy=2026   one financial year (the current one runs to today, not to 30 June)
 *   ?fy=all    every year
 *   (none)     the current financial year
 */
class FinancialYear
{
    public const START_MONTH = 7;

    /** The start year of the financial year a date falls in. */
    public static function of(Carbon|string|null $date = null): int
    {
        $d = $date instanceof Carbon ? $date : ($date ? Carbon::parse($date) : now());
        return $d->month >= self::START_MONTH ? $d->year : $d->year - 1;
    }

    public static function current(): int
    {
        return self::of(now());
    }

    public static function label(int $year): string
    {
        return 'FY ' . $year . '–' . substr((string) ($year + 1), 2);
    }

    /**
     * The year's dates. The current year ends today (figures are "year to date"); past
     * years run to 30 June.
     *
     * @return array{0: string, 1: string}
     */
    public static function range(int $year): array
    {
        $from = Carbon::create($year, self::START_MONTH, 1)->startOfDay();
        $end = $from->copy()->addYear()->subDay();
        $to = $year === self::current() ? now()->startOfDay() : $end;

        return [$from->toDateString(), $to->toDateString()];
    }

    /**
     * The years to offer, newest first: from the year of the earliest record to the
     * current one (at least the current and previous years).
     *
     * @return array<int, string> start year => label
     */
    public static function options(): array
    {
        $first = TransactionReport::firstDate();
        $oldest = min(self::current() - 1, $first ? self::of($first) : self::current());
        $out = [];
        for ($y = self::current(); $y >= $oldest; $y--) {
            $out[$y] = self::label($y) . ($y === self::current() ? ' (current)' : '');
        }
        return $out;
    }

    /**
     * The year a request asks for: an int start year, or 'all'. Unknown values fall back
     * to the current year.
     */
    public static function fromRequest(Request $request): int|string
    {
        $fy = (string) $request->get('fy', '');
        if ($fy === 'all') {
            return 'all';
        }
        if (preg_match('/^\d{4}$/', $fy) && (int) $fy <= self::current() && (int) $fy >= 2000) {
            return (int) $fy;
        }
        return self::current();
    }

    /**
     * The months of a year, for the "Month" filter: Y-m => "Jul 2026". The current
     * year stops at this month.
     *
     * @return array<string, string>
     */
    public static function months(int $year): array
    {
        [$from, $to] = self::range($year);
        $out = [];
        for ($m = Carbon::parse($from)->startOfMonth(); $m->lte(Carbon::parse($to)); $m->addMonthNoOverflow()) {
            $out[$m->format('Y-m')] = $m->format('M Y');
        }
        return $out;
    }
}
