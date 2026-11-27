<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Users, roles and sessions (design §2).
 *
 * Permission keys are defined in code (App\Auth\Permission); `role_permissions` only stores which keys a
 * role holds. The `superadmin` role holds everything implicitly and is the only one that may write
 * template/view code and define roles.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $t) {
            $t->comment('Named permission sets, defined by the super admin.');
            $t->id();
            $t->string('name', 80);
            $t->string('key', 60)->unique()->comment('Stable identifier used in code, e.g. superadmin.');
            $t->boolean('is_system')->default(false)->comment('System roles cannot be deleted.');
            $t->timestamps();
        });

        Schema::create('role_permissions', function (Blueprint $t) {
            $t->comment('Permission keys (App\Auth\Permission) granted to a role.');
            $t->foreignId('role_id')->constrained()->cascadeOnDelete();
            $t->string('permission', 80);
            $t->primary(['role_id', 'permission']);
        });

        Schema::create('users', function (Blueprint $t) {
            $t->comment('Panel accounts.');
            $t->id();
            $t->string('name', 120);
            $t->string('email', 190)->unique();
            $t->string('password')->comment('Hashed (bcrypt/argon), never plain.');
            // A role in use cannot be deleted: its users would lose their access model silently.
            $t->foreignId('role_id')->constrained()->restrictOnDelete();
            $t->boolean('is_active')->default(true)->comment('Inactive users keep their data but have no permissions.');
            $t->text('totp_secret')->nullable()->comment('0.0.3: second factor secret, stored encrypted.');
            $t->timestamp('last_login_at')->nullable();
            $t->rememberToken();
            $t->timestamps();
        });

        Schema::create('sessions', function (Blueprint $t) {
            $t->comment('Laravel database session driver; feeds the active-sessions list and "kill session".');
            $t->string('id')->primary();
            $t->foreignId('user_id')->nullable()->index();
            $t->string('ip_address', 45)->nullable();
            $t->text('user_agent')->nullable();
            $t->longText('payload');
            $t->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('users');
        Schema::dropIfExists('role_permissions');
        Schema::dropIfExists('roles');
    }
};
