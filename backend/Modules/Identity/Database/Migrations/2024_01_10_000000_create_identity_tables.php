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
        Schema::create('users', function (Blueprint $table): void {
            $table->uuid('id')->primary();

            // citext: usernames and emails are case-insensitive without a LOWER() on every login,
            // which would also make the unique index unusable.
            $table->addColumn('citext', 'username')->unique();
            $table->addColumn('citext', 'email')->unique();

            $table->string('password_hash');          // argon2id
            $table->string('status', 16)->default('invited');
            $table->string('preferred_locale', 12)->default('en');
            $table->boolean('is_mfa_enforced')->default(false);

            $table->unsignedSmallInteger('failed_attempt_count')->default(0);
            $table->timestampTz('locked_until')->nullable();
            $table->timestampTz('password_changed_at')->nullable();

            $table->rememberToken();
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index('status');
        });

        Schema::create('roles', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('slug', 32)->unique();
            // Prevents an administrator from deleting the administrator role and locking the
            // organisation out of its own vault.
            $table->boolean('is_system')->default(false);
            $table->timestampsTz();
        });

        Schema::create('permissions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('slug', 64)->unique();
            $table->string('module', 32);
            $table->timestampsTz();
        });

        Schema::create('role_permission', function (Blueprint $table): void {
            $table->foreignUuid('role_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('permission_id')->constrained()->cascadeOnDelete();
            $table->primary(['role_id', 'permission_id']);
        });

        Schema::create('user_role', function (Blueprint $table): void {
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('role_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('granted_by')->constrained('users');
            $table->timestampTz('granted_at')->useCurrent();
            $table->primary(['user_id', 'role_id']);
        });

        Schema::create('groups', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->addColumn('citext', 'name')->unique();
            $table->timestampsTz();
        });

        Schema::create('group_user', function (Blueprint $table): void {
            $table->foreignUuid('group_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['group_id', 'user_id']);
            $table->index('user_id');   // reverse lookup: which groups is this user in
        });

        DB::statement("ALTER TABLE users ADD CONSTRAINT chk_user_status
            CHECK (status IN ('invited', 'active', 'disabled', 'locked'))");

        // A system role must not be deletable by anyone, including a compromised administrator.
        DB::statement('CREATE RULE roles_protect_system AS ON DELETE TO roles
            WHERE OLD.is_system DO INSTEAD NOTHING');
    }

    public function down(): void
    {
        Schema::dropIfExists('group_user');
        Schema::dropIfExists('groups');
        Schema::dropIfExists('user_role');
        Schema::dropIfExists('role_permission');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('users');
    }
};
