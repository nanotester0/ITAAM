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
        Schema::create('credentials', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('asset_id')->constrained()->cascadeOnDelete();

            // Non-secret descriptors: safe to list, search, and index.
            $table->string('label');
            $table->string('credential_type', 32);
            $table->string('username_hint')->nullable();

            // Envelope encryption payload. Binary, not base64 text: a bytea column is opaque in
            // psql output and cannot be mistaken for a readable value.
            $table->binary('ciphertext');
            $table->binary('iv');                 // 12-byte GCM nonce, unique per write
            $table->binary('auth_tag');           // 16-byte GCM tag
            $table->binary('wrapped_dek');        // DEK encrypted under the KEK
            $table->string('kek_version', 64);
            $table->unsignedInteger('version')->default(1);   // bound as AAD

            $table->timestampTz('rotated_at')->nullable();
            $table->timestampTz('expires_at')->nullable();
            $table->timestampsTz();

            $table->index(['asset_id', 'label']);
            $table->index('kek_version');         // drives the KEK re-wrap job
            $table->index('expires_at');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE credentials
              ADD CONSTRAINT chk_credential_type
              CHECK (credential_type IN ('password', 'api_key', 'ssh_private_key', 'certificate'))
        SQL);

        // Defense in depth behind the Laravel policy: even an injected query cannot return
        // ciphertext for an asset the session user is not assigned to.
        DB::statement('ALTER TABLE credentials ENABLE ROW LEVEL SECURITY');
        DB::statement(<<<'SQL'
            CREATE POLICY credential_read_access ON credentials FOR SELECT
              USING (
                current_setting('app.bypass_rls', true) = 'on'
                OR EXISTS (
                  SELECT 1 FROM asset_assignments a
                  WHERE a.asset_id = credentials.asset_id
                    AND a.access_level = 'reveal_credential'
                    AND (a.expires_at IS NULL OR a.expires_at > now())
                    AND (
                      a.user_id = current_setting('app.current_user_id', true)::uuid
                      OR a.group_id IN (
                        SELECT group_id FROM group_user
                        WHERE user_id = current_setting('app.current_user_id', true)::uuid
                      )
                    )
                )
              )
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('credentials');
    }
};
