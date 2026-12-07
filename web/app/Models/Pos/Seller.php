<?php

namespace App\Models\Pos;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** External seller who receives Nycah stock on consignment (Laravel-owned pos_sellers table). */
class Seller extends Model
{
    protected $table = 'pos_sellers';

    protected $fillable = ['name', 'contact_person', 'phone', 'email', 'address', 'platform', 'notes', 'active'];

    protected $attributes = [
        'contact_person' => '', 'phone' => '', 'email' => '', 'address' => '', 'platform' => '', 'active' => true,
    ];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function parcels(): HasMany
    {
        return $this->hasMany(Parcel::class, 'seller_id');
    }
}
