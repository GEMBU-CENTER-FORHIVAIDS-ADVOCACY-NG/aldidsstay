<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('guest_id')->nullable()->constrained()->nullOnDelete();
            $table->char('currency', 3)->default('NGN');
            $table->decimal('balance', 15, 2)->default(0);
            $table->string('status', 15)->default('active');
            $table->string('pin_hash', 255)->nullable();
            $table->unsignedSmallInteger('pin_attempts')->default(0);
            $table->timestamp('locked_until')->nullable();

            $table->timestamps();

            $table->unique(['team_id', 'user_id'], 'wallets_team_user_unique');
            $table->unique(['team_id', 'guest_id'], 'wallets_team_guest_unique');
            $table->index(['team_id', 'status'], 'wallets_team_status_index');
        });

        Schema::create('wallet_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('wallet_id')->constrained()->cascadeOnDelete();
            $table->string('type', 10);
            $table->string('category', 20);
            $table->decimal('amount', 15, 2);
            $table->decimal('balance_before', 15, 2);
            $table->decimal('balance_after', 15, 2);
            $table->string('reference', 60)->unique();
            $table->string('source_type', 100)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('description', 255)->nullable();
            $table->json('meta')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index(['team_id', 'wallet_id'], 'wallet_transactions_team_wallet_index');
            $table->index(['team_id', 'category'], 'wallet_transactions_team_category_index');
            $table->index(['wallet_id', 'created_at'], 'wallet_transactions_wallet_date_index');
        });

        Schema::create('wallet_topups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('wallet_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('amount', 15, 2);
            $table->decimal('bonus_amount', 15, 2)->default(0);
            $table->string('status', 20)->default('pending');

            $table->timestamps();

            $table->index(['team_id', 'wallet_id'], 'wallet_topups_team_wallet_index');
        });

        Schema::create('wallet_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('wallet_id')->constrained()->cascadeOnDelete();
            $table->string('type', 10);
            $table->decimal('amount', 15, 2);
            $table->text('reason');
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 15)->default('pending');

            $table->timestamps();

            $table->index(['team_id', 'status'], 'wallet_adjustments_team_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_adjustments');
        Schema::dropIfExists('wallet_topups');
        Schema::dropIfExists('wallet_transactions');
        Schema::dropIfExists('wallets');
    }
};
