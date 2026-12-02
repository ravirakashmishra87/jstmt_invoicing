<?php

namespace App\Models;

use App\Traits\Auditable;
use Database\Factories\CommissionInvoiceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class CommissionInvoice extends Model
{
    /** @use HasFactory<CommissionInvoiceFactory> */
    use Auditable, HasFactory, SoftDeletes;

    protected $fillable = [
        'commission_invoice_number', 'invoice_date', 'financial_year_id', 'supplier_id', 'source_invoice_id',
        'vendor_name', 'vendor_address', 'vendor_gstin', 'vendor_state', 'vendor_state_code', 'vendor_contact',
        'place_of_supply', 'place_of_supply_code', 'tax_type', 'sale_reference', 'customer_name_on_sale',
        'sale_amount', 'commission_percent', 'commission_amount', 'subtotal', 'discount_amount',
        'taxable_amount', 'cgst_amount', 'sgst_amount', 'igst_amount', 'round_off', 'grand_total',
        'amount_in_words', 'tax_amount_in_words', 'currency_code', 'reverse_charge', 'supply_type',
        'status', 'issued_at', 'notes', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'invoice_date' => 'date',
            'issued_at' => 'datetime',
            'sale_amount' => 'decimal:2',
            'commission_percent' => 'decimal:4',
            'commission_amount' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'taxable_amount' => 'decimal:2',
            'cgst_amount' => 'decimal:2',
            'sgst_amount' => 'decimal:2',
            'igst_amount' => 'decimal:2',
            'round_off' => 'decimal:2',
            'grand_total' => 'decimal:2',
            'reverse_charge' => 'boolean',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function sourceInvoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'source_invoice_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(CommissionInvoiceItem::class)->orderBy('sr_no');
    }

    public function taxSummary(): HasMany
    {
        return $this->hasMany(CommissionInvoiceTaxSummary::class);
    }

    public function isEditable(): bool
    {
        return $this->status === 'draft';
    }
}
