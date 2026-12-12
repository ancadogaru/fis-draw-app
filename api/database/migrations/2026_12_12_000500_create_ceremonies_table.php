<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The public draw ceremony: lock the start list and publish the commitment,
        // open a 10-minute window, one press, reveal with the first drand round after it.
        Schema::create('ceremonies', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('mode', 16);
            $table->string('status', 16); // committed, open, pressed, completed, abandoned
            $table->json('competition')->nullable();
            $table->json('start_list');   // the request athletes as sent
            $table->char('start_list_hash', 64);
            $table->json('rule_set');
            $table->char('rule_set_hash', 64);
            $table->char('commitment', 64);
            $table->char('server_secret', 64); // never returned before the draw is stored
            $table->unsignedSmallInteger('window_minutes')->default(10);
            $table->timestamp('window_opens_at', 6)->nullable();
            $table->timestamp('window_closes_at', 6)->nullable();
            $table->timestamp('triggered_at', 6)->nullable();
            $table->foreignId('triggered_by')->nullable()->constrained('users');
            $table->unsignedBigInteger('drand_round')->nullable();
            $table->string('press_idempotency_key', 100)->nullable();
            $table->ulid('draw_id')->nullable()->unique();
            $table->ulid('supersedes_draw_id')->nullable();
            $table->text('supersede_reason')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps(6);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ceremonies');
    }
};
