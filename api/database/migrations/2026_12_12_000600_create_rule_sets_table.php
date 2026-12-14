<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Versioned draw rules. A published version is read-only; a change is a new version.
        Schema::create('rule_sets', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64);
            $table->unsignedInteger('version');
            $table->string('name');
            $table->string('sector', 4)->nullable();
            $table->string('discipline', 16)->nullable();
            $table->json('definition');
            $table->boolean('is_example')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestamp('published_at', 6);
            $table->unique(['key', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rule_sets');
    }
};
