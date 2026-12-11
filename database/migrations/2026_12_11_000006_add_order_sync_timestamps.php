<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('synced_from_online_at')->nullable()->after('updated_at');
            $table->timestamp('pushed_online_at')->nullable()->after('synced_from_online_at');
        });

        // Existing rows predate push sync: treat them as already-known
        // (pulled) so only orders created/changed after this migration are
        // candidates for pushing to the online copy.
        DB::table('orders')->whereNull('synced_from_online_at')
            ->update([
                'synced_from_online_at' => DB::raw('updated_at'),
                'pushed_online_at' => DB::raw('updated_at'),
            ]);
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['synced_from_online_at', 'pushed_online_at']);
        });
    }
};
