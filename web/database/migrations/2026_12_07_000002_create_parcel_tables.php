<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Parcel tracking (Laravel-owned tables, the Windows app does not use them).
 *
 * Nycah sends stock to external sellers on consignment, with no price: a parcel lists the items and
 * quantities sent. Sending takes the pieces out of stock (stock_movements reason "parcel", reference =
 * parcel code), a return puts pieces back ("parcel return"), and cancelling puts back whatever the seller
 * still had ("parcel cancelled"). Lines keep a copy of the item's name/size/colour, like sale lines,
 * so a parcel still reads correctly after the item is edited or deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_sellers', function (Blueprint $t) {
            $t->id();
            $t->string('name', 150);
            $t->string('contact_person', 150)->default('');
            $t->string('phone', 60)->default('');
            $t->string('email', 150)->default('');
            $t->string('address', 500)->default('');
            $t->string('platform', 100)->default('');   // where they sell: shop, Shopee, Instagram, market stall…
            $t->text('notes')->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
        });

        Schema::create('pos_parcels', function (Blueprint $t) {
            $t->id();
            $t->string('code', 20)->nullable()->unique();     // PCL-00001, set right after insert
            $t->foreignId('seller_id')->constrained('pos_sellers');
            $t->date('sent_on')->index();
            $t->string('courier', 100)->default('');
            $t->string('tracking_no', 100)->default('');
            $t->string('status', 20)->default('in_transit');  // in_transit | delivered | cancelled
            $t->date('delivered_on')->nullable();
            $t->timestamp('cancelled_at')->nullable();
            $t->string('note', 500)->default('');
            $t->unsignedBigInteger('staff_id')->nullable();
            $t->string('staff_name', 100)->default('');
            $t->timestamps();
            $t->index(['seller_id', 'sent_on']);
        });

        Schema::create('pos_parcel_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('parcel_id')->constrained('pos_parcels')->cascadeOnDelete();
            $t->char('product_id', 32)->index();
            $t->string('barcode', 64)->default('');
            $t->string('name', 200)->default('');
            $t->string('category', 100)->default('');
            $t->string('size', 40)->default('');
            $t->string('color', 60)->default('');
            $t->integer('quantity');
            $t->integer('returned')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_parcel_lines');
        Schema::dropIfExists('pos_parcels');
        Schema::dropIfExists('pos_sellers');
    }
};
