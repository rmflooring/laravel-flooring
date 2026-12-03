<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * po_notes is a rich-text field (HTML), so 255 chars runs out fast — pasting a
 * product SKU from a supplier website brought ~800 chars of inline styling and
 * the estimate save 500'd (estimates 238/239, 2026-12-03). The other note
 * columns, and purchase_order_items.po_notes, are already TEXT.
 */
return new class extends Migration
{
    private array $tables = ['estimate_items', 'sale_items', 'sale_change_order_items'];

    public function up(): void
    {
        foreach ($this->tables as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->text('po_notes')->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        foreach ($this->tables as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->string('po_notes', 255)->nullable()->change();
            });
        }
    }
};
