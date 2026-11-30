<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('room_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('slug', 140);
            $table->text('description')->nullable();
            $table->decimal('base_price', 12, 2);
            $table->unsignedSmallInteger('capacity')->default(2);
            $table->string('bed_type', 50)->nullable();
            $table->unsignedSmallInteger('size')->nullable();
            $table->json('amenities')->nullable();
            $table->boolean('is_active')->default(true);

            $table->timestamps();

            $table->unique(['team_id', 'slug'], 'room_types_team_slug_unique');
            $table->index(['team_id', 'is_active'], 'room_types_team_active_index');
        });

        Schema::create('rooms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('room_type_id')->constrained()->cascadeOnDelete();
            $table->string('number', 20);
            $table->string('floor', 10)->nullable();
            $table->string('status', 20)->default('available');
            $table->text('notes')->nullable();

            $table->timestamps();

            $table->unique(['team_id', 'number'], 'rooms_team_number_unique');
            $table->index(['team_id', 'status'], 'rooms_team_status_index');
        });

        Schema::create('room_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('room_type_id')->constrained()->cascadeOnDelete();
            $table->string('path', 255);
            $table->unsignedSmallInteger('sort_order')->default(0);

            $table->timestamps();

            $table->index(['team_id', 'room_type_id'], 'room_images_room_type_index');
        });

        Schema::create('amenities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('slug', 120);
            $table->string('icon', 100)->nullable();

            $table->timestamps();

            $table->unique(['team_id', 'slug'], 'amenities_team_slug_unique');
        });

        Schema::create('amenity_room_type', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('amenity_id')->constrained()->cascadeOnDelete();
            $table->foreignId('room_type_id')->constrained()->cascadeOnDelete();

            $table->timestamps();

            $table->unique(['team_id', 'amenity_id', 'room_type_id'], 'amenity_room_type_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('amenity_room_type');
        Schema::dropIfExists('amenities');
        Schema::dropIfExists('room_images');
        Schema::dropIfExists('rooms');
        Schema::dropIfExists('room_types');
    }
};
