<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->decimal('tip', 12, 2)->default(0)->after('service_charge');
        });

        Schema::table('menu_items', function (Blueprint $table) {
            $table->string('station', 30)->default('kitchen')->after('preparation_time');
            $table->string('barcode', 60)->nullable()->after('station');
            $table->unique(['team_id', 'barcode'], 'menu_items_team_barcode_unique');
        });

        Schema::create('room_rate_overrides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('room_type_id')->constrained()->cascadeOnDelete();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->decimal('nightly_rate', 12, 2);
            $table->string('label', 100)->nullable();
            $table->timestamps();

            $table->index(['team_id', 'room_type_id', 'starts_on', 'ends_on'], 'rate_overrides_range_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('room_rate_overrides');

        Schema::table('menu_items', function (Blueprint $table) {
            $table->dropUnique('menu_items_team_barcode_unique');
            $table->dropColumn(['station', 'barcode']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('tip');
        });
    }
};
