<?php

namespace App\Models\Pos;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One item on a parcel; keeps a copy of the item's details (Laravel-owned pos_parcel_lines table). */
class ParcelLine extends Model
{
    public $timestamps = false;

    protected $table = 'pos_parcel_lines';

    protected $fillable = ['parcel_id', 'product_id', 'barcode', 'name', 'category', 'size', 'color', 'quantity', 'returned'];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'returned' => 'integer'];
    }

    public function parcel(): BelongsTo
    {
        return $this->belongsTo(Parcel::class, 'parcel_id');
    }

    /** Pieces the seller still holds from this line (sent − returned). */
    public function withSeller(): int
    {
        return max(0, $this->quantity - $this->returned);
    }

    public function variant(): string
    {
        return trim($this->size.' / '.$this->color, ' /');
    }
}
