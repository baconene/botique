<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Discount details for web POS sales (Laravel-owned; the shared POS tables are not changed).
 *
 *  - pos_sale_discounts: a fixed peso discount on the whole receipt and why it was given, e.g. a channel such as
 *    TikTok paying less than the total ("short payment"). sales.discount_amount already holds the total discount.
 *  - pos_sale_line_discounts: per-item discounts. sale_lines.unit_price holds the price actually charged (so product
 *    reports stay correct); this table keeps the catalogue price it was discounted from, for receipts and reports.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_sale_discounts', function (Blueprint $t) {
            $t->id();
            $t->integer('sale_number')->unique();
            $t->bigInteger('fixed_cents');
            $t->string('reason', 200)->default('');
            $t->string('channel', 40)->default('');
            $t->string('staff_name', 100)->default('');
            $t->timestamp('created_at')->nullable();
        });

        Schema::create('pos_sale_line_discounts', function (Blueprint $t) {
            $t->id();
            $t->integer('sale_number')->index();
            $t->integer('line_no');
            $t->bigInteger('list_cents');      // catalogue price per piece
            $t->bigInteger('unit_cents');      // price charged per piece
            $t->integer('quantity');
            $t->unique(['sale_number', 'line_no']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_sale_line_discounts');
        Schema::dropIfExists('pos_sale_discounts');
    }
};
