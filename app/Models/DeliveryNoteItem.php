<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['delivery_note_id', 'description', 'quantity', 'unit', 'item_snapshot'])]
class DeliveryNoteItem extends Model
{
    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'item_snapshot' => 'array',
        ];
    }

    /** @return BelongsTo<DeliveryNote, $this> */
    public function deliveryNote(): BelongsTo
    {
        return $this->belongsTo(DeliveryNote::class);
    }
}
