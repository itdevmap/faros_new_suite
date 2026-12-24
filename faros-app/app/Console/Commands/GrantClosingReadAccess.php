<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use App\Services\Closing\ClosingReadAccessSetup;
use Illuminate\Console\Command;

class GrantClosingReadAccess extends Command
{
    protected $signature = 'faros:closing:grant-read {role : Existing active custom role code}
        {--administrator= : Existing independent configuration administrator ID}
        {--revision= : Reviewed role revision, required with --apply}
        {--apply : Apply the additive read-only grant; default only previews}';

    protected $description = 'Preview or explicitly grant Closing read access through audited independent administration';

    public function handle(ClosingReadAccessSetup $setup): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('CLOSING_SETUP_REQUIRES_APPROVED_DEPLOYMENT_RUNBOOK');

            return self::FAILURE;
        }
        $administratorId = filter_var($this->option('administrator'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $revision = filter_var($this->option('revision'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($administratorId === false || $this->option('apply') && $revision === false) {
            $this->error('CLOSING_SETUP_ADMIN_AND_REVIEWED_REVISION_REQUIRED');

            return self::FAILURE;
        }
        $administrator = User::whereKey($administratorId)->where('is_active', true)->firstOrFail();
        $role = Role::where('code', $this->argument('role'))->sole();
        $result = $this->option('apply') ? $setup->apply($administrator, $role->id, $revision) : $setup->plan($administrator, $role);
        unset($result['permission_codes']); // Existing non-Closing permissions remain private.
        $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
