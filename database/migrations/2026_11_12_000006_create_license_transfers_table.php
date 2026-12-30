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
        Schema::create('license_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('license_id')->constrained('licenses')->cascadeOnDelete();
            $table->foreignId('application_id')->constrained('applications')->cascadeOnDelete();
            $table->unsignedBigInteger('reset_request_id')->nullable()->index();
            $table->unsignedBigInteger('from_enrollment_id')->nullable();
            $table->unsignedBigInteger('to_enrollment_id')->nullable();
            $table->json('from_device_snapshot')->nullable();
            $table->json('to_device_snapshot')->nullable();
            $table->string('approved_by', 128)->nullable();
            $table->unsignedInteger('reset_number')->default(1);
            $table->string('status', 32)->default('AWAITING_ACTIVATION')->index();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('license_transfers');
    }
};
