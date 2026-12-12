<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Who did what and when. Append-only and hash-chained: each row stores
        // row_hash = SHA-256(prev_hash || canonical JSON of the row), so an edited
        // or deleted row breaks the chain (php artisan audit:verify).
        Schema::create('audit_events', function (Blueprint $table) {
            $table->id();
            $table->timestamp('occurred_at', 6);
            $table->foreignId('actor_id')->nullable()->constrained('users');
            $table->string('actor_label', 100)->nullable();
            $table->string('action', 64);
            $table->string('subject_type', 32)->nullable();
            $table->string('subject_id', 64)->nullable();
            $table->json('details')->nullable();
            $table->string('request_id', 64)->nullable();
            $table->char('prev_hash', 64);
            $table->char('row_hash', 64)->unique();
            $table->index(['subject_type', 'subject_id']);
            $table->index('action');
        });

        // Every draw attempt that did not reach a committed row.
        Schema::create('draw_failures', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->timestamp('occurred_at', 6);
            $table->string('stage', 32);       // randomness, persist, reveal, import, unknown
            $table->string('mode', 16)->nullable();
            $table->string('request_id', 64)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users');
            $table->string('error_class');
            $table->text('message');
            $table->char('payload_hash', 64)->nullable();
            $table->string('ceremony_id', 26)->nullable();
            $table->boolean('replayed_from_spool')->default(false);
            $table->index('occurred_at');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER audit_events_no_update BEFORE UPDATE ON audit_events FOR EACH ROW
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_events is append-only'
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER audit_events_no_delete BEFORE DELETE ON audit_events FOR EACH ROW
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_events is append-only'
            SQL);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('draw_failures');
        Schema::dropIfExists('audit_events');
    }
};
