<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('draws', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('mode', 16);          // official, test
            $table->string('source', 16);        // automatic, offline, manual
            $table->string('status', 16);        // completed, superseded
            $table->string('verification', 16);  // reproducible, committed, offline, manual
            $table->json('competition')->nullable();
            $table->json('request_meta')->nullable(); // top-level request fields echoed back
            $table->json('rule_set');
            $table->char('rule_set_hash', 64);
            $table->char('start_list_hash', 64);
            $table->json('groups');
            $table->char('server_secret', 64)->nullable();
            $table->char('commitment', 64)->nullable();
            $table->string('external_source', 16); // drand, dice, none
            $table->string('external_chain', 64)->nullable();
            $table->unsignedBigInteger('external_round')->nullable();
            $table->char('external_randomness', 64)->nullable();
            $table->text('external_signature')->nullable();
            $table->char('seed', 64)->nullable();
            $table->string('algorithm', 64);
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestamp('created_at', 6);
            $table->ulid('supersedes_draw_id')->nullable()->index();
            $table->text('supersede_reason')->nullable();
            $table->string('idempotency_key', 100)->nullable();
            $table->char('request_hash', 64)->nullable();
            $table->unique(['created_by', 'idempotency_key']);
            $table->index(['mode', 'created_at']);
        });

        Schema::create('draw_results', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('draw_id')->constrained('draws');
            $table->string('fis_code', 16);
            $table->string('name');
            $table->unsignedSmallInteger('birth_year');
            $table->char('nation', 3);
            $table->json('seeding');
            $table->json('input');
            $table->unsignedInteger('rank');
            $table->boolean('seeded');
            $table->unsignedSmallInteger('group_index');
            $table->unsignedSmallInteger('position_in_group');
            $table->unsignedInteger('start_order');
            $table->unique(['draw_id', 'fis_code']);
            $table->unique(['draw_id', 'start_order']);
        });

        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        // Third lock on immutability (after "no routes" and the model guards):
        // the database itself refuses to change or delete a stored draw. The only
        // allowed change is completed -> superseded, and nothing else in the row may move.
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER draws_no_update BEFORE UPDATE ON draws FOR EACH ROW
            BEGIN
                IF NOT (OLD.status = 'completed' AND NEW.status = 'superseded'
                        AND NEW.id <=> OLD.id AND NEW.mode <=> OLD.mode AND NEW.source <=> OLD.source
                        AND NEW.seed <=> OLD.seed AND NEW.start_list_hash <=> OLD.start_list_hash
                        AND NEW.rule_set_hash <=> OLD.rule_set_hash AND NEW.server_secret <=> OLD.server_secret
                        AND NEW.external_randomness <=> OLD.external_randomness
                        AND NEW.created_at <=> OLD.created_at AND NEW.created_by <=> OLD.created_by) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'draws are immutable';
                END IF;
            END
        SQL);
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER draws_no_delete BEFORE DELETE ON draws FOR EACH ROW
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'draws are immutable'
        SQL);
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER draw_results_no_update BEFORE UPDATE ON draw_results FOR EACH ROW
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'draw results are immutable'
        SQL);
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER draw_results_no_delete BEFORE DELETE ON draw_results FOR EACH ROW
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'draw results are immutable'
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('draw_results');
        Schema::dropIfExists('draws');
    }
};
