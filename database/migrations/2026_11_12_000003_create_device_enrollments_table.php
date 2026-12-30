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
        Schema::create('device_enrollments', function (Blueprint $table) {
            $table->id();
            $table->string('enrollment_id', 64)->unique();
            $table->foreignId('license_id')->constrained('licenses')->cascadeOnDelete();
            $table->foreignId('application_id')->constrained('applications')->cascadeOnDelete();
            $table->string('installation_uuid', 128)->index();
            $table->text('public_key');
            $table->string('public_key_fingerprint', 64)->index();
            $table->string('key_algorithm', 32)->default('ECDSA_P256');
            $table->boolean('is_hardware_backed')->default(false);
            $table->boolean('is_virtual_env')->default(false);
            $table->string('android_id', 128)->nullable();
            $table->string('device_model', 128)->nullable();
            $table->string('android_version', 64)->nullable();
            $table->string('app_version', 64)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('country', 100)->nullable();
            $table->string('isp', 150)->nullable();
            $table->string('status', 24)->default('ACTIVE')->index();
            $table->timestamp('enrolled_at')->nullable();
            $table->timestamp('last_verified_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->string('revoke_reason', 255)->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('device_enrollments');
    }
};
