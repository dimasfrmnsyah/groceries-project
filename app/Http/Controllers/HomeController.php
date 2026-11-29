<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use App\Support\StockLedger;
use App\Support\SalesReportDate;

class HomeController extends Controller
{
public function index(Request $request)
{
    $range = $request->get('range', 'monthly');
    $selectedStoreId = $request->get('store', null);

    $dateFromReq = $request->get('date_from');
    $dateToReq   = $request->get('date_to');

    // normalize date range (optional -> nullable Carbon)
    $dateFrom = $dateFromReq ? Carbon::createFromFormat('Y-m-d', $dateFromReq)->startOfDay() : null;
    $dateTo   = $dateToReq   ? Carbon::createFromFormat('Y-m-d', $dateToReq)->endOfDay()   : null;

    // kalau hanya salah satu yang diisi
    if ($dateFrom && !$dateTo) {
        $dateTo = (clone $dateFrom)->endOfDay();
    } elseif (!$dateFrom && $dateTo) {
        $dateFrom = (clone $dateTo)->startOfDay();
    }

    $user = Auth::user();
    $isSuperadmin = $user && strtolower((string) ($user->roles ?? '')) === 'superadmin';
    $storeId = store_access_resolve_id($request, $user, ['store']);
    $selectedStoreId = $storeId;

    $stores = store_access_can_select($user)
        ? store_access_list($user)
        : collect();

    $usingSpecificRange = $dateFrom && $dateTo;
    $hasSellerIdColumn  = Schema::hasColumn('tb_sells', 'seller_id');
    $hasInvoiceColumn   = Schema::hasColumn('tb_sells', 'no_invoice');

    // Abaikan transaksi penyesuaian stok opname (seller_id=1 atau invoice SO-ADJ)
    $excludeStockOpname = function ($query) use ($hasSellerIdColumn, $hasInvoiceColumn) {
        if ($hasSellerIdColumn) {
            $query->where(function ($q) {
                $q->whereNull('s.seller_id')
                  ->orWhere('s.seller_id', '!=', 1);
            });
        }

        if ($hasInvoiceColumn) {
            $query->where(function ($q) {
                $q->whereNull('s.no_invoice')
                  ->orWhere(function ($qq) {
                      $qq->where('s.no_invoice', 'not like', 'SO-ADJ-%')
                         ->where('s.no_invoice', 'not like', 'AR-%')
                         ->where('s.no_invoice', 'not like', 'TRF-%');
                  });
            });
        }
    };

    // ===== Labels & Grouping =====
    if ($usingSpecificRange) {
        // label per hari dari dateFrom..dateTo
        $labels = collect();
        $cursor = (clone $dateFrom)->startOfDay();
        while ($cursor->lte($dateTo)) {
            $labels->push($cursor->format('Y-m-d'));
            $cursor->addDay();
        }
        // group by DATE untuk sejajarkan omzet & HPP
        $groupBySalesSql = "DATE(s.report_date)";
        $groupBySales = DB::raw("DATE(s.report_date) as group_val");
        $groupByHpp   = DB::raw("DATE(s.report_date) as group_val");
    } else {
        // pakai logic lama (daily/weekly/monthly/yearly)
        switch ($range) {
            case 'daily':
                $labels = collect(range(6, 0))->map(fn($i) => Carbon::today('Asia/Jakarta')->subDays($i)->format('Y-m-d'));
                $groupBySalesSql = "DATE(s.report_date)";
                $groupBySales = DB::raw("DATE(s.report_date) as group_val");
                $groupByHpp   = DB::raw("DATE(s.report_date) as group_val");
                break;

            case 'weekly':
                $labels = collect(['Minggu 1', 'Minggu 2', 'Minggu 3', 'Minggu 4']);
                break;

            case 'yearly':
                $startYear = now('Asia/Jakarta')->year - 4;
                $labels = collect(range($startYear, now('Asia/Jakarta')->year))->map(fn($y) => (string) $y);
                $groupBySalesSql = "YEAR(s.report_date)";
                $groupBySales = DB::raw("YEAR(s.report_date) as group_val");
                $groupByHpp   = DB::raw("YEAR(s.report_date) as group_val");
                break;

            case 'monthly':
            default:
                $labels = collect(range(5, 0))->map(fn($i) => now('Asia/Jakarta')->startOfMonth()->subMonths($i)->format('Y-m'));
                $groupBySalesSql = "DATE_FORMAT(s.report_date, '%Y-%m')";
                $groupBySales = DB::raw("DATE_FORMAT(s.report_date, '%Y-%m') as group_val");
                $groupByHpp   = DB::raw("DATE_FORMAT(s.report_date, '%Y-%m') as group_val");
                break;
        }
    }

    // ===== Base queries =====
    $salesQuery = DB::query()->fromSub(SalesReportDate::query(), 's')
        ->join('tb_outgoing_goods as og', 'og.sell_id', '=', 's.id')
        ->when(
            Schema::hasColumn('tb_sells', 'deleted_at'),
            fn ($q) => $q->whereNull('s.deleted_at')
        )
        ->when(
            Schema::hasColumn('tb_outgoing_goods', 'deleted_at'),
            fn ($q) => $q->whereNull('og.deleted_at')
        )
        ->whereBetween('og.quantity_out', [0, StockLedger::MAX_MOVEMENT_QUANTITY])
        ->select();
    StockLedger::applyOutgoingBalanceFilter(
        $salesQuery,
        Schema::hasColumn('tb_outgoing_goods', 'is_pending_stock'),
        'og',
        's'
    );
    $hppBase = DB::table('tb_outgoing_goods as og')
        ->joinSub(SalesReportDate::query(), 's', 'og.sell_id', '=', 's.id')
        ->join('tb_products as p', 'og.product_id', '=', 'p.id')
        ->when(
            Schema::hasColumn('tb_sells', 'deleted_at'),
            fn ($q) => $q->whereNull('s.deleted_at')
        )
        ->when(
            Schema::hasColumn('tb_outgoing_goods', 'deleted_at'),
            fn ($q) => $q->whereNull('og.deleted_at')
        );
    $hppBase->whereBetween('og.quantity_out', [0, StockLedger::MAX_MOVEMENT_QUANTITY]);
    StockLedger::applyOutgoingBalanceFilter(
        $hppBase,
        Schema::hasColumn('tb_outgoing_goods', 'is_pending_stock'),
        'og',
        's'
    );

    $excludeStockOpname($salesQuery);
    $excludeStockOpname($hppBase);

    if ($storeId) {
        $salesQuery->where('s.store_id', $storeId);
        $hppBase->where('s.store_id', $storeId);
    }

    // The monthly chart uses the same eligible invoices, independently of the date picker.
    $monthlySalesQuery = clone $salesQuery;

    // Terapkan filter tanggal spesifik bila ada
    if ($usingSpecificRange) {
        $salesQuery->whereBetween('s.report_date', [$dateFrom->toDateString(), $dateTo->toDateString()]);
        $hppBase->whereBetween('s.report_date', [$dateFrom->toDateString(), $dateTo->toDateString()]);
    }

    // ===== Perhitungan =====
    if (!$usingSpecificRange && $range === 'weekly') {
        // logic mingguan lama tetap
        $start = now('Asia/Jakarta')->subDays(27)->startOfDay();
        $end   = now('Asia/Jakarta')->endOfDay();

        $salesRawQuery = DB::query()->fromSub(SalesReportDate::query(), 's')
            ->join('tb_outgoing_goods as og', 'og.sell_id', '=', 's.id')
            ->when(
                Schema::hasColumn('tb_sells', 'deleted_at'),
                fn ($q) => $q->whereNull('s.deleted_at')
            )
            ->when(
                Schema::hasColumn('tb_outgoing_goods', 'deleted_at'),
                fn ($q) => $q->whereNull('og.deleted_at')
            )
            ->whereBetween('og.quantity_out', [0, StockLedger::MAX_MOVEMENT_QUANTITY])
            ->when($storeId, fn($q) => $q->where('s.store_id', $storeId))
            ->whereBetween('s.report_date', [$start->toDateString(), $end->toDateString()])
            ->selectRaw('s.id, s.report_date, s.total_price')
            ->groupBy('s.id', 's.report_date', 's.total_price');
        StockLedger::applyOutgoingBalanceFilter(
            $salesRawQuery,
            Schema::hasColumn('tb_outgoing_goods', 'is_pending_stock'),
            'og',
            's'
        );
        $excludeStockOpname($salesRawQuery);
        $salesRaw = $salesRawQuery->get();

        $hppRaw = (clone $hppBase)
            ->whereBetween('s.report_date', [$start->toDateString(), $end->toDateString()])
            ->get(['s.report_date', DB::raw('og.quantity_out as qty'), DB::raw('p.purchase_price as cogs_unit')]);

        $sales = collect([0,0,0,0]);
        $hpp   = collect([0,0,0,0]);

        foreach ($salesRaw as $row) {
            $diff  = now('Asia/Jakarta')->startOfDay()->diffInDays(Carbon::parse($row->report_date, 'Asia/Jakarta'));
            $index = intdiv($diff, 7);
            if ($index < 4) $sales[3 - $index] += (float)$row->total_price;
        }

        foreach ($hppRaw as $row) {
            $diff  = now('Asia/Jakarta')->startOfDay()->diffInDays(Carbon::parse($row->report_date, 'Asia/Jakarta'));
            $index = intdiv($diff, 7);
            if ($index < 4) $hpp[3 - $index] += (float)$row->qty * (float)$row->cogs_unit;
        }
    } else {
        // OMZET by buckets
        $salesSub = (clone $salesQuery)
            ->select('s.id', 's.report_date', 's.total_price')
            ->groupBy('s.id', 's.report_date', 's.total_price');

        $bucketedSales = DB::query()
            ->fromSub($salesSub, 's')
            ->selectRaw($groupBySalesSql.' as group_val, s.total_price as total_price');

        $salesData = DB::query()
            ->fromSub($bucketedSales, 'bucketed_sales')
            ->selectRaw('group_val, SUM(total_price) as total')
            ->groupBy('group_val')
            ->pluck('total', 'group_val');

        // HPP (COGS) by buckets
        $hppData = (clone $hppBase)
            ->select($groupByHpp, DB::raw('SUM(og.quantity_out * p.purchase_price) as total'))
            ->when($usingSpecificRange, fn($q) => $q->whereBetween('s.report_date', [$dateFrom->toDateString(), $dateTo->toDateString()]))
            ->groupBy('group_val')
            ->pluck('total', 'group_val');

        $sales = $labels->map(fn($label) => (float) ($salesData[$label] ?? 0));
        $hpp   = $labels->map(fn($label) => (float) ($hppData[$label] ?? 0));
    }

    $laba = $sales->map(fn($val, $i) => $val - ($hpp[$i] ?? 0));
    $totalOmset = $sales->sum();
    $totalHpp   = $hpp->sum();
    $totalLaba  = $laba->sum();

    // ===== Top 5 Produk (ikut filter tanggal & store) =====
    $topProductsQuery = DB::table('tb_outgoing_goods as og')
        ->join('tb_products as p', 'og.product_id', '=', 'p.id')
        ->joinSub(SalesReportDate::query(), 's', 'og.sell_id', '=', 's.id')
        ->when(
            Schema::hasColumn('tb_sells', 'deleted_at'),
            fn ($q) => $q->whereNull('s.deleted_at')
        )
        ->when(
            Schema::hasColumn('tb_outgoing_goods', 'deleted_at'),
            fn ($q) => $q->whereNull('og.deleted_at')
        )
        ->whereBetween('og.quantity_out', [0, StockLedger::MAX_MOVEMENT_QUANTITY])
        ->select('p.product_name', DB::raw('SUM(og.quantity_out) as total_sold'))
        ->groupBy('p.product_name')
        ->orderByDesc('total_sold')
        ->limit(5);

    StockLedger::applyOutgoingBalanceFilter(
        $topProductsQuery,
        Schema::hasColumn('tb_outgoing_goods', 'is_pending_stock'),
        'og',
        's'
    );

    $excludeStockOpname($topProductsQuery);

    if ($storeId) {
        $topProductsQuery->where('s.store_id', $storeId);
    }
    if ($usingSpecificRange) {
        $topProductsQuery->whereBetween('s.report_date', [$dateFrom->toDateString(), $dateTo->toDateString()]);
    }

        $topProducts = $topProductsQuery->get();
        $lowStockItems = collect();

    $monthStart = now('Asia/Jakarta')->startOfMonth();
    $monthEnd = now('Asia/Jakarta')->endOfMonth();
    $dailyMonthLabels = collect();
    $cursor = $monthStart->copy();
    while ($cursor->lte($monthEnd)) {
        $dailyMonthLabels->push($cursor->format('Y-m-d'));
        $cursor->addDay();
    }

    $monthlyInvoices = $monthlySalesQuery
        ->whereBetween('s.report_date', [$monthStart->toDateString(), $monthEnd->toDateString()])
        ->select('s.id', 's.report_date', 's.total_price')
        ->groupBy('s.id', 's.report_date', 's.total_price');
    $dailyMonthRaw = DB::query()->fromSub($monthlyInvoices, 's')
        ->selectRaw('DATE(s.report_date) as sale_date, SUM(s.total_price) as total')
        ->groupBy('sale_date')
        ->pluck('total', 'sale_date');
    $dailyMonthSales = $dailyMonthLabels->map(fn ($date) => (float) ($dailyMonthRaw[$date] ?? 0));

    return view('home', [
        'stores'          => $stores,
        'selectedStoreId' => $selectedStoreId,
        'range'           => $range,
        'labels'          => $labels->values(),
        'omsetData'       => $sales->values(),
        'hppData'         => $hpp->values(),
        'labaData'        => $laba->values(),
        'totalOmset'      => $totalOmset,
        'totalHpp'        => $totalHpp,
        'totalLaba'       => $totalLaba,
        'topProducts'     => $topProducts,
        'lowStockItems'   => $lowStockItems,
        'dailyMonthLabels'=> $dailyMonthLabels->values(),
        'dailyMonthSales' => $dailyMonthSales->values(),
    ]);
}

    private function lowStockItems(int $storeId)
    {
        $incomingSub = DB::table('tb_incoming_goods as ig')
            ->when(
                Schema::hasColumn('tb_incoming_goods', 'deleted_at'),
                fn ($q) => $q->whereNull('ig.deleted_at')
            )
            ->when(
                Schema::hasColumn('tb_incoming_goods', 'store_id'),
                fn ($q) => $q->where(function ($qq) use ($storeId) {
                        $qq->where('ig.store_id', $storeId)
                           ->orWhereExists(function ($ex) use ($storeId) {
                               $ex->select(DB::raw(1))
                                  ->from('tb_purchases as pur')
                                  ->whereColumn('pur.id', 'ig.purchase_id')
                                  ->where('pur.store_id', $storeId);
                           });
                    })
                             ->when(Schema::hasColumn('tb_incoming_goods', 'is_pending_stock'),
                                 function ($q2) {
                                     $q2->where(function ($qq) {
                                         $qq->whereNull('ig.is_pending_stock')
                                            ->orWhere('ig.is_pending_stock', 0);
                                     });
                                 }),
                fn ($q) => $q->join('tb_purchases as pur', 'ig.purchase_id', '=', 'pur.id')
                             ->where('pur.store_id', $storeId)
                             ->when(Schema::hasColumn('tb_incoming_goods', 'is_pending_stock'),
                                 function ($q2) {
                                     $q2->where(function ($qq) {
                                         $qq->whereNull('ig.is_pending_stock')
                                            ->orWhere('ig.is_pending_stock', 0);
                                     });
                                 })
            )
            ->whereBetween('ig.stock', [0, StockLedger::MAX_MOVEMENT_QUANTITY])
            ->select('ig.product_id', DB::raw('SUM(ig.stock) AS total_in'))
            ->groupBy('ig.product_id');

        $outgoingSub = DB::table('tb_outgoing_goods as og')
            ->join('tb_sells as sl', 'og.sell_id', '=', 'sl.id')
            ->where('sl.store_id', $storeId)
            ->when(
                Schema::hasColumn('tb_outgoing_goods', 'deleted_at'),
                fn ($q) => $q->whereNull('og.deleted_at')
            )
            ->whereBetween('og.quantity_out', [0, StockLedger::MAX_MOVEMENT_QUANTITY]);
        StockLedger::applyOutgoingBalanceFilter(
            $outgoingSub,
            Schema::hasColumn('tb_outgoing_goods', 'is_pending_stock'),
            'og',
            'sl'
        );
        $outgoingSub
            ->select('og.product_id', DB::raw('SUM(og.quantity_out) AS total_out'))
            ->groupBy('og.product_id');

        return DB::table('tb_products as p')
            ->where('p.is_active', 1)
            ->join('tb_product_store_thresholds as sp', function ($join) use ($storeId) {
                $join->on('sp.product_id', '=', 'p.id')
                     ->where('sp.store_id', '=', $storeId);
            })
            ->leftJoinSub($incomingSub, 'incoming', fn ($join) => $join->on('incoming.product_id', '=', 'p.id'))
            ->leftJoinSub($outgoingSub, 'outgoing', fn ($join) => $join->on('outgoing.product_id', '=', 'p.id'))
            ->select(
                'p.id',
                'p.product_code',
                'p.product_name',
                'sp.min_stock',
                'sp.max_stock',
                DB::raw('(COALESCE(incoming.total_in, 0) - COALESCE(outgoing.total_out, 0)) as stock_system')
            )
            ->whereNotNull('sp.min_stock')
            ->whereRaw('COALESCE(sp.min_stock,0) > 0')
            ->whereRaw('(COALESCE(incoming.total_in, 0) - COALESCE(outgoing.total_out, 0)) <= COALESCE(sp.min_stock, 0)')
            ->orderBy('p.product_name')
            ->get();
    }

    private function lowStockAllStores()
    {
        $incomingSub = DB::table('tb_incoming_goods as ig')
            ->join('tb_purchases as pur', 'ig.purchase_id', '=', 'pur.id')
            ->when(
                Schema::hasColumn('tb_incoming_goods', 'deleted_at'),
                fn ($q) => $q->whereNull('ig.deleted_at')
            )
            ->when(
                Schema::hasColumn('tb_incoming_goods', 'is_pending_stock'),
                function ($q) {
                    $q->where(function ($qq) {
                        $qq->whereNull('ig.is_pending_stock')
                           ->orWhere('ig.is_pending_stock', 0);
                    });
                }
            )
            ->whereBetween('ig.stock', [0, StockLedger::MAX_MOVEMENT_QUANTITY])
            ->select('pur.store_id', 'ig.product_id', DB::raw('SUM(ig.stock) AS total_in'))
            ->groupBy('pur.store_id', 'ig.product_id');

        $outgoingSub = DB::table('tb_outgoing_goods as og')
            ->join('tb_sells as sl', 'og.sell_id', '=', 'sl.id')
            ->when(
                Schema::hasColumn('tb_outgoing_goods', 'deleted_at'),
                fn ($q) => $q->whereNull('og.deleted_at')
            )
            ->whereBetween('og.quantity_out', [0, StockLedger::MAX_MOVEMENT_QUANTITY]);
        StockLedger::applyOutgoingBalanceFilter(
            $outgoingSub,
            Schema::hasColumn('tb_outgoing_goods', 'is_pending_stock'),
            'og',
            'sl'
        );
        $outgoingSub
            ->select('sl.store_id', 'og.product_id', DB::raw('SUM(og.quantity_out) AS total_out'))
            ->groupBy('sl.store_id', 'og.product_id');

        return DB::table('tb_products as p')
            ->where('p.is_active', 1)
            ->join('tb_product_store_thresholds as sp', 'sp.product_id', '=', 'p.id')
            ->join('tb_stores as st', 'st.id', '=', 'sp.store_id')
            ->leftJoinSub($incomingSub, 'incoming', function ($join) {
                $join->on('incoming.product_id', '=', 'p.id')
                     ->on('incoming.store_id', '=', 'sp.store_id');
            })
            ->leftJoinSub($outgoingSub, 'outgoing', function ($join) {
                $join->on('outgoing.product_id', '=', 'p.id')
                     ->on('outgoing.store_id', '=', 'sp.store_id');
            })
            ->select(
                'p.id',
                'p.product_code',
                'p.product_name',
                'sp.store_id',
                'st.store_name',
                'sp.min_stock',
                'sp.max_stock',
                DB::raw('(COALESCE(incoming.total_in, 0) - COALESCE(outgoing.total_out, 0)) as stock_system')
            )
            ->whereNotNull('sp.min_stock')
            ->whereRaw('COALESCE(sp.min_stock,0) > 0')
            ->whereRaw('(COALESCE(incoming.total_in, 0) - COALESCE(outgoing.total_out, 0)) <= COALESCE(sp.min_stock, 0)')
            ->orderBy('st.store_name')
            ->orderBy('p.product_name')
            ->get();
    }

}
