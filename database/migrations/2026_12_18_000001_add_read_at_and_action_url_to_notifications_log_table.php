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
        Schema::table('notifications_log', function (Blueprint $table) {
            $table->dateTime('read_at')->nullable()->after('sent_at');
            $table->string('action_url')->nullable()->after('message');

            $table->index(['user_id', 'read_at'], 'notifications_log_user_read_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('notifications_log', function (Blueprint $table) {
            $table->dropIndex('notifications_log_user_read_idx');
            $table->dropColumn(['read_at', 'action_url']);
        });
    }
};
