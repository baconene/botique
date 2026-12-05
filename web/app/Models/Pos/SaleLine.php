<?php

namespace App\Models\Pos;

use Illuminate\Database\Eloquent\Model;

class SaleLine extends Model
{
    protected $table = 'sale_lines';

    public $timestamps = false;

    protected $guarded = [];

    /** unit_cost stays out of API/JSON responses: the API contract is unchanged and cashiers never see costs. */
    protected $hidden = ['id', 'sale_number', 'unit_cost'];

    protected function casts(): array
    {
        return [
            'line_no' => 'integer',
            'unit_price' => 'decimal:2',
            'quantity' => 'integer',
            'unit_cost' => 'decimal:2',
        ];
    }
}
