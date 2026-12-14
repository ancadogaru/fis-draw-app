<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('draws', function (Blueprint $table) {
            $table->timestamp('drawn_at', 6)->nullable()->after('created_at'); // official time of the draw (press, or race clock offline)
            $table->json('details')->nullable();         // source-specific: offline event log and times, manual method
            $table->text('signature')->nullable();       // ECDSA P-256 over the canonical evidence bundle
            $table->string('signing_key_id', 64)->nullable();
            $table->index(['mode', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('draws', function (Blueprint $table) {
            $table->dropColumn(['drawn_at', 'details', 'signature', 'signing_key_id']);
        });
    }
};
