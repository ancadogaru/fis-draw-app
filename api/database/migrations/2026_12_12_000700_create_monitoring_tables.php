<?php

use App\Domain\Monitoring\HealthState;
use App\Domain\Monitoring\NotificationStatus;
use App\Domain\Monitoring\Severity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alert_recipients', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone', 20)->nullable(); // E.164
            $table->json('channels');                // ["email","sms"]
            $table->string('min_severity', 16)->default(Severity::Warning->value);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('monitors', function (Blueprint $table) {
            $table->id();
            $table->string('key', 32)->unique(); // database, drand, draw_failures, audit_chain, spool
            $table->string('name');
            $table->string('severity', 16)->default(Severity::Critical->value);
            $table->unsignedSmallInteger('failure_threshold')->default(2);
            $table->unsignedSmallInteger('recovery_threshold')->default(3);
            $table->string('state', 16)->default(HealthState::Ok->value);
            $table->unsignedInteger('consecutive_failures')->default(0);
            $table->unsignedInteger('consecutive_passes')->default(0);
            $table->timestamp('last_checked_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
        });

        Schema::create('incidents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('monitor_id')->constrained();
            // 1 while open, NULL once resolved: the unique index allows one open incident per monitor.
            $table->boolean('open_flag')->nullable()->default(true);
            $table->string('severity', 16);
            $table->timestamp('opened_at', 6);
            $table->timestamp('resolved_at', 6)->nullable();
            $table->timestamp('acknowledged_at', 6)->nullable();
            $table->text('last_error')->nullable();
            $table->unsignedInteger('check_failures')->default(0);
            $table->unique(['monitor_id', 'open_flag']);
        });

        Schema::create('alert_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('incident_id')->constrained();
            $table->foreignId('recipient_id')->constrained('alert_recipients');
            $table->string('channel', 8);  // email, sms
            $table->string('kind', 16);    // opened, resolved, reminder
            $table->string('status', 16)->default(NotificationStatus::Queued->value);
            $table->string('provider_message_id')->nullable();
            $table->timestamp('sent_at', 6)->nullable();
            $table->text('error')->nullable();
            $table->timestamps(6);
            // A second "opened" message for the same incident, recipient and channel is impossible.
            $table->unique(['incident_id', 'recipient_id', 'channel', 'kind'], 'alert_notifications_dedup');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alert_notifications');
        Schema::dropIfExists('incidents');
        Schema::dropIfExists('monitors');
        Schema::dropIfExists('alert_recipients');
    }
};
