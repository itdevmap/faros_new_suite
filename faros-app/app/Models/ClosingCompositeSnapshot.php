<?php

namespace App\Models;

/** Local projection of actual signed publications; never persisted as a fabricated SAP snapshot. */
class ClosingCompositeSnapshot extends SapSnapshot
{
    public function __construct(array $attributes = [], public array $segments = [], public ?SapSnapshot $master = null, public ?string $factsId = null)
    {
        parent::__construct($attributes);
    }
}
