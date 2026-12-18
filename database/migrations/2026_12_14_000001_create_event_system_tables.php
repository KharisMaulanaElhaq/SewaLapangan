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
        // 1. Master Events / Tournaments
        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venue_id')->constrained('venues')->cascadeOnDelete();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->string('title');
            $table->string('slug')->unique();
            $table->string('sport_type', 50)->index();
            $table->string('event_type', 50)->default('tournament'); // tournament, league, competition, sparring, coaching_clinic
            $table->string('competition_format', 50)->default('knockout'); // knockout, round_robin, group_knockout, single_match
            $table->string('participant_type', 20)->default('team')->index(); // individual, team
            $table->unsignedInteger('min_team_members')->default(1);
            $table->unsignedInteger('max_team_members')->default(1);
            $table->text('description');
            $table->text('rules')->nullable();
            $table->text('prize_info')->nullable();
            $table->string('banner_url')->nullable();
            $table->boolean('is_free')->default(true)->index();
            $table->decimal('registration_fee', 12, 2)->default(0);
            $table->boolean('is_refundable')->default(true);
            $table->unsignedInteger('cancel_free_hours')->default(48);
            $table->unsignedInteger('cancel_refund_percent')->default(80);
            $table->unsignedInteger('max_participants')->default(16);
            $table->dateTime('registration_open_at')->nullable();
            $table->dateTime('registration_close_at');
            $table->dateTime('start_at')->index();
            $table->dateTime('end_at')->index();
            $table->string('status', 30)->default('DRAFT')->index();
            // DRAFT, PENDING_REVIEW, REJECTED, OPEN, REGISTRATION_CLOSED, ONGOING, COMPLETED, CANCELLED
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();
        });

        // 2. Event Court Schedules (Courts & time windows reserved by the Event)
        Schema::create('event_court_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->foreignId('court_id')->constrained('courts')->cascadeOnDelete();
            $table->dateTime('start_at');
            $table->dateTime('end_at');
            $table->string('session_label', 100)->nullable();
            $table->timestamps();

            $table->index(['court_id', 'start_at', 'end_at']);
        });

        // 3. Additive columns on existing schedule_blocks (Single Source of Truth for Anti Double-Booking)
        Schema::table('schedule_blocks', function (Blueprint $table) {
            $table->foreignId('event_id')->nullable()->after('court_id')->constrained('events')->cascadeOnDelete();
            $table->string('block_type', 30)->default('maintenance')->after('reason')->index();
        });

        // 4. Event Registrations (Individual or Team)
        Schema::create('event_registrations', function (Blueprint $table) {
            $table->id();
            $table->string('registration_code', 50)->unique();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('participant_name');
            $table->string('contact_phone', 30);
            $table->string('team_logo_url')->nullable();
            $table->string('group_name', 30)->nullable();
            $table->text('notes')->nullable();
            $table->decimal('fee_amount', 12, 2)->default(0);
            $table->unsignedInteger('cancel_free_hours_snapshot')->default(48);
            $table->unsignedInteger('cancel_refund_percent_snapshot')->default(80);
            $table->string('status', 30)->default('CONFIRMED')->index();
            // PENDING_PAYMENT, CONFIRMED, CANCELLED, EXPIRED, DISQUALIFIED
            $table->dateTime('expires_at')->nullable()->index();
            $table->dateTime('cancelled_at')->nullable();
            $table->string('cancellation_reason')->nullable();
            $table->decimal('refund_amount', 12, 2)->default(0);
            $table->string('refund_status', 30)->default('NONE')->index(); // NONE, PENDING_REFUND, REFUNDED
            $table->dateTime('refunded_at')->nullable();
            $table->string('refund_reference', 150)->nullable();
            $table->dateTime('registered_at');
            $table->timestamps();

            $table->index(['event_id', 'user_id', 'status']);
        });

        // 5. Event Registration Squad Members (Team events)
        Schema::create('event_registration_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('registration_id')->constrained('event_registrations')->cascadeOnDelete();
            $table->string('member_name');
            $table->string('member_phone', 30)->nullable();
            $table->string('jersey_number', 10)->nullable();
            $table->string('role_in_team', 30)->default('player'); // captain, player, official
            $table->timestamps();
        });

        // 6. Event Payments (Isolated from booking payments table)
        Schema::create('event_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('registration_id')->constrained('event_registrations')->cascadeOnDelete();
            $table->string('order_id', 100)->unique(); // PAY-EVT-...
            $table->decimal('amount', 12, 2);
            $table->string('status', 30)->default('pending')->index();
            // pending, settlement, expire, cancel, refund
            $table->string('payment_type', 50)->nullable();
            $table->string('gateway_ref', 100)->nullable();
            $table->string('snap_token')->nullable();
            $table->text('snap_redirect_url')->nullable();
            $table->dateTime('paid_at')->nullable();
            $table->json('raw_payload')->nullable();
            $table->timestamps();
        });

        // 7. Event Matches (Schedule & Results)
        Schema::create('event_matches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->foreignId('court_id')->nullable()->constrained('courts')->nullOnDelete();
            $table->string('round_name', 100);
            $table->unsignedInteger('round_order')->default(1);
            $table->unsignedInteger('match_number')->default(1);
            $table->foreignId('participant_a_id')->nullable()->constrained('event_registrations')->nullOnDelete();
            $table->foreignId('participant_b_id')->nullable()->constrained('event_registrations')->nullOnDelete();
            $table->dateTime('scheduled_at')->nullable()->index();
            $table->integer('score_a')->nullable();
            $table->integer('score_b')->nullable();
            $table->string('score_detail', 100)->nullable();
            $table->foreignId('winner_id')->nullable()->constrained('event_registrations')->nullOnDelete();
            $table->string('status', 30)->default('SCHEDULED')->index();
            // SCHEDULED, LIVE, FINISHED, WALKOVER, POSTPONED
            $table->string('notes')->nullable();
            $table->timestamps();

            $table->index(['event_id', 'round_order', 'match_number']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('event_matches');
        Schema::dropIfExists('event_payments');
        Schema::dropIfExists('event_registration_members');
        Schema::dropIfExists('event_registrations');

        if (Schema::hasTable('schedule_blocks')) {
            Schema::table('schedule_blocks', function (Blueprint $table) {
                if (Schema::hasColumn('schedule_blocks', 'event_id')) {
                    $table->dropConstrainedForeignId('event_id');
                }
                if (Schema::hasColumn('schedule_blocks', 'block_type')) {
                    $table->dropColumn('block_type');
                }
            });
        }

        Schema::dropIfExists('event_court_schedules');
        Schema::dropIfExists('events');
    }
};
