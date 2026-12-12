<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('draws', function (Blueprint $table) {
            $table->string('ceremony_id', 26)->nullable()->after('verification');
            $table->timestamp('drawn_at', 6)->nullable()->after('created_at'); // official time of the draw (press, or race clock offline)
            $table->json('details')->nullable();         // source-specific: offline event log and times, manual method
            $table->text('signature')->nullable();       // ECDSA P-256 over the canonical evidence bundle
            $table->string('signing_key_id', 64)->nullable();
            $table->index(['mode', 'status']);
        });

        if (DB::getDriverName() !== 'mysql') {
            return;
        }
        // Extend the immutability trigger to the new columns.
        DB::unprepared('DROP TRIGGER IF EXISTS draws_no_update');
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER draws_no_update BEFORE UPDATE ON draws FOR EACH ROW
            BEGIN
                IF NOT (OLD.status = 'completed' AND NEW.status = 'superseded'
                        AND NEW.id <=> OLD.id AND NEW.mode <=> OLD.mode AND NEW.source <=> OLD.source
                        AND NEW.seed <=> OLD.seed AND NEW.start_list_hash <=> OLD.start_list_hash
                        AND NEW.rule_set_hash <=> OLD.rule_set_hash AND NEW.server_secret <=> OLD.server_secret
                        AND NEW.external_randomness <=> OLD.external_randomness
                        AND NEW.created_at <=> OLD.created_at AND NEW.created_by <=> OLD.created_by
                        AND NEW.drawn_at <=> OLD.drawn_at AND NEW.signature <=> OLD.signature
                        AND NEW.ceremony_id <=> OLD.ceremony_id AND NEW.details <=> OLD.details) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'draws are immutable';
                END IF;
            END
        SQL);
    }

    public function down(): void
    {
        Schema::table('draws', function (Blueprint $table) {
            $table->dropColumn(['ceremony_id', 'drawn_at', 'details', 'signature', 'signing_key_id']);
        });
    }
};
