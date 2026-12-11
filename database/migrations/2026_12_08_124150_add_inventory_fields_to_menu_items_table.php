<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('menu_items', function (Blueprint $table) {
            $table->boolean('track_stock')->default(false)->after('is_available');
            $table->decimal('stock_quantity', 12, 3)->nullable()->after('track_stock');
            $table->decimal('low_stock_threshold', 12, 3)->nullable()->after('stock_quantity');
        });
    }

    public function down(): void
    {
        Schema::table('menu_items', function (Blueprint $table) {
            $table->dropColumn(['track_stock', 'stock_quantity', 'low_stock_threshold']);
        });
    }
};
