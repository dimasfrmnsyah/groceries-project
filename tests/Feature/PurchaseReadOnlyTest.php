<?php

namespace Tests\Feature;

use App\Http\Controllers\TbPurchaseController;
use App\Models\User;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PurchaseReadOnlyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'purchase_test', 'database.connections.purchase_test' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
        ]]);
        foreach ([
            'CREATE TABLE tb_purchases (id INTEGER PRIMARY KEY, supplier_id INTEGER, store_id INTEGER, total_price NUMERIC, created_by TEXT, created_at TEXT, deleted_at TEXT)',
            'CREATE TABLE tb_incoming_goods (id INTEGER PRIMARY KEY, purchase_id INTEGER, product_id INTEGER, stock INTEGER, description TEXT, deleted_at TEXT)',
            'CREATE TABLE tb_products (id INTEGER PRIMARY KEY, product_code TEXT, product_name TEXT, purchase_price NUMERIC, is_active INTEGER)',
            'CREATE TABLE tb_stores (id INTEGER PRIMARY KEY, store_name TEXT, deleted_at TEXT)',
            'CREATE TABLE tb_suppliers (id INTEGER PRIMARY KEY, code TEXT, name TEXT, deleted_at TEXT)',
            'CREATE TABLE users (id TEXT PRIMARY KEY, name TEXT)',
            'CREATE TABLE tb_master_menu_roles (menu_id INTEGER, role_name TEXT)',
            'CREATE TABLE tb_master_menuses (id INTEGER PRIMARY KEY, menu_path TEXT, is_active INTEGER)',
        ] as $sql) DB::statement($sql);
        DB::table('tb_stores')->insert(['id' => 1, 'store_name' => 'Toko A']);
        DB::table('tb_suppliers')->insert(['id' => 1, 'name' => 'Supplier A']);
        DB::table('tb_products')->insert(['id' => 1, 'product_code' => 'MAG01', 'product_name' => 'Magnum', 'purchase_price' => 20000, 'is_active' => 0]);
        DB::table('tb_purchases')->insert(['id' => 1, 'supplier_id' => 1, 'store_id' => 1, 'total_price' => 30000]);
        DB::table('tb_incoming_goods')->insert(['id' => 1, 'purchase_id' => 1, 'product_id' => 1, 'stock' => 3, 'description' => 'Barang pembelian']);
    }

    private function loginRole(string $role, int $store = 1): void
    {
        $user = new User();
        $user->forceFill(['id' => 'tester', 'roles' => $role, 'store_id' => $store]);
        $this->actingAs($user);
    }

    public function test_every_role_gets_view_and_delete_actions_instead_of_edit(): void
    {
        foreach (['superadmin', 'admin', 'staff', 'kasir', 'cashier', 'custom-role'] as $role) {
            $this->loginRole($role);
            $response = $this->getJson(route('purchase.index'), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
            $action = $response->json('data.0.action');
            $this->assertStringContainsString('>Lihat</a>', $action);
            $this->assertStringContainsString('>Hapus</button>', $action);
            $this->assertStringNotContainsString('>Edit</a>', $action);
        }
    }

    public function test_details_are_read_only_for_all_roles_and_include_inactive_products(): void
    {
        foreach (['superadmin', 'admin', 'staff', 'kasir', 'cashier', 'custom-role'] as $role) {
            $this->loginRole($role);
            $view = app(TbPurchaseController::class)->show(1);
            // Render the content independently of the shared navigation and cashier modals.
            $template = file_get_contents($view->getPath());
            $template = str_replace("@extends('layouts.app')", '', $template);
            $html = Blade::render($template."\n@yield('content')", $view->getData());
            foreach (['Magnum', 'MAG01', 'Supplier A', 'Toko A', 'Barang pembelian', '30.000'] as $text) {
                $this->assertStringContainsString($text, $html);
            }
            $this->assertStringNotContainsString('<form', $html);
            $this->assertStringNotContainsString('<input', $html);
            $this->assertStringNotContainsString('purchase/update', $html);
        }
    }

    public function test_update_is_forbidden_even_for_admin_and_superadmin(): void
    {
        foreach (['superadmin', 'admin', 'staff', 'custom-role'] as $role) {
            $this->loginRole($role);
            $this->putJson(route('purchase.update', 1), ['total_price' => 1])->assertForbidden();
        }
        $this->assertEquals(30000, DB::table('tb_purchases')->value('total_price'));
        $this->assertEquals(3, DB::table('tb_incoming_goods')->value('stock'));
    }

    public function test_legacy_edit_url_redirects_to_details_and_store_access_still_applies(): void
    {
        $this->loginRole('admin');
        $this->get(route('purchase.edit', 1))->assertRedirect('/purchase/show/1');
        $this->loginRole('staff', 2);
        $this->get('/purchase/show/1')->assertForbidden();
        $this->get(route('purchase.edit', 1))->assertForbidden();
    }
}
