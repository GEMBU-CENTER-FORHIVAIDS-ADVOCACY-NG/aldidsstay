<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wallets', function (Blueprint $table): void {
            $table->dropColumn(['pin_hash', 'pin_attempts', 'locked_until']);
        });
    }

    public function down(): void
    {
        Schema::table('wallets', function (Blueprint $table): void {
            $table->string('pin_hash', 255)->nullable();
            $table->unsignedSmallInteger('pin_attempts')->default(0);
            $table->timestamp('locked_until')->nullable();
        });
    }
};
