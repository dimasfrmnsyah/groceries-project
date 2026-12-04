<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BrandUnitDeleteTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'master_delete', 'database.connections.master_delete' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
        ]]);
        foreach (['brands', 'units'] as $table) {
            DB::statement("CREATE TABLE tb_{$table} (id INTEGER PRIMARY KEY, deleted_at TEXT, updated_at TEXT)");
            DB::table('tb_'.$table)->insert(['id' => 1]);
        }
        DB::statement('CREATE TABLE tb_products (id INTEGER PRIMARY KEY, brand_id INTEGER, unit_id INTEGER)');
        DB::table('tb_products')->insert(['id' => 1, 'brand_id' => 1, 'unit_id' => 1]);
        $user = new User();
        $user->forceFill(['id' => 'admin', 'roles' => 'superadmin']);
        $this->actingAs($user);
    }

    public function test_brand_and_unit_are_soft_deleted_without_removing_products(): void
    {
        foreach (['brand' => 'brands', 'unit' => 'units'] as $kind => $table) {
            $this->deleteJson(route("master-{$kind}.delete", 1))->assertOk()->assertJson(['success' => true]);
            $this->assertNotNull(DB::table('tb_'.$table)->value('deleted_at'));
            $this->deleteJson(route("master-{$kind}.delete", 1))->assertNotFound()->assertJson(['success' => false]);
        }
        $this->assertEquals(1, DB::table('tb_products')->count());
    }

    public function test_database_failure_returns_error_and_keeps_record(): void
    {
        foreach (['brand' => 'brands', 'unit' => 'units'] as $kind => $table) {
            DB::unprepared("CREATE TRIGGER block_{$table} BEFORE UPDATE ON tb_{$table} BEGIN SELECT RAISE(ABORT, 'blocked'); END");
            $this->deleteJson(route("master-{$kind}.delete", 1))->assertStatus(500)->assertJson(['success' => false]);
            $this->assertNull(DB::table('tb_'.$table)->value('deleted_at'));
        }
    }
}
