<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('grns', function (Blueprint $table) {
            $table->id();
            $table->string('grn_number')->unique();
            $table->date('grn_date');
            $table->foreignId('financial_year_id')->nullable()->constrained('financial_years')->nullOnDelete();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->string('supplier_invoice_number')->nullable();
            $table->date('supplier_invoice_date')->nullable();
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->string('status', 30)->default('draft');
            $table->timestamp('issued_at')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('grn_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('grn_id')->constrained('grns')->cascadeOnDelete();
            $table->unsignedInteger('sr_no')->default(1);
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->string('product_name')->nullable();
            $table->string('sku')->nullable();
            $table->string('uom')->nullable();
            $table->decimal('quantity', 15, 4)->default(1);
            $table->decimal('unit_cost', 15, 4)->default(0);
            $table->decimal('amount', 15, 2)->default(0);
            $table->string('remarks')->nullable();
            $table->timestamps();
        });

        Schema::create('grn_item_serials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('grn_item_id')->constrained('grn_items')->cascadeOnDelete();
            $table->string('serial_number');
            $table->timestamps();

            $table->unique(['grn_item_id', 'serial_number']);
        });

        $now = now();
        DB::table('number_series')->updateOrInsert(
            ['document_type' => 'grn'],
            [
                'prefix' => 'GRN',
                'suffix' => '',
                'format_pattern' => 'GRN/{FY}/{SEQ}',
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
                ['slug' => 'grns.'.$action],
                [
                    'module' => 'grns',
                    'action' => $action,
                    'name' => 'GRNs '.str_replace('_', ' ', $action),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]
            );
        }

        foreach (['super-admin', 'purchase', 'store-dispatch'] as $roleSlug) {
            $roleId = DB::table('roles')->where('slug', $roleSlug)->value('id');
            if (! $roleId) {
                continue;
            }

            $slugs = $roleSlug === 'super-admin'
                ? $actions
                : ['view', 'create', 'edit', 'approve', 'print'];

            foreach ($slugs as $action) {
                $permissionId = DB::table('permissions')->where('slug', 'grns.'.$action)->value('id');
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
        $permissionIds = DB::table('permissions')->where('module', 'grns')->pluck('id');
        if ($permissionIds->isNotEmpty()) {
            DB::table('role_permissions')->whereIn('permission_id', $permissionIds)->delete();
            DB::table('permissions')->whereIn('id', $permissionIds)->delete();
        }

        DB::table('number_series')->where('document_type', 'grn')->delete();

        Schema::dropIfExists('grn_item_serials');
        Schema::dropIfExists('grn_items');
        Schema::dropIfExists('grns');
    }
};
