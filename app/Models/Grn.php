<?php

namespace App\Models;

use App\Traits\Auditable;
use Database\Factories\GrnFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Grn extends Model
{
    /** @use HasFactory<GrnFactory> */
    use Auditable, HasFactory, SoftDeletes;

    protected $fillable = [
        'grn_number', 'grn_date', 'financial_year_id', 'supplier_id', 'warehouse_id',
        'supplier_invoice_number', 'supplier_invoice_date', 'subtotal', 'status', 'issued_at',
        'notes', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'grn_date' => 'date',
            'supplier_invoice_date' => 'date',
            'issued_at' => 'datetime',
            'subtotal' => 'decimal:2',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function financialYear(): BelongsTo
    {
        return $this->belongsTo(FinancialYear::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(GrnItem::class)->orderBy('sr_no');
    }

    public function isEditable(): bool
    {
        return $this->status === 'draft';
    }
}
