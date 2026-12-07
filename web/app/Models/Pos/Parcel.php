<?php

namespace App\Models\Pos;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Stock sent to an external seller (Laravel-owned pos_parcels table). */
class Parcel extends Model
{
    public const STATUSES = ['in_transit' => 'In transit', 'delivered' => 'Delivered', 'cancelled' => 'Cancelled'];

    protected $table = 'pos_parcels';

    protected $fillable = ['seller_id', 'sent_on', 'courier', 'tracking_no', 'status', 'delivered_on', 'note', 'staff_id', 'staff_name'];

    protected $attributes = ['courier' => '', 'tracking_no' => '', 'status' => 'in_transit', 'note' => '', 'staff_name' => ''];

    protected function casts(): array
    {
        return ['sent_on' => 'date', 'delivered_on' => 'date', 'cancelled_at' => 'datetime'];
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(Seller::class, 'seller_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(ParcelLine::class, 'parcel_id');
    }

    public static function codeFor(int $id): string
    {
        return 'PCL-'.str_pad((string) $id, 5, '0', STR_PAD_LEFT);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst($this->status);
    }

    public function isCancelled(): bool
    {
        return $this->status === 'cancelled';
    }

    public function getRouteKeyName(): string
    {
        return 'code';
    }
}
