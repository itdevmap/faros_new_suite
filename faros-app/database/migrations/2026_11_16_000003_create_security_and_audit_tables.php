<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $expected = ['roles' => ['code', 'is_system', 'is_active'], 'permissions' => ['code', 'is_global'], 'role_permissions' => ['role_id', 'permission_id'], 'user_roles' => ['user_id', 'role_id'], 'user_company_access' => ['user_id', 'company_id', 'can_view', 'can_approve'], 'audit_streams' => ['sequence', 'head_hash'], 'audit_events' => ['sequence', 'actor_id', 'before_data', 'after_data', 'prev_hash', 'event_hash']];
        $existing = array_filter(array_keys($expected), fn ($name) => Schema::hasTable($name));
        if ($existing) {
            // Recover only the exact complete additive schema from a failed MySQL trigger DDL.
            if (count($existing) !== count($expected)) {
                throw new RuntimeException('Partial security schema requires inspection; refusing to overwrite tables.');
            }
            foreach ($expected as $name => $columns) {
                if (! Schema::hasColumns($name, $columns)) {
                    throw new RuntimeException('Security schema differs from the expected migration.');
                }
            }
            $this->triggers();

            return;
        }
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('label', 120);
            $table->boolean('is_system')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('code', 96)->unique();
            $table->string('label', 160);
            $table->boolean('is_global')->default(false);
        });
        Schema::create('role_permissions', function (Blueprint $table) {
            $table->foreignId('role_id')->constrained()->restrictOnDelete();
            $table->foreignId('permission_id')->constrained()->restrictOnDelete();
            $table->primary(['role_id', 'permission_id']);
        });
        Schema::create('user_roles', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('role_id')->constrained()->restrictOnDelete();
            $table->primary(['user_id', 'role_id']);
        });
        Schema::create('user_company_access', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->boolean('can_view')->default(false);
            $table->boolean('can_approve')->default(false);
            $table->timestamps();
            $table->primary(['user_id', 'company_id']);
        });
        Schema::create('audit_streams', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->unsignedBigInteger('sequence')->default(0);
            $table->char('head_hash', 64);
        });
        DB::table('audit_streams')->insert(['id' => 1, 'sequence' => 0, 'head_hash' => str_repeat('0', 64)]);
        Schema::create('audit_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedBigInteger('sequence')->unique();
            $table->uuid('request_id')->index();
            $table->foreignId('actor_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('company_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('module', 40);
            $table->string('action', 96)->index();
            $table->string('entity_type', 64);
            $table->string('entity_id', 96)->nullable();
            $table->json('before_data')->nullable();
            $table->json('after_data')->nullable();
            $table->dateTime('occurred_at', 6)->index();
            $table->char('prev_hash', 64);
            $table->char('event_hash', 64);
            $table->index(['company_id', 'occurred_at']);
        });
        $this->triggers();
    }

    private function triggers(): void
    {
        foreach (['update', 'delete'] as $verb) {
            $name = 'audit_events_no_'.$verb;
            $trigger = DB::selectOne('SELECT ACTION_STATEMENT AS body FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() AND TRIGGER_NAME = ?', [$name]);
            $body = "SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Audit events are append-only'";
            if ($trigger && trim($trigger->body) !== $body) {
                throw new RuntimeException('Existing audit trigger differs; manual inspection required.');
            }
            if (! $trigger) {
                DB::unprepared('CREATE TRIGGER '.$name.' BEFORE '.strtoupper($verb).' ON audit_events FOR EACH ROW '.$body);
            }
        }
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS audit_events_no_delete');
        DB::unprepared('DROP TRIGGER IF EXISTS audit_events_no_update');
        Schema::dropIfExists('audit_events');
        Schema::dropIfExists('audit_streams');
        Schema::dropIfExists('user_company_access');
        Schema::dropIfExists('user_roles');
        Schema::dropIfExists('role_permissions');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');
    }
};
