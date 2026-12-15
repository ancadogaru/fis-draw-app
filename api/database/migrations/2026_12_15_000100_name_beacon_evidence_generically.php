<?php

use App\Domain\Draw\DrawStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The outside randomness of a draw is described in terms every beacon has
     * (App\Domain\Randomness\BeaconRound): source, chain, round, randomness and proof.
     * "external_signature" was drand's word for the proof, so it becomes "external_proof";
     * existing values move with the column, so stored draws stay verifiable.
     *
     * The immutability trigger is recreated because it now also freezes the source, chain
     * and proof (before this migration they could have been changed by direct SQL).
     */
    public function up(): void
    {
        $this->dropTrigger();
        Schema::table('draws', function (Blueprint $table) {
            $table->renameColumn('external_signature', 'external_proof');
        });
        $this->createTrigger([
            'external_source',
            'external_chain',
            'external_round',
            'external_randomness',
            'external_proof',
        ]);
    }

    public function down(): void
    {
        $this->dropTrigger();
        Schema::table('draws', function (Blueprint $table) {
            $table->renameColumn('external_proof', 'external_signature');
        });
        $this->createTrigger([
            'external_round',
            'external_randomness',
        ]);
    }

    private function dropTrigger(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS draws_no_update');
        }
    }

    /**
     * Two changes are allowed, each only one way: status completed -> superseded,
     * and acknowledged false -> true. Everything else in the row is frozen.
     *
     * @param  list<string>  $externalColumns  the outside-randomness columns to freeze
     */
    private function createTrigger(array $externalColumns): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }
        $frozen = [
            'id',
            'mode',
            'source',
            'verification',
            'competition',
            'rule_set',
            'groups',
            'seed',
            'start_list_hash',
            'rule_set_hash',
            ...$externalColumns,
            'created_at',
            'created_by',
            'drawn_at',
            'signature',
            'supersedes_draw_id',
            'supersede_reason',
            'details',
        ];
        $unchanged = implode("\n                            AND ", array_map(fn (string $column) => "NEW.`$column` <=> OLD.`$column`", $frozen));
        $completed = DrawStatus::Completed->value;
        $superseded = DrawStatus::Superseded->value;
        DB::unprepared(<<<SQL
                CREATE TRIGGER draws_no_update BEFORE UPDATE ON draws FOR EACH ROW
                BEGIN
                    IF NOT ((NEW.status <=> OLD.status OR (OLD.status = '$completed' AND NEW.status = '$superseded'))
                            AND (NEW.acknowledged <=> OLD.acknowledged OR (OLD.acknowledged = 0 AND NEW.acknowledged = 1))
                            AND $unchanged) THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'draws are immutable';
                    END IF;
                END
            SQL);
    }
};
