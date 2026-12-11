<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wallets', function (Blueprint $table) {
            $table->foreignId('customer_id')->nullable()->after('guest_id')->constrained()->nullOnDelete();
            $table->unique(['team_id', 'customer_id'], 'wallets_team_customer_unique');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('customer_id')->nullable()->after('guest_id')->constrained()->nullOnDelete();
            $table->index(['team_id', 'customer_id'], 'orders_team_customer_index');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex('orders_team_customer_index');
            $table->dropConstrainedForeignId('customer_id');
        });

        Schema::table('wallets', function (Blueprint $table) {
            $table->dropUnique('wallets_team_customer_unique');
            $table->dropConstrainedForeignId('customer_id');
        });
    }
};
