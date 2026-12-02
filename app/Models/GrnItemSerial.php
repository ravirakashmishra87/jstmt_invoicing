<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GrnItemSerial extends Model
{
    protected $fillable = [
        'grn_item_id', 'serial_number',
    ];

    public function item(): BelongsTo
    {
        return $this->belongsTo(GrnItem::class, 'grn_item_id');
    }
}
