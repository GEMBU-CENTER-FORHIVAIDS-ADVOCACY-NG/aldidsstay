<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_gateways', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 20);
            $table->string('mode', 10)->default('test');
            $table->boolean('is_enabled')->default(false);
            $table->boolean('is_default')->default(false);
            $table->text('public_key')->nullable();
            $table->text('secret_key')->nullable();
            $table->text('webhook_secret')->nullable();
            $table->text('encryption_key')->nullable();
            $table->json('extra')->nullable();

            $table->timestamps();

            $table->unique(['team_id', 'provider', 'mode'], 'payment_gateways_team_provider_mode_unique');
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->string('reference', 40);
            $table->string('payable_type', 100)->nullable();
            $table->unsignedBigInteger('payable_id')->nullable();
            $table->foreignId('payment_gateway_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider', 20)->nullable();
            $table->string('gateway_reference', 100)->nullable();
            $table->decimal('amount', 12, 2);
            $table->decimal('fee', 12, 2)->default(0);
            $table->char('currency', 3)->default('NGN');
            $table->string('status', 20)->default('pending');
            $table->string('channel', 20)->default('online');
            $table->string('method', 20)->nullable();
            $table->json('raw_response')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();

            $table->unique(['team_id', 'reference'], 'payments_team_reference_unique');
            $table->index(['team_id', 'status'], 'payments_team_status_index');
            $table->index(['team_id', 'provider'], 'payments_team_provider_index');
            $table->index(['team_id', 'payable_type', 'payable_id'], 'payments_team_payable_index');
        });

        Schema::create('payment_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 20);
            $table->string('event_id', 100);
            $table->json('payload');
            $table->boolean('signature_valid')->default(false);
            $table->timestamp('processed_at')->nullable();
            $table->text('error')->nullable();

            $table->timestamps();

            $table->unique(['team_id', 'provider', 'event_id'], 'webhook_events_team_event_unique');
        });

        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payment_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->text('reason');
            $table->string('status', 20)->default('pending');
            $table->string('gateway_reference', 100)->nullable();
            $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('processed_at')->nullable();

            $table->timestamps();

            $table->index(['team_id', 'payment_id'], 'refunds_team_payment_index');
            $table->index(['team_id', 'status'], 'refunds_team_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('refunds');
        Schema::dropIfExists('payment_webhook_events');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('payment_gateways');
    }
};
