<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The audit trail is filtered by who did the action. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audit_events', fn (Blueprint $table) => $table->index('actor_label'));
    }

    public function down(): void
    {
        Schema::table('audit_events', fn (Blueprint $table) => $table->dropIndex(['actor_label']));
    }
};
