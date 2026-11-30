<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('full_name', 150);
            $table->string('phone', 30)->nullable();
            $table->string('email', 120)->nullable();
            $table->string('id_type', 30)->nullable();
            $table->string('id_number', 60)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('nationality', 60)->nullable();
            $table->text('notes')->nullable();
            $table->string('id_photo_path', 255)->nullable();
            $table->boolean('is_active')->default(true);

            $table->timestamps();

            $table->unique(['team_id', 'phone'], 'guests_team_phone_unique');
            $table->index(['team_id', 'email'], 'guests_team_email_index');
            $table->index(['team_id', 'user_id'], 'guests_team_user_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guests');
    }
};
