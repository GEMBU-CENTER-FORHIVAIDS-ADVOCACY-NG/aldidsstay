<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offers', function (Blueprint $table) {
            $table->string('code', 50)->nullable()->after('slug');
            $table->string('discount_type', 20)->default('percent')->after('discount_percent');
            $table->decimal('discount_amount', 12, 2)->nullable()->after('discount_type');
            $table->decimal('min_total', 12, 2)->nullable()->after('discount_amount');
            $table->decimal('max_discount', 12, 2)->nullable()->after('min_total');
            $table->unsignedInteger('max_uses')->nullable()->after('max_discount');
            $table->unsignedInteger('used_count')->default(0)->after('max_uses');

            $table->unique(['team_id', 'code'], 'offers_team_code_unique');
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->foreignId('offer_id')->nullable()->after('room_id')->constrained('offers')->nullOnDelete();
            $table->string('promo_code', 50)->nullable()->after('discount');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('offer_id');
            $table->dropColumn('promo_code');
        });

        Schema::table('offers', function (Blueprint $table) {
            $table->dropUnique('offers_team_code_unique');
            $table->dropColumn([
                'code', 'discount_type', 'discount_amount', 'min_total',
                'max_discount', 'max_uses', 'used_count',
            ]);
        });
    }
};
