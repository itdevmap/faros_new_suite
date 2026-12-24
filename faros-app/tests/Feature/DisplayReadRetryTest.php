<?php

namespace Tests\Feature;

use App\Services\Reconciliation\BankDisplayReadScope;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PDOException;
use Tests\TestCase;

/** No fixtures/writes: exercise complete transaction rollback at root level. */
class DisplayReadRetryTest extends TestCase
{
    public function test_record_changed_retries_with_fresh_reads_and_one_after_commit(): void
    {
        $scope = app(BankDisplayReadScope::class);
        $attempts = $reads = $commits = 0;
        $value = $scope->run(function () use ($scope, &$attempts, &$reads, &$commits) {
            $attempts++;
            $read = function () use (&$reads) {
                return ++$reads;
            };
            $value = $scope->remember('proof', $read);
            $this->assertSame($value, $scope->remember('proof', $read));
            DB::afterCommit(function () use (&$commits) {
                $commits++;
            });
            if ($attempts < 3) {
                throw new QueryException('mysql', 'select 1', [], new PDOException(
                    "SQLSTATE[HY000]: General error: 1020 Record has changed since last read in table 'audit_streams'; try restarting transaction"));
            }

            return $value;
        });
        $this->assertSame(3, $attempts);
        $this->assertSame(3, $reads);
        $this->assertSame(3, $value);
        $this->assertSame(1, $commits);
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_integrity_rejection_is_not_retried_or_committed(): void
    {
        $attempts = $commits = 0;
        try {
            app(BankDisplayReadScope::class)->run(function () use (&$attempts, &$commits) {
                $attempts++;
                DB::afterCommit(function () use (&$commits) {
                    $commits++;
                });
                throw new DomainException('SAP_BANK_GL_PROOF_INVALID');
            });
            $this->fail('Integrity rejection accepted');
        } catch (DomainException $e) {
            $this->assertSame('SAP_BANK_GL_PROOF_INVALID', $e->getMessage());
        }
        $this->assertSame(1, $attempts);
        $this->assertSame(0, $commits);
        $this->assertSame(0, DB::transactionLevel());
    }
}
