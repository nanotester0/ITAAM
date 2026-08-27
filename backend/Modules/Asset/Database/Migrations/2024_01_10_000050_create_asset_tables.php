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
        Schema::create('asset_categories', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('parent_id')->nullable()->constrained('asset_categories');
            $table->string('slug')->unique();
            // Not a stored label: categories resolve through the I18n module, so they are
            // multilingual without a per-locale column.
            $table->string('translation_key');
            $table->string('icon_name', 64)->nullable();
            $table->timestampsTz();
        });

        Schema::create('assets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('asset_type', 32);
            $table->string('environment', 16);
            $table->foreignUuid('category_id')->nullable()->constrained('asset_categories');

            $table->ipAddress('host_address')->nullable();
            $table->unsignedInteger('port')->nullable();
            $table->string('criticality', 16)->default('medium');
            $table->jsonb('metadata')->default('{}');
            $table->boolean('is_active')->default(true);

            $table->foreignUuid('created_by')->constrained('users');
            $table->timestampsTz();
            $table->softDeletesTz();

            // Partial indexes: every asset query carries `deleted_at IS NULL`, so soft-deleted
            // rows are kept out of the index entirely.
            $table->index(['category_id', 'environment'], 'idx_assets_filter');
        });

        Schema::create('tags', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->addColumn('citext', 'name')->unique();
            $table->timestampsTz();
        });

        // Dedicated pivot, not polymorphic: assets are the only taggable entity, and a real
        // foreign key gives cascading deletes that a `taggable_type` column cannot.
        Schema::create('asset_tag', function (Blueprint $table): void {
            $table->foreignUuid('asset_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('tag_id')->constrained()->cascadeOnDelete();
            $table->primary(['asset_id', 'tag_id']);
            $table->index('tag_id');   // reverse lookup: assets carrying a tag
        });

        Schema::create('asset_assignments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('asset_id')->constrained()->cascadeOnDelete();

            // Exactly one of these is set; the CHECK below enforces it in the database rather
            // than trusting application code.
            $table->foreignUuid('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignUuid('group_id')->nullable()->constrained('groups')->cascadeOnDelete();

            $table->string('access_level', 32);          // read_metadata | reveal_credential
            $table->timestampTz('expires_at')->nullable();   // time-boxed contractor access
            $table->foreignUuid('granted_by')->constrained('users');
            $table->timestampsTz();
        });

        DB::statement('CREATE INDEX idx_assets_name_trgm ON assets USING gin (name gin_trgm_ops)');
        DB::statement('CREATE INDEX idx_assets_name ON assets (name) WHERE deleted_at IS NULL');

        DB::statement("ALTER TABLE assets ADD CONSTRAINT chk_asset_type
            CHECK (asset_type IN ('network_device', 'server', 'cloud_account', 'application'))");
        DB::statement("ALTER TABLE assets ADD CONSTRAINT chk_asset_environment
            CHECK (environment IN ('production', 'staging', 'development'))");

        DB::statement('ALTER TABLE asset_assignments ADD CONSTRAINT chk_single_grantee
            CHECK (num_nonnulls(user_id, group_id) = 1)');
        DB::statement("ALTER TABLE asset_assignments ADD CONSTRAINT chk_access_level
            CHECK (access_level IN ('read_metadata', 'reveal_credential'))");

        DB::statement('CREATE UNIQUE INDEX uq_assignment_user
            ON asset_assignments (asset_id, user_id) WHERE user_id IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX uq_assignment_group
            ON asset_assignments (asset_id, group_id) WHERE group_id IS NOT NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_assignments');
        Schema::dropIfExists('asset_tag');
        Schema::dropIfExists('tags');
        Schema::dropIfExists('assets');
        Schema::dropIfExists('asset_categories');
    }
};
