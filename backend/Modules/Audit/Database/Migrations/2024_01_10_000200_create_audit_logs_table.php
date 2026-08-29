<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table): void {
            // Monotonic integer, not UUID: the HMAC chain needs a total order and append-only
            // sequential inserts are the cheapest write pattern PostgreSQL offers.
            $table->bigIncrements('id');

            $table->timestampTz('occurred_at');
            $table->string('action', 64);
            $table->string('outcome', 16);

            $table->foreignUuid('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_username');     // snapshot: survives deletion of the user row
            $table->ipAddress('actor_ip')->nullable();
            $table->string('actor_user_agent', 512)->nullable();

            $table->string('target_type', 64)->nullable();
            $table->uuid('target_id')->nullable();

            $table->jsonb('context')->default('{}');   // field NAMES only, never secret values

            $table->binary('entry_hmac');
            $table->binary('previous_hmac')->nullable();
            $table->string('hmac_key_version', 32);

            $table->index(['occurred_at'], 'idx_audit_occurred');
            $table->index(['actor_id', 'occurred_at'], 'idx_audit_actor');
            $table->index(['action', 'occurred_at'], 'idx_audit_action');
        });

        DB::statement('CREATE INDEX idx_audit_context ON audit_logs USING gin (context jsonb_path_ops)');

        // Append-only enforced by the database, not by convention. The application role cannot
        // bypass a rule; retention runs as a separate role that drops whole partitions.
        DB::statement('CREATE RULE audit_logs_no_update AS ON UPDATE TO audit_logs DO INSTEAD NOTHING');
        DB::statement('CREATE RULE audit_logs_no_delete AS ON DELETE TO audit_logs DO INSTEAD NOTHING');
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
