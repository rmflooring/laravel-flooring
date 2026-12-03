<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One packing list per delivery (partial or full) instead of one per pick ticket.
 * Each packing list keeps a snapshot of what went out on that trip.
 * Packing lists made before this have no items and keep showing the pick
 * ticket's running delivered totals.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('packing_lists', function (Blueprint $table) {
            $table->dateTime('delivered_at')->nullable()->after('received_company');
        });

        Schema::create('packing_list_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('packing_list_id')->constrained('packing_lists')->cascadeOnDelete();
            $table->foreignId('pick_ticket_item_id')->nullable()->constrained('pick_ticket_items')->nullOnDelete();
            $table->string('item_name');
            $table->string('unit')->nullable();
            $table->decimal('quantity', 12, 2);                       // delivered on this trip
            $table->decimal('previously_delivered', 12, 2)->default(0); // delivered on earlier trips
            $table->decimal('ordered_qty', 12, 2)->default(0);        // pick ticket line qty at the time
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('packing_list_items');

        Schema::table('packing_lists', function (Blueprint $table) {
            $table->dropColumn('delivered_at');
        });
    }
};
