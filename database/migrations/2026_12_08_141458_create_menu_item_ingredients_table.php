<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('menu_item_ingredients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('menu_item_id')->constrained('menu_items')->cascadeOnDelete();
            $table->foreignId('inventory_item_id')->constrained('inventory_items')->cascadeOnDelete();
            $table->decimal('quantity', 12, 3); // consumption per 1 menu item unit
            $table->timestamps();

            $table->unique(['menu_item_id', 'inventory_item_id']);
        });

        // Backfill existing single-link menu item deductions.
        $rows = DB::table('menu_items')
            ->whereNotNull('inventory_item_id')
            ->whereNotNull('inventory_consumption')
            ->get(['id', 'inventory_item_id', 'inventory_consumption']);

        $now = now();
        foreach ($rows as $row) {
            DB::table('menu_item_ingredients')->insertOrIgnore([
                'menu_item_id' => $row->id,
                'inventory_item_id' => $row->inventory_item_id,
                'quantity' => $row->inventory_consumption,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_item_ingredients');
    }
};
