<?php

namespace App\Services\Reconciliation;

use App\Models\BankAccount;
use App\Models\SapDataSource;
use App\Models\User;
use App\Models\ZPaymentProposal;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

final class ZPaymentWorkflow
{
    private const AUDIT = 'payment.z_proposal_changed';

    public function available(): bool
    {
        return Schema::hasTable('z_payment_proposals') && Schema::hasTable('z_payment_claims');
    }

    public function proposals(User $actor, BankAccount $account): Builder
    {
        $access = app(AccessControl::class);
        $access->authorize($actor, 'bank.match.view', $account->company_id);
        $source = app(PaymentFindings::class)->source($account);
        $modules = array_filter(['ar', 'ap'], fn ($module) => $access->allows($actor, $module.'.view', $account->company_id));

        return ZPaymentProposal::where('company_id', $account->company_id)->where('sap_data_source_id', $account->sap_data_source_id)
            ->where('bank_account_id', $account->id)->where('company_db', $source->company_db)
            ->where('environment', $source->environment)->whereIn('module', $modules);
    }

    public function verify(ZPaymentProposal $proposal): void
    {
        $evidence = app(MatchingEvidence::class);
        if (! hash_equals($proposal->content_hash, $evidence->hash($this->facts($proposal)))) {
            throw new DomainException('Bukti usulan pembayaran tidak konsisten.');
        }
        $evidence->event(self::AUDIT, $proposal->id, $proposal->content_hash);
    }

    public function assertIncomingReady(User $actor, BankAccount $account, ZPaymentProposal $proposal): void
    {
        $this->verify($proposal);
        $this->assertClaims($proposal);
        $key = 'ar:'.$proposal->invoice_key;
        if ($proposal->module !== 'ar' || $proposal->status !== 'approved'
            || (app(PaymentFindings::class)->read($actor, $account, $proposal->period_start, $proposal->cutoff)[$key] ?? null) !== $proposal->payload) {
            throw new DomainException('Bukti atau saldo invoice AR berubah. Periksa kembali usulan sebelum pengiriman.');
        }
    }

    public function create(User $actor, BankAccount $account, string $start, string $cutoff, string $key): ZPaymentProposal
    {
        [$module] = explode(':', $key, 2);

        return DB::transaction(function () use ($actor, $account, $start, $cutoff, $key, $module) {
            $account = $this->lock($actor, $account, $module.'.reconcile');
            $payload = app(PaymentFindings::class)->read($actor, $account, $start, $cutoff)[$key] ?? null;
            if ($payload === null) {
                throw new DomainException('Temuan ini belum memenuhi syarat usulan pembayaran.');
            }
            $claims = $this->claims($payload);
            $owners = DB::table('z_payment_claims')->where('sap_data_source_id', $account->sap_data_source_id)
                ->whereIn('claim_key', $claims)->lockForUpdate()->pluck('proposal_id')->unique();
            if ($owners->isNotEmpty()) {
                $old = $owners->count() === 1 ? $this->proposals($actor, $account)->find($owners->first()) : null;
                if ($old) {
                    $this->verify($old);
                    if ($old->payload === $payload && $old->status !== 'cancelled') {
                        $this->assertClaims($old);

                        return $old;
                    }
                }
                throw new DomainException('Invoice atau alokasi ini sudah terikat pada usulan lain.');
            }
            $proposal = new ZPaymentProposal;
            $proposal->forceFill(['id' => (string) Str::uuid(), 'company_id' => $account->company_id,
                'sap_data_source_id' => $account->sap_data_source_id, 'bank_account_id' => $account->id,
                'sap_snapshot_id' => $payload['snapshot_id'], 'company_db' => $payload['company_db'], 'environment' => $payload['environment'],
                'module' => $module, 'invoice_key' => $payload['invoice_key'], 'period_start' => $start,
                'cutoff' => $cutoff, 'status' => 'draft', 'version' => 1, 'maker_id' => $actor->id, 'payload' => $payload]);
            $this->save($proposal, $actor);
            DB::table('z_payment_claims')->insert(array_map(fn ($claim) => [
                'sap_data_source_id' => $account->sap_data_source_id, 'claim_key' => $claim, 'proposal_id' => $proposal->id,
            ], $claims));

            return $proposal;
        }, 3);
    }

    public function transition(User $actor, BankAccount $account, string $id, int $version, string $action): void
    {
        $initial = $this->proposals($actor, $account)->findOrFail($id);
        [$permission, $from, $status] = match ($action) {
            'review' => ['review', ['draft'], 'reviewed'],
            'approve' => ['approve', ['reviewed'], 'approved'],
            'cancel' => ['reconcile', ['draft', 'reviewed'], 'cancelled'],
            default => throw new DomainException('Aksi usulan tidak dikenal.'),
        };
        DB::transaction(function () use ($actor, $account, $initial, $version, $permission, $from, $status, $action) {
            $account = $this->lock($actor, $account, $initial->module.'.'.$permission);
            $proposal = $this->proposals($actor, $account)->lockForUpdate()->findOrFail($initial->id);
            $this->verify($proposal);
            $this->assertClaims($proposal);
            if ($proposal->version !== $version || ! in_array($proposal->status, $from, true)) {
                throw new DomainException('Status usulan sudah berubah. Muat ulang halaman.');
            }
            if (($action === 'cancel' && $proposal->maker_id !== $actor->id)
                || ($action !== 'cancel' && in_array($actor->id, [$proposal->maker_id, $proposal->reviewer_id], true))) {
                throw new DomainException('Review dan approval wajib dilakukan oleh pengguna yang berbeda dari pembuat dan reviewer sebelumnya.');
            }
            if ($action !== 'cancel') {
                $key = $proposal->module.':'.$proposal->invoice_key;
                $fresh = app(PaymentFindings::class)->read($actor, $account, $proposal->period_start, $proposal->cutoff)[$key] ?? [];
                if ($fresh !== $proposal->payload) {
                    throw new DomainException('Bukti atau saldo sumber telah berubah. Batalkan draft lama dan buat usulan baru.');
                }
                if ($action === 'approve') {
                    app(AccessControl::class)->lockForMutation(User::findOrFail($proposal->reviewer_id), $proposal->module.'.review', $proposal->company_id);
                }
                $proposal->setAttribute($action === 'review' ? 'reviewer_id' : 'approver_id', $actor->id);
            }
            $proposal->status = $status;
            $proposal->version++;
            $this->save($proposal, $actor);
            if ($status === 'cancelled') {
                DB::table('z_payment_claims')->where('sap_data_source_id', $account->sap_data_source_id)
                    ->where('proposal_id', $proposal->id)->delete();
            }
        }, 3);
    }

    private function lock(User $actor, BankAccount $account, string $permission): BankAccount
    {
        $source = SapDataSource::whereKey($account->sap_data_source_id)->lockForUpdate()->firstOrFail();
        $account = BankAccount::whereKey($account->id)->lockForUpdate()->firstOrFail();
        $access = app(AccessControl::class);
        $access->lockForMutation($actor, $permission, $account->company_id);
        $access->authorize($actor, 'bank.match.view', $account->company_id);
        app(PaymentFindings::class)->assertSource($account, $source);

        return $account;
    }

    private function assertClaims(ZPaymentProposal $proposal): void
    {
        $actual = DB::table('z_payment_claims')->where('sap_data_source_id', $proposal->sap_data_source_id)
            ->where('proposal_id', $proposal->id)->orderBy('claim_key')->pluck('claim_key')->all();
        if ($actual !== $this->claims($proposal->payload)) {
            throw new DomainException('Klaim invoice atau alokasi pada usulan tidak konsisten.');
        }
    }

    private function claims(array $payload): array
    {
        $keys = ['invoice:'.$payload['module'].':'.$payload['invoice_key']];
        foreach ($payload['allocations'] as $leg) {
            $keys[] = 'leg:'.$leg['mutation_id'].'|'.$leg['gl_key'];
        }
        sort($keys, SORT_STRING);

        return $keys;
    }

    private function facts(ZPaymentProposal $proposal): array
    {
        return $proposal->only(['id', 'company_id', 'sap_data_source_id', 'bank_account_id', 'sap_snapshot_id',
            'company_db', 'environment', 'module', 'invoice_key', 'period_start', 'cutoff', 'status', 'version', 'maker_id',
            'reviewer_id', 'approver_id', 'payload']);
    }

    private function save(ZPaymentProposal $proposal, User $actor): void
    {
        $proposal->content_hash = app(MatchingEvidence::class)->hash($this->facts($proposal));
        $proposal->save();
        app(AuditTrailService::class)->append('bank', self::AUDIT, 'z_payment_proposal', $proposal->id, $actor->id, $proposal->company_id,
            after: ['checksum' => $proposal->content_hash, 'status' => $proposal->status, 'version' => $proposal->version]);
    }
}
