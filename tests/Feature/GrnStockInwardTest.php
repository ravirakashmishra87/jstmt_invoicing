<?php

namespace Tests\Feature;

use App\Models\CompanyProfile;
use App\Models\Grn;
use App\Models\NumberSeries;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\Role;
use App\Models\StockBalance;
use App\Models\StockLedger;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GrnStockInwardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_from_grn_index(): void
    {
        $this->get(route('grns.index'))
            ->assertRedirect(route('login'));
    }

    public function test_authorized_user_can_view_grn_index(): void
    {
        $user = $this->userWithPermissions(['grns.view']);

        $this->actingAs($user)
            ->get(route('grns.index'))
            ->assertOk()
            ->assertSee('Stock inward');
    }

    public function test_can_create_draft_and_issue_non_serial_grn(): void
    {
        $this->seedBasics();
        $user = $this->userWithPermissions([
            'grns.view',
            'grns.create',
            'grns.approve',
        ]);
        $supplier = $this->makeSupplier();
        $warehouse = Warehouse::query()->firstOrFail();
        $product = $this->makeProduct(false);

        $this->actingAs($user)->post(route('grns.store'), [
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'grn_date' => now()->toDateString(),
            'supplier_invoice_number' => 'VIN-100',
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 3,
                    'unit_cost' => 1000,
                    'serial_numbers' => '',
                ],
            ],
        ])->assertRedirect();

        $grn = Grn::query()->firstOrFail();
        $this->assertSame('draft', $grn->status);
        $this->assertTrue(str_starts_with($grn->grn_number, 'DRAFT'));
        $this->assertEquals(3000.0, (float) $grn->subtotal);
        $this->assertSame(1, $grn->items()->count());

        $this->actingAs($user)
            ->post(route('grns.issue', $grn))
            ->assertRedirect(route('grns.show', $grn));

        $grn->refresh();
        $this->assertSame('issued', $grn->status);
        $this->assertStringContainsString('GRN/', $grn->grn_number);
        $this->assertNotNull($grn->issued_at);

        $balance = StockBalance::query()
            ->where('product_id', $product->id)
            ->where('warehouse_id', $warehouse->id)
            ->first();
        $this->assertNotNull($balance);
        $this->assertEquals(3.0, (float) $balance->quantity_on_hand);

        $this->assertSame(1, StockLedger::query()->where('document_type', 'grn')->where('document_id', $grn->id)->count());
    }

    public function test_can_create_and_issue_serial_product_without_serials(): void
    {
        $this->seedBasics();
        $user = $this->userWithPermissions([
            'grns.view',
            'grns.create',
            'grns.approve',
        ]);
        $supplier = $this->makeSupplier();
        $warehouse = Warehouse::query()->firstOrFail();
        $product = $this->makeProduct(true);

        $this->actingAs($user)->post(route('grns.store'), [
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'grn_date' => now()->toDateString(),
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 2,
                    'unit_cost' => 250000,
                    'serial_numbers' => '',
                ],
            ],
        ])->assertRedirect();

        $grn = Grn::query()->firstOrFail();
        $this->assertSame(0, $grn->items()->first()->serials()->count());

        $this->actingAs($user)->post(route('grns.issue', $grn))->assertRedirect();

        $balance = StockBalance::query()
            ->where('product_id', $product->id)
            ->where('warehouse_id', $warehouse->id)
            ->first();
        $this->assertNotNull($balance);
        $this->assertEquals(2.0, (float) $balance->quantity_on_hand);
        $this->assertSame(0, ProductSerial::query()->where('product_id', $product->id)->count());
    }

    public function test_serial_grn_creates_serials_with_grn_reference_and_cancel_reverses(): void
    {
        $this->seedBasics();
        $user = $this->userWithPermissions([
            'grns.view',
            'grns.create',
            'grns.approve',
        ]);
        $supplier = $this->makeSupplier();
        $warehouse = Warehouse::query()->firstOrFail();
        $product = $this->makeProduct(true);

        $this->actingAs($user)->post(route('grns.store'), [
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'grn_date' => now()->toDateString(),
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 2,
                    'unit_cost' => 250000,
                    'serial_numbers' => "SN-A1\nSN-A2",
                ],
            ],
        ])->assertRedirect();

        $grn = Grn::query()->firstOrFail();
        $this->assertSame(2, $grn->items()->first()->serials()->count());

        $this->actingAs($user)->post(route('grns.issue', $grn))->assertRedirect();

        $grn->refresh();
        $serials = ProductSerial::query()->where('product_id', $product->id)->orderBy('serial_number')->get();
        $this->assertCount(2, $serials);
        $this->assertTrue($serials->every(fn (ProductSerial $s) => $s->status === 'in_stock'));
        $this->assertTrue($serials->every(fn (ProductSerial $s) => $s->grn_reference === $grn->grn_number));

        $this->actingAs($user)->post(route('grns.cancel', $grn))->assertRedirect();

        $grn->refresh();
        $this->assertSame('cancelled', $grn->status);

        $balance = StockBalance::query()
            ->where('product_id', $product->id)
            ->where('warehouse_id', $warehouse->id)
            ->first();
        $this->assertEquals(0.0, (float) $balance->quantity_on_hand);
        $this->assertTrue(
            ProductSerial::query()->where('product_id', $product->id)->get()
                ->every(fn (ProductSerial $s) => $s->status === 'scrapped')
        );
    }

    public function test_cannot_cancel_issued_grn_when_serial_already_sold(): void
    {
        $this->seedBasics();
        $user = $this->userWithPermissions([
            'grns.view',
            'grns.create',
            'grns.approve',
        ]);
        $supplier = $this->makeSupplier();
        $warehouse = Warehouse::query()->firstOrFail();
        $product = $this->makeProduct(true);

        $this->actingAs($user)->post(route('grns.store'), [
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'grn_date' => now()->toDateString(),
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 1,
                    'unit_cost' => 100,
                    'serial_numbers' => 'SN-SOLD-1',
                ],
            ],
        ]);

        $grn = Grn::query()->firstOrFail();
        $this->actingAs($user)->post(route('grns.issue', $grn))->assertRedirect();
        $grn->refresh();

        ProductSerial::query()
            ->where('serial_number', 'SN-SOLD-1')
            ->update(['status' => 'sold']);

        $this->actingAs($user)
            ->post(route('grns.cancel', $grn))
            ->assertRedirect()
            ->assertSessionHas('error');

        $grn->refresh();
        $this->assertSame('issued', $grn->status);
    }

    public function test_only_draft_grns_can_be_edited(): void
    {
        $this->seedBasics();
        $user = $this->userWithPermissions([
            'grns.view',
            'grns.create',
            'grns.edit',
            'grns.approve',
        ]);
        $supplier = $this->makeSupplier();
        $warehouse = Warehouse::query()->firstOrFail();
        $product = $this->makeProduct(false);

        $this->actingAs($user)->post(route('grns.store'), [
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'grn_date' => now()->toDateString(),
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 1,
                    'unit_cost' => 50,
                ],
            ],
        ]);

        $grn = Grn::query()->firstOrFail();
        $this->actingAs($user)->post(route('grns.issue', $grn));

        $this->actingAs($user)
            ->get(route('grns.edit', $grn))
            ->assertRedirect(route('grns.show', $grn));
    }

    /**
     * @param  list<string>  $slugs
     */
    private function userWithPermissions(array $slugs): User
    {
        $role = Role::create([
            'name' => 'GRN Tester',
            'slug' => 'grn-test-'.uniqid(),
            'description' => 'Test role',
        ]);

        foreach ($slugs as $slug) {
            [$module, $action] = explode('.', $slug, 2);
            $permission = Permission::query()->firstOrCreate(
                ['slug' => $slug],
                [
                    'module' => $module,
                    'action' => $action,
                    'name' => ucfirst($module).' '.$action,
                ]
            );
            $role->permissions()->syncWithoutDetaching([$permission->id]);
        }

        return User::create([
            'name' => 'GRN User',
            'email' => 'grn-'.uniqid().'@example.com',
            'username' => 'grn_'.uniqid(),
            'password' => 'password',
            'role_id' => $role->id,
            'is_active' => true,
        ]);
    }

    private function makeSupplier(): Supplier
    {
        return Supplier::create([
            'supplier_code' => 'S'.uniqid(),
            'legal_name' => 'Machine Imports Pvt Ltd',
            'trade_name' => 'Machine Imports',
            'is_active' => true,
        ]);
    }

    private function makeProduct(bool $trackSerial): Product
    {
        return Product::create([
            'sku' => 'SKU-'.uniqid(),
            'name' => $trackSerial ? 'Band Saw Machine' : 'Blade Pack',
            'product_type' => 'goods',
            'goods_type' => $trackSerial ? 'machine' : 'consumable',
            'list_price' => 100,
            'purchase_price' => 80,
            'track_serial' => $trackSerial,
            'is_active' => true,
        ]);
    }

    private function seedBasics(): void
    {
        CompanyProfile::query()->firstOrCreate([], [
            'name' => 'JST Machine Tools',
            'state_code' => '24',
            'round_off_rule' => 'nearest',
            'eway_bill_threshold' => 50000,
            'prevent_negative_stock' => true,
        ]);

        Warehouse::query()->firstOrCreate(
            ['code' => 'MAIN'],
            [
                'name' => 'Main Store',
                'is_default' => true,
                'is_active' => true,
            ]
        );

        NumberSeries::query()->updateOrCreate(
            ['document_type' => 'grn'],
            [
                'prefix' => 'GRN',
                'format_pattern' => 'GRN/{FY}/{SEQ}',
                'separator' => '/',
                'starting_number' => 1,
                'current_number' => 0,
                'zero_padding' => 3,
                'reset_rule' => 'financial_year',
            ]
        );
    }
}
