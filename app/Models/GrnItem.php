<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GrnItem extends Model
{
    protected $fillable = [
        'grn_id', 'sr_no', 'product_id', 'product_name', 'sku', 'uom',
        'quantity', 'unit_cost', 'amount', 'remarks',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'unit_cost' => 'decimal:4',
            'amount' => 'decimal:2',
        ];
    }

    public function grn(): BelongsTo
    {
        return $this->belongsTo(Grn::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function serials(): HasMany
    {
        return $this->hasMany(GrnItemSerial::class);
    }

    public function label(): string
    {
        return $this->product_name ?: ($this->sku ?: 'Line '.$this->sr_no);
    }
}
