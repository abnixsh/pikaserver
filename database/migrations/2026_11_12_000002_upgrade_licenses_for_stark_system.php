<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('licenses', function (Blueprint $table) {
            $table->string('status', 32)->default('UNBOUND')->after('license_key')->index();
            $table->unsignedBigInteger('active_enrollment_id')->nullable()->after('application_id')->index();
            $table->unsignedInteger('reset_count')->default(0)->after('is_used');
            $table->unsignedInteger('max_resets')->nullable()->after('reset_count');
            $table->string('pending_reset_token_hash', 64)->nullable()->after('max_resets');
            $table->timestamp('security_locked_at')->nullable()->after('banned_at');
            $table->text('security_lock_reason')->nullable()->after('security_locked_at');
            $table->timestamp('unlocked_at')->nullable()->after('security_lock_reason');
            $table->unsignedBigInteger('unlocked_by')->nullable()->after('unlocked_at');

            $table->index(['application_id', 'license_key'], 'licenses_app_key_idx');
        });

        // Backfill status for any existing licenses
        DB::table('licenses')->where('is_banned', true)->update(['status' => 'BANNED']);
        DB::table('licenses')->where('is_banned', false)->where('is_used', true)->update(['status' => 'ACTIVE']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('licenses', function (Blueprint $table) {
            $table->dropIndex('licenses_app_key_idx');
            $table->dropColumn([
                'status',
                'active_enrollment_id',
                'reset_count',
                'max_resets',
                'pending_reset_token_hash',
                'security_locked_at',
                'security_lock_reason',
                'unlocked_at',
                'unlocked_by',
            ]);
        });
    }
};
