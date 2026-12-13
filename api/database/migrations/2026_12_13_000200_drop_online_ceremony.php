<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cleans up databases created before the online ceremony (commit, window, press, reveal)
 * was removed; on a new database there is nothing to do. POST /draws takes the first
 * drand round after the request, which gives the same guarantee in one step. The offline
 * app keeps its own dice ceremony and imports through POST /draws/offline.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('ceremonies');

        if (Schema::hasColumn('draw_failures', 'ceremony_id')) {
            Schema::table('draw_failures', fn (Blueprint $table) => $table->dropColumn('ceremony_id'));
        }

        if (Schema::hasColumn('draws', 'ceremony_id')) {
            // The immutability trigger names every column, so it is rebuilt without ceremony_id first.
            if (DB::getDriverName() === 'mysql') {
                DB::unprepared('DROP TRIGGER IF EXISTS draws_no_update');
            }
            Schema::table('draws', fn (Blueprint $table) => $table->dropColumn('ceremony_id'));
            if (DB::getDriverName() === 'mysql') {
                DB::unprepared(<<<'SQL'
                    CREATE TRIGGER draws_no_update BEFORE UPDATE ON draws FOR EACH ROW
                    BEGIN
                        IF NOT ((NEW.status <=> OLD.status OR (OLD.status = 'completed' AND NEW.status = 'superseded'))
                                AND (NEW.acknowledged <=> OLD.acknowledged OR (OLD.acknowledged = 0 AND NEW.acknowledged = 1))
                                AND NEW.id <=> OLD.id AND NEW.mode <=> OLD.mode AND NEW.source <=> OLD.source
                                AND NEW.verification <=> OLD.verification AND NEW.competition <=> OLD.competition
                                AND NEW.rule_set <=> OLD.rule_set AND NEW.groups <=> OLD.groups
                                AND NEW.seed <=> OLD.seed AND NEW.start_list_hash <=> OLD.start_list_hash
                                AND NEW.rule_set_hash <=> OLD.rule_set_hash AND NEW.server_secret <=> OLD.server_secret
                                AND NEW.commitment <=> OLD.commitment AND NEW.external_round <=> OLD.external_round
                                AND NEW.external_randomness <=> OLD.external_randomness
                                AND NEW.created_at <=> OLD.created_at AND NEW.created_by <=> OLD.created_by
                                AND NEW.drawn_at <=> OLD.drawn_at AND NEW.signature <=> OLD.signature
                                AND NEW.supersedes_draw_id <=> OLD.supersedes_draw_id
                                AND NEW.supersede_reason <=> OLD.supersede_reason
                                AND NEW.details <=> OLD.details) THEN
                            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'draws are immutable';
                        END IF;
                    END
                SQL);
            }
        }
    }

    public function down(): void
    {
        // Not reversible: the ceremony code is gone.
    }
};
