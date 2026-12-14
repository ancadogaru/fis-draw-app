<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // When the randomness beacon is unreachable, the official whose draw failed can make
        // the same draw with dice rolled in front of the jury instead. One row per failed
        // draw; used once (draw_id), with the same request (request_hash), within a time limit.
        Schema::create('dice_fallbacks', function (Blueprint $table) {
            $table->ulid('failure_id')->primary();
            $table->foreign('failure_id')->references('id')->on('draw_failures');
            $table->foreignId('user_id')->constrained('users');
            $table->char('request_hash', 64);
            $table->string('beacon', 32);
            $table->timestamp('expires_at');
            $table->ulid('draw_id')->nullable()->unique();
            $table->foreign('draw_id')->references('id')->on('draws');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dice_fallbacks');
    }
};
