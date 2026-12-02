<?php

namespace Tests\Feature;

use App\Models\CommissionInvoice;
use App\Models\EmailTemplate;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Services\DocumentMailService;
use App\Services\DocumentPdfService;
use App\Support\DefaultEmailTemplates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CommissionInvoiceEmailTest extends TestCase
{
    use RefreshDatabase;

    public function test_commission_invoice_email_template_is_in_catalog_and_seeded(): void
    {
        $catalog = collect(DefaultEmailTemplates::catalog())
            ->firstWhere('document_type', 'commission_invoice');

        $this->assertNotNull($catalog);
        $this->assertStringContainsString('{{document_number}}', $catalog['subject']);

        $template = EmailTemplate::query()->where('document_type', 'commission_invoice')->first();

        $this->assertNotNull($template);
        $this->assertSame('commission_invoice', $template->code);
        $this->assertStringContainsString('{{document_number}}', $template->subject);
    }

    public function test_mail_service_resolves_commission_invoice_to_supplier_email(): void
    {
        $supplier = Supplier::create([
            'supplier_code' => 'S-MAIL-1',
            'legal_name' => 'Vendor Machines Pvt Ltd',
            'email' => 'vendor@example.com',
            'is_active' => true,
        ]);

        $document = CommissionInvoice::create([
            'commission_invoice_number' => 'CI/26-27/010',
            'invoice_date' => now()->toDateString(),
            'supplier_id' => $supplier->id,
            'vendor_name' => 'Vendor Machines Pvt Ltd',
            'sale_amount' => 100000,
            'commission_percent' => 5,
            'commission_amount' => 5000,
            'subtotal' => 5000,
            'taxable_amount' => 5000,
            'cgst_amount' => 450,
            'sgst_amount' => 450,
            'igst_amount' => 0,
            'grand_total' => 5900,
            'status' => 'issued',
            'tax_type' => 'cgst_sgst',
            'supply_type' => 'B2B',
        ]);

        $resolved = app(DocumentMailService::class)->resolveDocument('commission_invoice', $document->id);

        $this->assertSame('vendor@example.com', $resolved['to']);
        $this->assertSame('CI/26-27/010', $resolved['document_number']);
        $this->assertSame('Vendor Machines Pvt Ltd', $resolved['customer_name']);
    }

    public function test_pdf_service_builds_commission_invoice_attachment(): void
    {
        $supplier = Supplier::create([
            'supplier_code' => 'S-MAIL-2',
            'legal_name' => 'PDF Vendor',
            'email' => 'pdf-vendor@example.com',
            'is_active' => true,
        ]);

        $document = CommissionInvoice::create([
            'commission_invoice_number' => 'CI/26-27/011',
            'invoice_date' => now()->toDateString(),
            'supplier_id' => $supplier->id,
            'vendor_name' => 'PDF Vendor',
            'sale_amount' => 50000,
            'commission_percent' => 10,
            'commission_amount' => 5000,
            'subtotal' => 5000,
            'taxable_amount' => 5000,
            'grand_total' => 5900,
            'status' => 'issued',
            'tax_type' => 'cgst_sgst',
            'supply_type' => 'B2B',
        ]);

        $pdf = app(DocumentPdfService::class)->forType('commission_invoice', $document->id);

        $this->assertNotEmpty($pdf['binary']);
        $this->assertStringContainsString('CI-26-27-011', $pdf['filename']);
        $this->assertStringEndsWith('.pdf', $pdf['filename']);
    }

    public function test_commission_invoice_show_includes_email_action(): void
    {
        $user = $this->userWithPermissions([
            'commission_invoices.view',
            'communication.create',
        ]);

        $supplier = Supplier::create([
            'supplier_code' => 'S-MAIL-3',
            'legal_name' => 'Show Vendor',
            'email' => 'show-vendor@example.com',
            'is_active' => true,
        ]);

        $document = CommissionInvoice::create([
            'commission_invoice_number' => 'CI/26-27/012',
            'invoice_date' => now()->toDateString(),
            'supplier_id' => $supplier->id,
            'vendor_name' => 'Show Vendor',
            'sale_amount' => 10000,
            'commission_percent' => 5,
            'commission_amount' => 500,
            'subtotal' => 500,
            'taxable_amount' => 500,
            'grand_total' => 590,
            'status' => 'issued',
            'tax_type' => 'cgst_sgst',
            'supply_type' => 'B2B',
        ]);

        $this->actingAs($user)
            ->get(route('commission-invoices.show', $document))
            ->assertOk()
            ->assertSee(route('communication.send-document', ['type' => 'commission_invoice', 'id' => $document->id]), false)
            ->assertSee('Email supplier');
    }

    /**
     * @param  list<string>  $slugs
     */
    private function userWithPermissions(array $slugs): User
    {
        $role = Role::create([
            'name' => 'CI Mail Tester',
            'slug' => 'ci-mail-tester-'.uniqid(),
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
            'name' => 'CI Mail User',
            'email' => 'ci-mail-'.uniqid().'@example.com',
            'username' => 'ci_mail_'.uniqid(),
            'password' => 'password',
            'role_id' => $role->id,
            'is_active' => true,
        ]);
    }
}
