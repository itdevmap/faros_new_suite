<?php

namespace App\Models\Concerns;

use App\Models\SapSnapshotRow;
use App\Services\Sap\CurrentSapDocuments;

trait HasLogicalEvidenceContext
{
    protected function setKeysForSelectQuery($query)
    {
        if ($this instanceof SapSnapshotRow && array_key_exists('row_order', $this->getAttributes())) {
            $query->fromSub(app(CurrentSapDocuments::class)->rows($this->sap_snapshot_id), 'sap_snapshot_rows')->where('sap_snapshot_id', $this->sap_snapshot_id);
        } elseif (array_key_exists('origin_run_id', $this->getAttributes())) {
            $field = substr($this->getTable(), 0, 2).'_analysis_run_id';
            $query->where($field, $this->getAttribute($field));
        } elseif (array_key_exists('origin_result_id', $this->getAttributes())) {
            $query->where('bank_match_result_id', $this->bank_match_result_id);
        }

        return parent::setKeysForSelectQuery($query);
    }

    public function replicate(?array $except = null)
    {
        return parent::replicate(array_merge($except ?? [], ['row_order', 'origin_run_id', 'origin_result_id']));
    }
}
