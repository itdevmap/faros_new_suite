<?php

/** Synthetic algorithm-only benchmark. No app bootstrap, DB, network or job execution. */
require dirname(__DIR__, 2).'/vendor/autoload.php';

use App\Services\Reconciliation\BankGeneralGrouping;
use App\Services\Reconciliation\MatchingEvidence;
use App\Services\Reconciliation\PaymentJournalIndex;
use App\Services\Reconciliation\SourceApplicationIndex;
use App\Support\Decimal;
use Tests\Fixtures\AlgorithmParity\LegacyBankGeneralGrouping;
use Tests\Support\AlgorithmParityData as Data;
use Tests\Support\IsolatedAlgorithmApplication;

$application = new class
{
    use IsolatedAlgorithmApplication {
        setUp as public boot;
        tearDown as public close;
    }
};
$application->boot();
$measure = function (callable $work): array {
    $times = [];
    $digest = null;
    for ($repeat = 0; $repeat < 3; $repeat++) {
        $start = hrtime(true);
        $result = $work();
        $times[] = (hrtime(true) - $start) / 1e6;
        $hash = (new MatchingEvidence)->hash($result);
        if ($digest !== null && $digest !== $hash) {
            throw new RuntimeException('NONDETERMINISTIC_BENCHMARK');
        }
        $digest = $hash;
    }
    sort($times);

    return ['median_ms' => round($times[1], 3), 'runs_ms' => $times, 'result_hash' => $digest];
};
try {
    $entries = [];
    for ($n = 0; $n < 10000; $n++) {
        $entries[] = ['OriginalJournal' => 'ttVendorPayment', 'Original' => (string) ($n % 1000), 'JdtNum' => $n];
    }
    $report = ['scope' => 'Synthetic algorithms only; includes index construction, excludes SQL/snapshot/HTTP.', 'repeats' => 3];
    $report['ap_journal_lookup']['before'] = $measure(function () use ($entries) {
        $result = [];
        for ($n = 0; $n < 1000; $n++) {
            $key = (string) $n;
            $result[] = array_values(array_filter($entries, fn ($j) => ($j['OriginalJournal'] ?? null) === 'ttVendorPayment' && (string) ($j['Original'] ?? '') === $key));
        }

        return $result;
    });
    $report['ap_journal_lookup']['after'] = $measure(function () use ($entries) {
        $index = new PaymentJournalIndex($entries, 'ttVendorPayment');
        $result = [];
        for ($n = 0; $n < 1000; $n++) {
            $result[] = $index->forPayment((string) $n);
        }

        return $result;
    });
    $applications = [];
    for ($n = 0; $n < 2000; $n++) {
        $applications[] = ['kind' => 'payment', 'source_key' => (string) ($n % 500), 'amount' => '1.1234'];
    }
    $report['source_applications']['before'] = $measure(function () use ($applications) {
        $result = [];
        for ($n = 0; $n < 2000; $n++) {
            $key = (string) ($n % 500);
            $apps = array_values(array_filter($applications, fn ($a) => $a['kind'] === 'payment' && $a['source_key'] === $key));
            $result[] = ['verified' => (bool) $apps, 'amount' => $apps ? Decimal::sum(array_column($apps, 'amount')) : null];
        }

        return $result;
    });
    $report['source_applications']['after'] = $measure(function () use ($applications) {
        $index = new SourceApplicationIndex(['i' => ['applications' => $applications]]);
        $result = [];
        for ($n = 0; $n < 2000; $n++) {
            $result[] = $index->summary('i', 'payment', (string) ($n % 500));
        }

        return $result;
    });
    $bank = [Data::bank('bank', '100')];
    $gl = [];
    for ($n = 0; $n < 2000; $n++) {
        $gl[sprintf('%05d:0', $n)] = Data::line('50');
    }
    $policy = array_replace(config('bank_matching.general_grouping'), ['many_to_one' => false, 'many_to_many' => false]);
    $report['bank_grouping']['before'] = $measure(fn () => (new LegacyBankGeneralGrouping)->proposals(Data::account(), $gl, $bank, $policy));
    $report['bank_grouping']['after'] = $measure(fn () => (new BankGeneralGrouping)->proposals(Data::account(), $gl, $bank, $policy));
    foreach (['ap_journal_lookup', 'source_applications', 'bank_grouping'] as $scenario) {
        $report[$scenario]['equivalent'] = $report[$scenario]['before']['result_hash'] === $report[$scenario]['after']['result_hash'];
        if (! $report[$scenario]['equivalent']) {
            throw new RuntimeException('PARITY_FAILED:'.$scenario);
        }
    }
    $report['peak_allocated_mib'] = round(memory_get_peak_usage(true) / 1048576, 2);
    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
} finally {
    $application->close();
}
