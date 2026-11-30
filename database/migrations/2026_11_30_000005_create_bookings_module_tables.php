<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->string('reference', 30);
            $table->foreignId('guest_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('room_id')->constrained()->restrictOnDelete();
            $table->date('check_in');
            $table->date('check_out');
            $table->unsignedSmallInteger('adults')->default(1);
            $table->unsignedSmallInteger('children')->default(0);
            $table->decimal('subtotal', 12, 2)->default(0);
            $table->decimal('discount', 12, 2)->default(0);
            $table->decimal('tax', 12, 2)->default(0);
            $table->decimal('service_charge', 12, 2)->default(0);
            $table->decimal('total', 12, 2)->default(0);
            $table->decimal('deposit_paid', 12, 2)->default(0);
            $table->string('status', 20)->default('pending');
            $table->string('source', 20)->default('online');
            $table->text('notes')->nullable();
            $table->text('internal_notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('checked_in_at')->nullable();
            $table->timestamp('checked_out_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();

            $table->timestamps();

            $table->unique(['team_id', 'reference'], 'bookings_team_reference_unique');
            $table->index(['team_id', 'status'], 'bookings_team_status_index');
            $table->index(['team_id', 'check_in'], 'bookings_team_check_in_index');
            $table->index(['team_id', 'check_out'], 'bookings_team_check_out_index');
            $table->index(['team_id', 'guest_id'], 'bookings_team_guest_index');
            $table->index(['team_id', 'user_id'], 'bookings_team_user_index');
        });

        Schema::create('booking_charges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->string('description', 200);
            $table->decimal('amount', 12, 2);
            $table->string('source', 20)->default('other');
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();

            $table->index(['team_id', 'booking_id'], 'booking_charges_team_booking_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_charges');
        Schema::dropIfExists('bookings');
    }
};
