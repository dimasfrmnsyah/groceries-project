<?php

namespace Tests\Feature;

use App\Http\Controllers\HomeController;
use App\Http\Controllers\ReportController;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProfitCashierConsistencyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'profit_test', 'database.connections.profit_test' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
        ], 'sync.enabled' => false]);
        foreach ([
            'CREATE TABLE users (id TEXT PRIMARY KEY, name TEXT, store_id INTEGER, roles TEXT, deleted_at TEXT)',
            'CREATE TABLE tb_stores (id INTEGER PRIMARY KEY, store_name TEXT, deleted_at TEXT)',
            'CREATE TABLE daily_revenues (id INTEGER PRIMARY KEY, user_id TEXT, store_id INTEGER, date TEXT, amount NUMERIC, created_at TEXT, deleted_at TEXT)',
            'CREATE TABLE attendances (id INTEGER PRIMARY KEY, user_id TEXT, store_id INTEGER, checked_in_at TEXT, checked_out_at TEXT)',
            'CREATE TABLE tb_sells (id INTEGER PRIMARY KEY, store_id INTEGER, created_by TEXT, date TEXT, created_at TEXT, total_price NUMERIC, no_invoice TEXT, seller_id INTEGER, deleted_at TEXT)',
            'CREATE TABLE tb_outgoing_goods (id INTEGER PRIMARY KEY, sell_id INTEGER, product_id INTEGER, created_by TEXT, recorded_by TEXT, created_at TEXT, quantity_out INTEGER, is_pending_stock INTEGER, deleted_at TEXT)',
            'CREATE TABLE tb_products (id INTEGER PRIMARY KEY, product_name TEXT, purchase_price NUMERIC)',
        ] as $sql) {
            DB::statement($sql);
        }
        DB::connection()->getPdo()->sqliteCreateFunction('DATE_FORMAT', fn ($date, $format) => substr($date, 0, 7), 2);
        DB::connection()->getPdo()->sqliteCreateFunction('YEAR', fn ($date) => substr($date, 0, 4), 1);
        DB::table('tb_stores')->insert(['id' => 1, 'store_name' => 'Toko']);
        DB::table('users')->insert(['id' => 'cashier', 'name' => 'Kasir', 'roles' => 'kasir', 'store_id' => 1]);
        DB::table('tb_products')->insert(['id' => 1, 'product_name' => 'Beras', 'purchase_price' => 6000]);
        $this->actingAs(User::findOrFail('cashier'));
        Carbon::setTestNow(Carbon::parse('2026-11-29 10:00:00', 'Asia/Jakarta'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function sale(int $id, string $date, string $createdAt, array $sale = [], array $movement = []): void
    {
        DB::table('tb_sells')->insert(array_merge(['id' => $id, 'store_id' => 1, 'created_by' => 'cashier',
            'date' => $date.' 00:00:00', 'created_at' => $createdAt, 'total_price' => 10000.25, 'no_invoice' => 'INV-'.$id], $sale));
        DB::table('tb_outgoing_goods')->insert(array_merge(['id' => $id, 'sell_id' => $id, 'product_id' => 1,
            'created_by' => 'cashier', 'recorded_by' => 'Kasir', 'created_at' => $createdAt,
            'quantity_out' => 1, 'is_pending_stock' => 0], $movement));
    }

    private function overnight(string $day, string $next): void
    {
        DB::table('attendances')->insert(['user_id' => 'cashier', 'store_id' => 1,
            'checked_in_at' => $day.' 09:00:00', 'checked_out_at' => $day.' 19:00:00']);
        $this->sale(1, $day, $day.' 10:00:00');
        $this->sale(2, $next, $day.' 18:00:00');
        $this->sale(3, $next, $next.' 09:00:00');
    }

    private function home(array $params): array
    {
        return app(HomeController::class)->index(Request::create('/', 'GET', $params))->getData();
    }

    private function cashier(string $from, ?string $to = null): float
    {
        $request = Request::create('/report/data', 'GET', ['date_from' => $from, 'date_to' => $to ?? $from]);
        return (float) app(ReportController::class)->indexData($request)->getData(true)['totals']['omset'];
    }

    public function test_profit_cashier_cost_and_month_chart_follow_the_same_overnight_shift(): void
    {
        $this->overnight('2026-11-26', '2026-11-27');
        foreach (['2026-11-26' => 2, '2026-11-27' => 1] as $date => $count) {
            $data = $this->home(['date_from' => $date, 'date_to' => $date]);
            $this->assertEquals($count * 10000.25, $this->cashier($date));
            $this->assertEquals($this->cashier($date), $data['totalOmset']);
            $this->assertEquals($count * 6000, $data['totalHpp']);
            $this->assertEquals($count * 4000.25, $data['totalLaba']);
            $this->assertEquals($count, $data['topProducts'][0]->total_sold);
            $index = $data['dailyMonthLabels']->search($date);
            $this->assertEquals($data['totalOmset'], $data['dailyMonthSales'][$index]);
        }
        $this->assertSame('2026-11-27 00:00:00', DB::table('tb_sells')->where('id', 2)->value('date'));
    }

    public function test_reports_exclude_pending_deleted_adjustment_and_orphan_sales_and_count_invoice_once(): void
    {
        $date = '2026-11-26';
        $at = $date.' 10:00:00';
        $this->sale(1, $date, $at);
        $this->sale(2, $date, $at, movement: ['is_pending_stock' => null]);
        $this->sale(3, $date, $at, movement: ['is_pending_stock' => 1]);
        $this->sale(4, $date, $at, ['deleted_at' => $at]);
        $this->sale(5, $date, $at, movement: ['deleted_at' => $at]);
        $this->sale(6, $date, $at, ['no_invoice' => 'SO-ADJ-6']);
        $this->sale(7, $date, $at, ['no_invoice' => 'TRF-7']);
        $this->sale(8, $date, $at, ['no_invoice' => 'AR-8']);
        $this->sale(9, $date, $at, ['seller_id' => 1]);
        $this->sale(10, $date, $at, ['store_id' => 2]);
        $this->sale(11, $date, $at);
        DB::table('tb_outgoing_goods')->where('sell_id', 11)->delete();
        DB::table('tb_outgoing_goods')->insert(['id' => 12, 'sell_id' => 1, 'product_id' => 1,
            'created_by' => 'cashier', 'recorded_by' => 'Kasir', 'quantity_out' => 1, 'is_pending_stock' => 0]);
        foreach ([20000.50, 30000.75] as $total) {
            $data = $this->home(['date_from' => $date, 'date_to' => $date]);
            $this->assertEquals($total, $data['totalOmset']);
            $this->assertEquals($total, $this->cashier($date));
            $this->assertEquals($total, $data['dailyMonthSales'][$data['dailyMonthLabels']->search($date)]);
            DB::table('tb_outgoing_goods')->where('id', 3)->update(['is_pending_stock' => 0]);
        }
    }

    public function test_month_and_year_buckets_keep_midnight_sales_with_the_start_year(): void
    {
        $this->overnight('2026-12-31', '2027-01-01');
        Carbon::setTestNow(Carbon::parse('2027-01-01 03:00:00', 'Asia/Jakarta'));
        foreach (['monthly' => ['2026-12', '2027-01'], 'yearly' => ['2026', '2027']] as $range => $labels) {
            $data = $this->home(['range' => $range]);
            foreach ($labels as $i => $label) {
                $index = $data['labels']->search($label);
                $this->assertNotFalse($index);
                $this->assertEquals(($i === 0 ? 2 : 1) * 10000.25, $data['omsetData'][$index]);
                $this->assertEquals(($i === 0 ? 2 : 1) * 6000, $data['hppData'][$index]);
            }
            $this->assertEquals(10000.25, $data['dailyMonthSales'][0]);
        }
    }

    public function test_weekly_bucket_boundary_uses_shift_date_for_sales_and_cost(): void
    {
        $this->overnight('2026-11-22', '2026-11-23');
        $data = $this->home(['range' => 'weekly']);
        $this->assertEquals([0, 0, 20000.50, 10000.25], $data['omsetData']->all());
        $this->assertEquals([0, 0, 12000, 6000], $data['hppData']->all());
    }

    public function test_installation_without_attendance_keeps_calendar_totals_consistent(): void
    {
        $this->overnight('2026-11-26', '2026-11-27');
        DB::statement('DROP TABLE attendances');
        foreach (['2026-11-26' => 10000.25, '2026-11-27' => 20000.50] as $date => $expected) {
            $this->assertEquals($expected, $this->home(['date_from' => $date])['totalOmset']);
            $this->assertEquals($expected, $this->cashier($date));
        }
    }
}
