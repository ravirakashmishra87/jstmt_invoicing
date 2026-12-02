<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commission_invoices', function (Blueprint $table) {
            $table->id();
            $table->string('commission_invoice_number')->unique();
            $table->date('invoice_date');
            $table->foreignId('financial_year_id')->nullable()->constrained('financial_years')->nullOnDelete();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('source_invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
            $table->string('vendor_name');
            $table->text('vendor_address')->nullable();
            $table->string('vendor_gstin', 15)->nullable();
            $table->string('vendor_state')->nullable();
            $table->string('vendor_state_code', 2)->nullable();
            $table->string('vendor_contact')->nullable();
            $table->string('place_of_supply')->nullable();
            $table->string('place_of_supply_code', 2)->nullable();
            $table->string('tax_type', 20)->default('cgst_sgst');
            $table->string('sale_reference')->nullable();
            $table->string('customer_name_on_sale')->nullable();
            $table->decimal('sale_amount', 15, 2)->default(0);
            $table->decimal('commission_percent', 8, 4)->default(0);
            $table->decimal('commission_amount', 15, 2)->default(0);
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->decimal('discount_amount', 15, 2)->default(0);
            $table->decimal('taxable_amount', 15, 2)->default(0);
            $table->decimal('cgst_amount', 15, 2)->default(0);
            $table->decimal('sgst_amount', 15, 2)->default(0);
            $table->decimal('igst_amount', 15, 2)->default(0);
            $table->decimal('round_off', 15, 2)->default(0);
            $table->decimal('grand_total', 15, 2)->default(0);
            $table->string('amount_in_words')->nullable();
            $table->string('tax_amount_in_words')->nullable();
            $table->string('currency_code', 3)->default('INR');
            $table->boolean('reverse_charge')->default(false);
            $table->string('supply_type', 10)->default('B2B');
            $table->string('status', 30)->default('draft');
            $table->timestamp('issued_at')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('commission_invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('commission_invoice_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('sr_no')->default(1);
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('item_code')->nullable();
            $table->string('product_name')->nullable();
            $table->longText('description')->nullable();
            $table->string('hsn_sac')->nullable();
            $table->decimal('quantity', 15, 4)->default(1);
            $table->string('uom')->nullable();
            $table->decimal('rate', 15, 4)->default(0);
            $table->decimal('discount_percent', 8, 4)->default(0);
            $table->decimal('discount_amount', 15, 2)->default(0);
            $table->decimal('amount', 15, 2)->default(0);
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->decimal('cgst_rate', 5, 2)->default(0);
            $table->decimal('sgst_rate', 5, 2)->default(0);
            $table->decimal('igst_rate', 5, 2)->default(0);
            $table->decimal('cgst_amount', 15, 2)->default(0);
            $table->decimal('sgst_amount', 15, 2)->default(0);
            $table->decimal('igst_amount', 15, 2)->default(0);
            $table->decimal('tax_amount', 15, 2)->default(0);
            $table->boolean('is_service')->default(true);
            $table->timestamps();
        });

        Schema::create('commission_invoice_tax_summary', function (Blueprint $table) {
            $table->id();
            $table->foreignId('commission_invoice_id')->constrained()->cascadeOnDelete();
            $table->string('hsn_sac');
            $table->decimal('taxable_value', 15, 2)->default(0);
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->decimal('cgst_amount', 15, 2)->default(0);
            $table->decimal('sgst_amount', 15, 2)->default(0);
            $table->decimal('igst_amount', 15, 2)->default(0);
            $table->decimal('tax_amount', 15, 2)->default(0);
            $table->timestamps();
        });

        $now = now();
        DB::table('number_series')->updateOrInsert(
            ['document_type' => 'commission_invoice'],
            [
                'prefix' => '',
                'suffix' => '',
                'format_pattern' => 'CI/{FY}/{SEQ}',
                'separator' => '/',
                'starting_number' => 1,
                'current_number' => 0,
                'zero_padding' => 3,
                'reset_rule' => 'financial_year',
                'created_at' => $now,
                'updated_at' => $now,
            ]
        );

        $actions = ['view', 'create', 'edit', 'delete', 'approve', 'export', 'print'];
        foreach ($actions as $action) {
            DB::table('permissions')->updateOrInsert(
                ['slug' => 'commission_invoices.'.$action],
                [
                    'module' => 'commission_invoices',
                    'action' => $action,
                    'name' => 'Commission invoices '.str_replace('_', ' ', $action),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]
            );
        }

        foreach (['super-admin', 'accounts'] as $roleSlug) {
            $roleId = DB::table('roles')->where('slug', $roleSlug)->value('id');
            if (! $roleId) {
                continue;
            }

            $slugs = $roleSlug === 'super-admin'
                ? $actions
                : ['view', 'create', 'edit', 'print', 'approve'];

            foreach ($slugs as $action) {
                $permissionId = DB::table('permissions')->where('slug', 'commission_invoices.'.$action)->value('id');
                if ($permissionId) {
                    DB::table('role_permissions')->updateOrInsert(
                        ['role_id' => $roleId, 'permission_id' => $permissionId],
                        []
                    );
                }
            }
        }
    }

    public function down(): void
    {
        $permissionIds = DB::table('permissions')->where('module', 'commission_invoices')->pluck('id');
        if ($permissionIds->isNotEmpty()) {
            DB::table('role_permissions')->whereIn('permission_id', $permissionIds)->delete();
            DB::table('permissions')->whereIn('id', $permissionIds)->delete();
        }

        DB::table('number_series')->where('document_type', 'commission_invoice')->delete();

        Schema::dropIfExists('commission_invoice_tax_summary');
        Schema::dropIfExists('commission_invoice_items');
        Schema::dropIfExists('commission_invoices');
    }
};
