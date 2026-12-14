<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('athletes', function (Blueprint $table) {
            $table->id();
            $table->string('fis_code', 16)->unique();
            $table->string('name');
            $table->unsignedSmallInteger('birth_year');
            $table->char('nation', 3);
            $table->char('gender', 1)->nullable();
            $table->string('sector', 4)->default('AL');
            $table->string('source', 32)->default('fixture');
            $table->timestamps();
        });

        // Points and ranks, one row per athlete, type (App\Domain\Draw\SeedingType) and list.
        // A new FIS points list adds rows; old lists stay, so past start lists can be rebuilt.
        Schema::create('athlete_seedings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('athlete_id')->constrained()->cascadeOnDelete();
            $table->string('type', 32);                  // SeedingType value: fis_points, wc_points, wcsl_points, rank
            $table->string('discipline', 8)->nullable(); // DH, SG, GS, SL, AC... (null = overall)
            $table->decimal('value', 10, 2);
            $table->string('list_name', 64);             // e.g. "FIS points list 2026/27 no. 5"
            $table->date('valid_from');
            $table->string('source', 32)->default('fixture');
            $table->timestamps();
            $table->unique(['athlete_id', 'type', 'discipline', 'list_name'], 'athlete_seedings_unique');
            $table->index(['type', 'discipline', 'valid_from']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('athlete_seedings');
        Schema::dropIfExists('athletes');
    }
};
