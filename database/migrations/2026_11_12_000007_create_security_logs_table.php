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
        Schema::create('security_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('application_id')->nullable()->index();
            $table->unsignedBigInteger('license_id')->nullable()->index();
            $table->unsignedBigInteger('enrollment_id')->nullable();
            $table->string('event_type', 64)->index();
            $table->string('severity', 16)->default('INFO')->index();
            $table->string('actor', 128)->nullable();
            $table->string('installation_uuid', 128)->nullable();
            $table->string('android_id', 128)->nullable();
            $table->string('device_model', 128)->nullable();
            $table->string('android_version', 64)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('message');
            $table->json('context')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('security_logs');
    }
};
