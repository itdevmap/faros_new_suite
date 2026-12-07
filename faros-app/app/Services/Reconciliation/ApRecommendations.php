<?php
namespace App\Services\Reconciliation;
/** Shared validated ranking with AP vocabulary; scores are rule points, never probability. */
class ApRecommendations extends ArRecommendations {
 public function candidates(array $invoice,array $payments,string $cutoff):array {
  $rows=parent::candidates($invoice,$payments,$cutoff);
  foreach($rows as &$row){foreach(['components','gates'] as $group){if(array_key_exists('customer',$row[$group])){$row[$group]['supplier']=$row[$group]['customer'];unset($row[$group]['customer']);}}foreach(['type','reason'] as $field)$row[$field]=strtr($row[$field],['Incoming'=>'Outgoing','incoming'=>'outgoing','customer'=>'supplier','dana belum dialokasikan'=>'pembayaran belum dialokasikan']);}unset($row);return $rows;
 }
}
