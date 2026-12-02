<?php

namespace Tests\Feature;

use App\Models\CommissionInvoice;
use App\Models\CompanyProfile;
use App\Models\NumberSeries;
use App\Models\Permission;
use App\Models\Role;
use App\Models\State;
use App\Models\Supplier;
use App\Models\SupplierAddress;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CommissionInvoiceModuleTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_from_commission_invoice_index(): void
    {
        $this->get(route('commission-invoices.index'))
            ->assertRedirect(route('login'));
    }

    public function test_authorized_user_can_view_commission_invoice_index(): void
    {
        $user = $this->userWithPermissions(['commission_invoices.view']);

        $this->actingAs($user)
            ->get(route('commission-invoices.index'))
            ->assertOk()
            ->assertSee('Commission invoices');
    }

    public function test_can_create_draft_commission_invoice_for_vendor(): void
    {
        $this->seedCompanyAndSeries();
        $user = $this->userWithPermissions([
            'commission_invoices.view',
            'commission_invoices.create',
        ]);
        $supplier = $this->makeSupplier();

        $response = $this->actingAs($user)->post(route('commission-invoices.store'), [
            'supplier_id' => $supplier->id,
            'invoice_date' => now()->toDateString(),
            'place_of_supply_code' => '24',
            'sale_amount' => 100000,
            'commission_percent' => 5,
            'description' => 'Sales commission',
            'hsn_sac' => '998599',
            'tax_rate' => 18,
        ]);

        $document = CommissionInvoice::query()->first();
        $this->assertNotNull($document);
        $response->assertRedirect(route('commission-invoices.show', $document));

        $this->assertSame('draft', $document->status);
        $this->assertTrue(str_starts_with($document->commission_invoice_number, 'DRAFT'));
        $this->assertSame($supplier->id, $document->supplier_id);
        $this->assertEquals(5000.0, (float) $document->commission_amount);
        $this->assertEquals(1, $document->items()->count());
        $this->assertTrue((bool) $document->items()->first()->is_service);
    }

    public function test_issuing_assigns_ci_number_without_stock_side_effects(): void
    {
        $this->seedCompanyAndSeries();
        $user = $this->userWithPermissions([
            'commission_invoices.view',
            'commission_invoices.create',
            'commission_invoices.approve',
        ]);
        $supplier = $this->makeSupplier();

        $this->actingAs($user)->post(route('commission-invoices.store'), [
            'supplier_id' => $supplier->id,
            'invoice_date' => now()->toDateString(),
            'place_of_supply_code' => '24',
            'sale_amount' => 200000,
            'commission_percent' => 2.5,
            'tax_rate' => 18,
        ])->assertRedirect();

        $document = CommissionInvoice::query()->firstOrFail();

        $this->actingAs($user)
            ->post(route('commission-invoices.issue', $document))
            ->assertRedirect(route('commission-invoices.show', $document));

        $document->refresh();
        $this->assertSame('issued', $document->status);
        $this->assertFalse(str_starts_with($document->commission_invoice_number, 'DRAFT'));
        $this->assertStringContainsString('CI/', $document->commission_invoice_number);
        $this->assertNotNull($document->issued_at);
    }

    public function test_pdf_streams_for_commission_invoice(): void
    {
        $this->seedCompanyAndSeries();
        $user = $this->userWithPermissions([
            'commission_invoices.view',
            'commission_invoices.create',
            'commission_invoices.print',
        ]);
        $supplier = $this->makeSupplier();

        $this->actingAs($user)->post(route('commission-invoices.store'), [
            'supplier_id' => $supplier->id,
            'invoice_date' => now()->toDateString(),
            'place_of_supply_code' => '24',
            'sale_amount' => 50000,
            'commission_percent' => 10,
            'tax_rate' => 18,
        ]);

        $document = CommissionInvoice::query()->firstOrFail();

        $this->actingAs($user)
            ->get(route('commission-invoices.pdf', $document))
            ->assertOk();
    }

    /**
     * @param  list<string>  $slugs
     */
    private function userWithPermissions(array $slugs): User
    {
        $role = Role::create([
            'name' => 'Accounts',
            'slug' => 'accounts-test-'.uniqid(),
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
            'name' => 'Accounts User',
            'email' => 'accounts-'.uniqid().'@example.com',
            'username' => 'accounts_'.uniqid(),
            'password' => 'password',
            'role_id' => $role->id,
            'is_active' => true,
        ]);
    }

    private function makeSupplier(): Supplier
    {
        $state = State::query()->firstOrCreate(
            ['code' => '24'],
            ['name' => 'Gujarat', 'is_active' => true]
        );

        $supplier = Supplier::create([
            'supplier_code' => 'S'.uniqid(),
            'legal_name' => 'Vendor Machines Pvt Ltd',
            'trade_name' => 'Vendor Machines',
            'gstin' => '24AABCU9603R1ZM',
            'is_active' => true,
        ]);

        SupplierAddress::create([
            'supplier_id' => $supplier->id,
            'type' => 'billing',
            'address_line1' => 'Plot 1, Industrial Estate',
            'city' => 'Rajkot',
            'state_id' => $state->id,
            'state_code' => '24',
            'pin' => '360001',
            'country' => 'India',
            'is_default' => true,
        ]);

        return $supplier;
    }

    private function seedCompanyAndSeries(): void
    {
        State::query()->firstOrCreate(
            ['code' => '24'],
            ['name' => 'Gujarat', 'is_active' => true]
        );

        CompanyProfile::query()->firstOrCreate([], [
            'name' => 'JST Machine Tools',
            'state_code' => '24',
            'round_off_rule' => 'nearest',
            'eway_bill_threshold' => 50000,
        ]);

        NumberSeries::query()->updateOrCreate(
            ['document_type' => 'commission_invoice'],
            [
                'format_pattern' => 'CI/{FY}/{SEQ}',
                'separator' => '/',
                'starting_number' => 1,
                'current_number' => 0,
                'zero_padding' => 3,
                'reset_rule' => 'financial_year',
            ]
        );
    }
}
