<?php

namespace App\Services\Reconciliation;

use App\Support\Decimal as D;
use DomainException;

/** Native-currency instruments only. Missing collections/properties never mean zero. */
class PaymentInstruments
{
    public function total(array $doc, string $currency, string $local): ?string
    {
        try {
            $fc = $currency !== $local;
            $sum = D::add(D::of($doc[$fc ? 'CashSumFC' : 'CashSum'] ?? null, 'sap', false), D::of($doc[$fc ? 'TransferSumFC' : 'TransferSum'] ?? null, 'sap', false));
            foreach ([['PaymentChecks', 'CheckSum', 'Currency'], ['PaymentCreditCards', 'CreditSum', 'CreditCur']] as [$collection, $field, $currencyField]) {
                $header = $field.($fc ? 'FC' : '');
                $headerValue=array_key_exists($header,$doc)?D::of($doc[$header],'sap',false):null;
                if (array_key_exists($collection, $doc)) {
                    if (!is_array($doc[$collection])) { return null; }
                    $value = '0.0000'; $seen = [];
                    foreach ($doc[$collection] as $line) {
                        if (!is_array($line) || !isset($line['LineNum']) || isset($seen[(string)$line['LineNum']]) || ($line[$currencyField] ?? null) !== $currency) { return null; }
                        $seen[(string)$line['LineNum']] = true;
                        $value = D::add($value, D::of($line[$field] ?? null, 'sap', false));
                    }
                    if($headerValue!==null&&D::cmp($headerValue,$value)!==0){return null;}
                } elseif($headerValue!==null){$value=$headerValue;}else{return null;}
                $sum = D::add($sum, $value);
            }
            return $sum;
        } catch (DomainException) { return null; }
    }
}
