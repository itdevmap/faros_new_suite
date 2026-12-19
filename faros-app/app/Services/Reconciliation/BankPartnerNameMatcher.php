<?php

namespace App\Services\Reconciliation;

use Illuminate\Support\Str;

/** Deterministic reading of authenticated bank text against one authenticated SAP namespace. */
class BankPartnerNameMatcher
{
    public const VERSION = 'bank-partner-name-v1';
    private const OMIT = ['PT','CV','TBK','PERSERO','LTD','LIMITED','LLC','INC','CORPORATION','CORP','CO','COMPANY','BI','FAST','TRANSFER','TRF','TRSF','DB','CR','KE','DARI','KBB','E','BANKING'];
    private const GENERIC = ['INDONESIA','JAYA','MAKMUR','ABADI','SEJAHTERA','BERSAMA','UTAMA','MANDIRI','PERKASA','SENTOSA','RESOURCES','RESOURCE','TRADING','GROUP','INTERNATIONAL','NASIONAL'];

    public function catalog(array $evidence, string $cutoff): array
    {
        $out = [];
        foreach (app(BankBusinessPartnerEvidence::class)->index($evidence, $cutoff) as $code => $known) {
            $names = [];
            foreach (array_keys($known['names'] ?? []) as $name) {
                $tokens = $this->tokens($name);
                if ($tokens) { $names[implode(' ', $tokens)] = $tokens; }
            }
            $out[$code] = ['names' => array_values($names), 'types' => array_keys($known['types'] ?? [])];
        }
        return $out;
    }

    public function resolve(string $description, string $reference, array $catalog): array
    {
        $empty = ['status'=>'unproven', 'code'=>null, 'method'=>null, 'matched_tokens'=>0, 'candidate_codes'=>[], 'version'=>self::VERSION];
        if (mb_strlen($description) > 2000 || mb_strlen($reference) > 255) { return $empty; }
        $text = $this->normalize($description.' '.$reference);
        $bank = $this->tokens($description);
        $hits = [];
        foreach ($catalog as $code => $known) {
            $normalizedCode = $this->normalize((string) $code);
            if (preg_match('/[A-Z]/', $normalizedCode) && preg_match('/[0-9]/', $normalizedCode) && strlen($normalizedCode) >= 4 && preg_match('/(?:^| )'.preg_quote($normalizedCode, '/').'(?: |$)/D', $text)) {
                $hits[$code] = ['method'=>'exact_native_code', 'matched_tokens'=>count(explode(' ', $normalizedCode))];
            }
            foreach ($known['names'] as $name) {
                $count = count($name);
                $specific = array_diff($name, self::GENERIC);
                if (!$specific || ($count === 1 && strlen($name[0]) < 10) || strlen(implode('', $name)) < 8) { continue; }
                if ($this->contains($bank, $name)) {
                    $hits[$code] ??= ['method'=>'normalized_full_name', 'matched_tokens'=>$count, 'native_name'=>$name];
                    continue;
                }
                // A shortened name must be the terminal prefix of a native name, never an arbitrary fuzzy substring.
                for ($take=$count-1; $take>=2; $take--) {
                    $prefix = array_slice($name, 0, $take);
                    if ($take/$count < 0.6 || strlen(implode('', $prefix)) < 12 || !array_diff($prefix, self::GENERIC)) { continue; }
                    if (array_slice($bank, -$take) === $prefix) {
                        $hits[$code] ??= ['method'=>'unique_terminal_name_prefix', 'matched_tokens'=>$take, 'native_name'=>$name];
                        break;
                    }
                }
            }
        }
        if (!$hits) { return $empty; }
        $codes = array_keys($hits); sort($codes);
        if (count($codes) !== 1 || count($catalog[$codes[0]]['types']) !== 1) {
            return array_replace($empty, ['status'=>'ambiguous', 'candidate_codes'=>$codes]);
        }
        $hit = $hits[$codes[0]];
        $name = $hit['native_name'] ?? [];
        // A shortened claimant in a journal must be unambiguous in the source catalog.
        if ($name && $hit['method'] === 'normalized_full_name' && in_array('PERDIN', $bank, true)) {
            $surname = end($name);
            $hit['unique_surname'] = true;
            foreach ($catalog as $code => $known) {
                if ($code === $codes[0]) {
                    continue;
                }
                foreach ($known['names'] as $otherName) {
                    if (end($otherName) === $surname) {
                        $hit['unique_surname'] = false;
                        break 2;
                    }
                }
            }
        }

        return array_replace($empty, $hit, ['status'=>'matched', 'code'=>(string)$codes[0], 'candidate_codes'=>$codes]);
    }

    public function verify(?array $resolution, array $partner): array
    {
        $status = $resolution['status'] ?? 'unproven';
        $compatible = $status === 'unproven' || ($status === 'matched' && ($resolution['code'] ?? null) === ($partner['code'] ?? null));
        $matched = $status === 'matched' && $compatible && in_array($partner['type'] ?? null, ['customer','vendor'], true)
            && !($partner['name_conflict'] ?? false) && !($partner['type_conflict'] ?? false);
        if ($status === 'matched' && $compatible && !$matched) { $compatible = false; }
        return ['matched'=>$matched, 'compatible'=>$compatible, 'status'=>$matched ? 'matched' : ($compatible ? 'unproven' : ($status === 'ambiguous' ? 'ambiguous' : 'conflict')),
            'method'=>$matched ? $resolution['method'] : null, 'matched_tokens'=>$matched ? $resolution['matched_tokens'] : 0,
            'bank_text_hash'=>$resolution['bank_text_hash'] ?? null, 'version'=>self::VERSION];
    }

    private function normalize(string $text): string
    {
        return trim(preg_replace('/[^A-Z0-9]+/', ' ', strtoupper(Str::ascii($text))));
    }

    private function tokens(string $text): array
    {
        return array_values(array_diff(explode(' ', $this->normalize($text)), self::OMIT, ['']));
    }

    private function contains(array $haystack, array $needle): bool
    {
        for ($i=0; $i<=count($haystack)-count($needle); $i++) {
            if (array_slice($haystack, $i, count($needle)) === $needle) { return true; }
        }
        return false;
    }
}
