<?php

namespace Tests\Unit;

use Tests\Support\IsolatedAlgorithmApplication;

/** Execute the existing grouping regressions without the QA application bootstrap. */
class OfflineBankGroupingTest extends BankGeneralGroupingTest
{
    use IsolatedAlgorithmApplication;
}
