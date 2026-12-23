<?php

namespace App\Services\Reconciliation;

use App\Jobs\WarmBankWorkspaceProjection;
use App\Models\BankAccount;
use App\Models\SapSnapshot;
use App\Models\User;
use App\Support\Decimal as D;
use DomainException;

/** Decompose gross bank minus GL differences using the pairs already shown by Bank-to-GL. */
class BankGlTrace
{
    public const STATUS_LABELS = ['matched' => 'Matched', 'candidate' => 'Perlu Review', 'bank_only' => 'Sisa bank', 'gl_only' => 'Sisa SAP GL'];

    public function rows(array $mutations, array $bank, array $gl, ?string $flow, ?string $status = null, ?string $search = null): array
    {
        $transactions = array_column($mutations, null, 'id');
        $remainingBank = array_map(fn ($row) => D::abs($row['signed']), $bank);
        $remainingGl = array_map(fn ($row) => D::abs($row['signed']), $gl);
        $priority = ['final' => 0, 'allocated' => 1, 'provisional' => 2, 'candidate' => 3];
        $links = array_values(array_filter(array_column($mutations, 'link')));
        usort($links, fn ($a, $b) => $priority[$a['status']] <=> $priority[$b['status']]);

        $rows = [];
        foreach ($links as $link) {
            $bankId = $link['bank_id'];
            $glId = $link['gl_id'];
            $direction = D::cmp($bank[$bankId]['signed'], '0');
            if ($direction === 0 || $direction !== D::cmp($gl[$glId]['signed'], '0')) {
                continue;
            }

            $amount = D::abs($link['amount']);
            foreach ([$remainingBank[$bankId], $remainingGl[$glId]] as $remaining) {
                if (D::cmp($remaining, $amount) < 0) {
                    $amount = $remaining;
                }
            }
            if (D::cmp($amount, '0') === 0) {
                continue;
            }

            $remainingBank[$bankId] = D::sub($remainingBank[$bankId], $amount);
            $remainingGl[$glId] = D::sub($remainingGl[$glId], $amount);
            $rows[] = $this->row($transactions[$bankId], $gl[$glId], $amount, $link['status'])
                + ['case_status' => $link['case_status'] ?? null];
        }

        // Each remainder appears once on its own side, even when a source row has multiple pairs.
        foreach ($remainingBank as $id => $amount) {
            if (D::cmp($amount, '0') > 0 || D::cmp($bank[$id]['signed'], '0') === 0) {
                $rows[] = $this->row($transactions[$id], null, $amount, 'bank_only');
            }
        }
        foreach ($remainingGl as $id => $amount) {
            if (D::cmp($amount, '0') > 0) {
                $rows[] = $this->row(null, $gl[$id], $amount, 'gl_only');
            }
        }

        if ($flow !== null) {
            $rows = array_values(array_filter($rows, fn ($row) => $row['direction'] === $flow && D::cmp($row['difference'], '0') !== 0));
        }
        if ($status !== null) {
            $rows = array_values(array_filter($rows, fn ($row) => $status === $row['status_group']));
        }
        if ($search !== null && $search !== '') {
            $journalNumber = preg_replace('/^JE\s+/i', '', $search);
            $rows = array_values(array_filter($rows, fn ($row) =>
                mb_stripos($row['bank']['description'] ?? '', $search) !== false
                || mb_stripos($row['gl']['description'] ?? '', $search) !== false
                || ($journalNumber !== '' && mb_stripos($row['gl']['journal_key'] ?? '', $journalNumber) !== false)));
        }
        usort($rows, fn ($a, $b) => [
            $a['bank']['date'] ?? $a['gl']['date'], $a['bank']['id'] ?? '', $a['gl']['key'] ?? '',
        ] <=> [
            $b['bank']['date'] ?? $b['gl']['date'], $b['bank']['id'] ?? '', $b['gl']['key'] ?? '',
        ]);

        return $rows;
    }

    private function row(?array $bank, ?array $gl, string $amount, string $status): array
    {
        if ($bank !== null) {
            $bank = array_intersect_key($bank, array_flip(['id', 'date', 'signed', 'description']));
        }
        $direction = D::cmp($bank['signed'] ?? $gl['signed'], '0') < 0 ? 'out' : 'in';
        $difference = match ($status) {
            'bank_only' => $amount,
            'gl_only' => D::sub('0', $amount),
            default => '0.0000',
        };

        return [
            'bank' => $bank,
            'gl' => $gl,
            'direction' => $direction,
            'amount' => $direction === 'out' ? D::sub('0', $amount) : $amount,
            'difference' => $difference,
            'status' => $status,
            'status_group' => in_array($status, ['final', 'provisional', 'allocated'], true) ? 'matched' : $status,
        ];
    }

    public function journalDetails(User $actor, BankAccount $account, SapSnapshot $snapshot, string $cutoff, array $page, array $visible, bool $defer): array
    {
        $details = [];
        foreach ($page['rows'] as $row) {
            if ($row['gl'] !== null) {
                $details[$row['gl']['journal_key']] = null;
            }
        }
        if (! $details) {
            return ['journals' => [], 'state' => null];
        }

        try {
            $objects = app(BankIssueSnapshot::class)->read($account, $snapshot, $cutoff, defer: $defer)['objects'];
        } catch (DomainException $error) {
            if ($error->getMessage() === BankDocumentIssues::EVIDENCE_PENDING && config('queue.default') !== 'sync') {
                WarmBankWorkspaceProjection::dispatch($actor->id, $account->id, $snapshot->id, $cutoff, projectionKind: 'allocation')
                    ->onQueue(config('v2.display_queue', 'reconciliation_display'))->afterCommit();
                app(DisplayRuntime::class)->ensure();

                return ['journals' => [], 'state' => 'pending'];
            }
            if (in_array($error->getMessage(), [BankDocumentIssues::EVIDENCE_PENDING, 'RECON_SNAPSHOT_MEMORY_BUDGET'], true)) {
                return ['journals' => [], 'state' => 'unavailable'];
            }
            throw $error;
        }

        $documents = new BankIssueDocuments($objects, $visible, $account->currency_code);
        foreach ($details as $journal => $_) {
            $details[$journal] = $documents->journalTrace((string) $journal, $cutoff);
        }

        return ['journals' => $details, 'state' => null];
    }
}
