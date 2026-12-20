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
        Schema::create('sparring_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->unique()->constrained('bookings')->cascadeOnDelete();
            $table->foreignId('host_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('title', 150);
            $table->string('match_type', 30)->default('open_play'); // sparring_team, open_play
            $table->string('skill_level', 30)->default('all'); // beginner, intermediate, advanced, all
            $table->unsignedInteger('needed_slots')->default(1);
            $table->unsignedInteger('filled_slots')->default(0);
            $table->decimal('cost_per_slot', 12, 2)->default(0);
            $table->text('description')->nullable();
            $table->string('status', 20)->default('OPEN'); // OPEN, FULL, CLOSED, CANCELLED
            $table->timestamps();

            $table->index(['status', 'skill_level']);
        });

        Schema::create('sparring_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sparring_post_id')->constrained('sparring_posts')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('participant_name', 120);
            $table->string('contact_phone', 30);
            $table->text('message')->nullable();
            $table->string('status', 20)->default('PENDING')->index(); // PENDING, ACCEPTED, REJECTED, CANCELLED
            $table->dateTime('decided_at')->nullable();
            $table->timestamps();

            $table->unique(['sparring_post_id', 'user_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sparring_participants');
        Schema::dropIfExists('sparring_posts');
    }
};
