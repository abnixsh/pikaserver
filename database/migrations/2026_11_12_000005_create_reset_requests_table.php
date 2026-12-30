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
        Schema::create('reset_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('license_id')->constrained('licenses')->cascadeOnDelete();
            $table->foreignId('application_id')->constrained('applications')->cascadeOnDelete();
            $table->unsignedBigInteger('old_enrollment_id')->nullable();
            $table->unsignedBigInteger('consumed_enrollment_id')->nullable();
            $table->string('status', 32)->default('PENDING')->index();
            $table->string('source', 24)->default('TELEGRAM');
            $table->string('requester_telegram_id', 64)->nullable()->index();
            $table->string('requester_telegram_username', 128)->nullable();
            $table->string('requester_chat_id', 64)->nullable();
            $table->text('reason')->nullable();
            $table->string('target_installation_uuid', 128)->nullable();
            $table->string('reset_token_hash', 64)->nullable()->index();
            $table->text('reset_token_encrypted')->nullable();
            $table->json('old_device_snapshot')->nullable();
            $table->unsignedBigInteger('reviewed_by_user_id')->nullable();
            $table->string('reviewed_by_telegram_id', 64)->nullable();
            $table->string('reviewed_by_label', 128)->nullable();
            $table->text('review_note')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('reset_requests');
    }
};
