<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class RevenueReportDate
{
    public static function currentDate(string $userId, ?int $storeId): string
    {
        $now = now('UTC');
        if ($storeId && Schema::hasTable('attendances')) {
            // Settlement can be submitted after clock-out, on the same WIB day.
            $dayStart = $now->copy()->setTimezone('Asia/Jakarta')->startOfDay()->utc();
            $start = DB::table('attendances')
                ->where('user_id', $userId)->where('store_id', $storeId)
                ->where('checked_in_at', '<=', $now)
                ->where(fn ($q) => $q->whereNull('checked_out_at')->orWhere('checked_out_at', '>=', $dayStart))
                ->orderByDesc('checked_in_at')->orderByDesc('id')->value('checked_in_at');
            if ($start) {
                return Carbon::parse($start, 'UTC')->setTimezone('Asia/Jakarta')->toDateString();
            }
        }

        return $now->setTimezone('Asia/Jakarta')->toDateString();
    }

    public static function query(): Builder
    {
        $date = 'DATE(report_revenue.date)';
        if (Schema::hasTable('attendances') && Schema::hasColumn('daily_revenues', 'created_at')) {
            $localDate = fn ($column) => DB::connection()->getDriverName() === 'sqlite'
                ? "DATE($column, '+7 hours')"
                : "DATE(DATE_ADD($column, INTERVAL 7 HOUR))";
            $shiftDate = $localDate('revenue_shift.checked_in_at');
            $checkoutDate = $localDate('revenue_shift.checked_out_at');
            $createdDate = $localDate('report_revenue.created_at');
            $store = '(SELECT revenue_user.store_id FROM users AS revenue_user WHERE revenue_user.id = report_revenue.user_id)';
            if (Schema::hasColumn('daily_revenues', 'store_id')) {
                $store = "COALESCE(report_revenue.store_id, $store)";
            }
            // Recover old calendar-dated settlements without rewriting stored data.
            // Explicitly backdated settlements keep their original date.
            $date = "CASE WHEN $date = $createdDate THEN COALESCE((
                SELECT $shiftDate FROM attendances AS revenue_shift
                WHERE revenue_shift.user_id = report_revenue.user_id
                    AND revenue_shift.store_id = $store
                    AND revenue_shift.checked_in_at <= report_revenue.created_at
                    AND (revenue_shift.checked_out_at IS NULL
                        OR revenue_shift.checked_out_at >= report_revenue.created_at
                        OR $checkoutDate = $createdDate)
                ORDER BY revenue_shift.checked_in_at DESC, revenue_shift.id DESC
                LIMIT 1
            ), $date) ELSE $date END";
        }

        return DB::table('daily_revenues as report_revenue')
            ->select('report_revenue.*')->selectRaw("$date as report_date");
    }
}
