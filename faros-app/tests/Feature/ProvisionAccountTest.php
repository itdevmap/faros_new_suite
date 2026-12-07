<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class ProvisionAccountTest extends TestCase
{
    use DatabaseTransactions;

    public function test_account_is_created_with_hashed_password_and_audit_record(): void
    {
        $this->artisan('faros:user:create')
            ->expectsQuestion('Nama lengkap', 'Synthetic QA User')
            ->expectsQuestion('Email', 'provision@example.invalid')
            ->expectsQuestion('Kata sandi (minimal 12 karakter)', 'OnlyForTesting421!')
            ->assertSuccessful();
        $user = User::where('email', 'provision@example.invalid')->sole();
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('OnlyForTesting421!', $user->password));
        $this->assertDatabaseHas('auth_events', ['action' => 'user.provisioned', 'user_id' => $user->id]);
    }

    public function test_weak_password_does_not_create_an_account(): void
    {
        $this->artisan('faros:user:create')
            ->expectsQuestion('Nama lengkap', 'Synthetic QA User')
            ->expectsQuestion('Email', 'invalid@example.invalid')
            ->expectsQuestion('Kata sandi (minimal 12 karakter)', 'weak')
            ->assertFailed();
        $this->assertDatabaseMissing('users', ['email' => 'invalid@example.invalid']);
    }

    public function test_existing_account_is_not_overwritten(): void
    {
        $baseline = User::count();
        $existing = User::factory()->create(['email' => 'duplicate@example.invalid']);
        $attributes = $existing->only(['name', 'email', 'password', 'is_active']);
        $this->artisan('faros:user:create')
            ->expectsQuestion('Nama lengkap', 'Replacement')
            ->expectsQuestion('Email', 'duplicate@example.invalid')
            ->expectsQuestion('Kata sandi (minimal 12 karakter)', 'OnlyForTesting421!')
            ->assertFailed();
        $this->assertDatabaseCount('users', $baseline + 1);
        $this->assertSame($attributes, $existing->fresh()->only(['name', 'email', 'password', 'is_active']));
    }

    public function test_default_seeder_does_not_insert_dummy_accounts_or_companies(): void
    {
        $users = User::count();
        $companies = \App\Models\Company::count();
        $this->seed();
        $this->assertSame($users, User::count());
        $this->assertSame($companies, \App\Models\Company::count());
    }
}
