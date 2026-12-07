<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Financials (Laravel-owned tables; the POS sales tables are not changed).
 *
 * The ledger is built from:
 *  - sales (+ total on the sale date) and cancelled/refunded sales (− total on the refund date), from the POS tables,
 *    so register sales recorded by the Windows app are always included;
 *  - pos_fin_adjustments: income and expense adjustments entered by hand.
 *
 * Nothing is ever deleted. Cancelling an adjustment adds a reversal row (opposite amount, reverses_id → original)
 * and stamps the original with cancelled_at. Cancelling an order marks the sale refunded (stock goes back)
 * and adds a pos_sale_cancellations row with who, why and when.
 *
 * Idempotency: every form posts a client_ref; a repeated request with the same client_ref returns the first result.
 * A reversal is unique per original (reverses_id) and a cancellation is unique per sale (sale_number).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_fin_adjustments', function (Blueprint $t) {
            $t->id();
            $t->string('code', 20)->nullable()->unique();          // ADJ-00001, set right after insert
            $t->string('side', 10);                                 // income | expense (a reversal keeps its original's side)
            $t->boolean('is_reversal')->default(false);
            $t->bigInteger('amount_cents');                         // signed effect on the balance: + money in, − money out
            $t->date('entry_date')->index();
            $t->string('category', 60)->default('');
            $t->string('tender', 20)->default('');
            $t->string('channel', 40)->default('');
            $t->string('description', 500)->default('');
            $t->foreignId('reverses_id')->nullable()->unique()->constrained('pos_fin_adjustments');
            $t->timestamp('cancelled_at')->nullable();
            $t->string('cancel_reason', 500)->default('');
            $t->string('client_ref', 64)->nullable()->unique();
            $t->unsignedBigInteger('staff_id')->nullable();
            $t->string('staff_name', 100)->default('');
            $t->timestamps();
        });

        Schema::create('pos_sale_cancellations', function (Blueprint $t) {
            $t->id();
            $t->integer('sale_number')->unique();
            $t->bigInteger('amount_cents');                         // the sale total that was reversed
            $t->string('reason', 500)->default('');
            $t->string('client_ref', 64)->nullable()->unique();
            $t->unsignedBigInteger('staff_id')->nullable();
            $t->string('staff_name', 100)->default('');
            $t->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_sale_cancellations');
        Schema::dropIfExists('pos_fin_adjustments');
    }
};
