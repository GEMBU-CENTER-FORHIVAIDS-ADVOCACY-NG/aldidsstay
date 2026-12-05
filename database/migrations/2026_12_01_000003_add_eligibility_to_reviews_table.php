<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reviews', function (Blueprint $table) {
            $table->foreignId('booking_id')->nullable()->after('guest_id')->constrained()->nullOnDelete();
            $table->foreignId('order_id')->nullable()->after('booking_id')->constrained()->nullOnDelete();
            $table->string('author_email', 120)->nullable()->after('author_name');

            $table->unique(['team_id', 'booking_id'], 'reviews_team_booking_unique');
            $table->unique(['team_id', 'order_id'], 'reviews_team_order_unique');
        });
    }

    public function down(): void
    {
        Schema::table('reviews', function (Blueprint $table) {
            $table->dropUnique('reviews_team_booking_unique');
            $table->dropUnique('reviews_team_order_unique');
            $table->dropConstrainedForeignId('booking_id');
            $table->dropConstrainedForeignId('order_id');
            $table->dropColumn('author_email');
        });
    }
};
