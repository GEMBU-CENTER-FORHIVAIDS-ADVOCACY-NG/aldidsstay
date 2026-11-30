<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teams', function (Blueprint $table) {
            $table->text('description')->nullable()->after('slug');
            $table->string('logo_path', 255)->nullable()->after('description');
            $table->string('cover_path', 255)->nullable()->after('logo_path');
            $table->string('address', 255)->nullable()->after('cover_path');
            $table->string('city', 100)->nullable()->after('address');
            $table->string('state', 100)->nullable()->after('city');
            $table->string('country', 100)->nullable()->after('state');
            $table->string('phone', 30)->nullable()->after('country');
            $table->string('email', 120)->nullable()->after('phone');
            $table->string('website', 255)->nullable()->after('email');
            $table->string('timezone', 60)->default('Africa/Lagos')->after('website');
            $table->char('currency', 3)->default('NGN')->after('timezone');
            $table->unsignedTinyInteger('star_rating')->nullable()->after('currency');
            $table->string('status', 20)->default('active')->after('star_rating');
            $table->decimal('tax_percent', 5, 2)->default(0)->after('status');
            $table->decimal('service_charge_percent', 5, 2)->default(0)->after('tax_percent');
            $table->time('check_in_time')->default('14:00:00')->after('service_charge_percent');
            $table->time('check_out_time')->default('12:00:00')->after('check_in_time');
            $table->text('policies')->nullable()->after('check_out_time');
            $table->string('seo_title', 255)->nullable()->after('policies');
            $table->string('seo_description', 500)->nullable()->after('seo_title');
            $table->string('primary_color', 20)->nullable()->after('seo_description');
            $table->boolean('is_public')->default(false)->after('status');

            $table->index(['status', 'is_public'], 'teams_status_public_index');
        });
    }

    public function down(): void
    {
        Schema::table('teams', function (Blueprint $table) {
            $table->dropIndex('teams_status_public_index');
            $table->dropColumn([
                'description', 'logo_path', 'cover_path', 'address', 'city', 'state',
                'country', 'phone', 'email', 'website', 'timezone', 'currency',
                'star_rating', 'status', 'tax_percent', 'service_charge_percent',
                'check_in_time', 'check_out_time', 'policies', 'seo_title',
                'seo_description', 'primary_color', 'is_public',
            ]);
        });
    }
};
