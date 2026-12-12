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
            $table->decimal('fis_points', 8, 2)->nullable();
            $table->string('source', 32)->default('fixture');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('athletes');
    }
};
