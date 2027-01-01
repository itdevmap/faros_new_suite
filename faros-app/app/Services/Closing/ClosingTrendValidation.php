<?php

namespace App\Services\Closing;

/** Validate the same movement/closing basis and signs used by the visible COA report. */
class ClosingTrendValidation
{
    public function rows(array $data, string $start, string $end, array $postedCodes): array
    {
        $keys = [];
        $accounts = [];
        $unavailable = [];
        foreach ($data['members'] as $member) {
            foreach ($member['accounts'] as $code => $account) {
                if (! in_array((string) $code, $postedCodes, true)) {
                    continue;
                }
                if (! in_array($account['basis'], ['movement', 'closing'], true) || ! in_array($account['sign'], [1, -1], true)) {
                    $unavailable[] = ['code' => (string) $code, 'reason' => 'COA_BASIS_OR_SIGN_UNMAPPED'];

                    continue;
                }
                $keys[] = $account['key'];
                $accounts[] = ['account' => $account, 'company_id' => $member['company']->id];
            }
        }
        $report = app(ClosingReport::class)->build($data, ['start' => $start, 'end' => $end, 'coa' => array_values(array_unique($keys))]);
        $month = substr($end, 0, 7);
        $rows = [];
        $basis = [];
        foreach ($accounts as $member) {
            $a = $member['account'];
            $amount = $report['series'][$a['key']][$member['company_id']][$month] ?? null;
            if ($amount === null) {
                $unavailable[] = ['code' => $a['code'], 'reason' => 'COA_HISTORY_OR_MOVEMENT_UNAVAILABLE'];

                continue;
            }
            $rows[] = ['key' => 'coa:'.$a['code'], 'amount' => $amount];
            $basis['coa:'.$a['code']] = ['basis' => $a['basis'], 'sign' => $a['sign']];
        }

        return compact('rows', 'unavailable', 'basis');
    }
}
