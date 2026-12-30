<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->unsignedInteger('default_max_resets')->default(3)->after('license_count');
            $table->unsignedInteger('reset_token_ttl_hours')->default(24)->after('default_max_resets');
            $table->boolean('lock_on_device_mismatch')->default(false)->after('reset_token_ttl_hours');
            $table->unsignedInteger('offline_grace_hours')->default(24)->after('lock_on_device_mismatch');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->dropColumn([
                'default_max_resets',
                'reset_token_ttl_hours',
                'lock_on_device_mismatch',
                'offline_grace_hours',
            ]);
        });
    }
};
