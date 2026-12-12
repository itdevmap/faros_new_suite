<?php

use App\Models\Permission;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('banks', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name', 120);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('bank_accounts', function (Blueprint $table) {
            $table->foreignId('bank_id')->nullable()->constrained()->restrictOnDelete();
        });

        Schema::create('credit_card_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bank_id')->constrained()->restrictOnDelete();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('sap_data_source_id')->nullable()->constrained()->restrictOnDelete();
            $table->enum('environment', ['Testing', 'Production']);
            $table->string('name', 80);
            $table->char('last_four', 4);
            $table->char('currency_code', 3);
            $table->string('gl_account', 64)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->index(['company_id', 'environment', 'sap_data_source_id', 'is_active'], 'card_scope');
        });

        // Extend existing system roles without reinstalling or replacing the security catalog.
        foreach (config('security.permissions') as $code => $global) {
            if (! str_starts_with($code, 'credit_card.') && ! str_starts_with($code, 'master_bank.')) {
                continue;
            }
            $permission = Permission::firstOrCreate(['code' => $code], ['label' => $code, 'is_global' => $global]);
            foreach (config('security.roles') as $roleCode => $role) {
                if (! in_array($code, $role['permissions'], true)) {
                    continue;
                }
                $roleId = DB::table('roles')->where('is_system', true)->where('code', $roleCode)->value('id');
                if ($roleId) {
                    DB::table('role_permissions')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $permission->id]);
                }
            }
        }
    }

    public function down(): void
    {
        if (DB::table('banks')->exists() || DB::table('credit_card_accounts')->exists()) {
            throw new RuntimeException('Retain the bank and card catalogs once in use.');
        }
        Schema::dropIfExists('credit_card_accounts');
        Schema::table('bank_accounts', fn (Blueprint $table) => $table->dropConstrainedForeignId('bank_id'));
        Schema::dropIfExists('banks');
    }
};
