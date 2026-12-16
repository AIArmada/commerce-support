<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Contracts;

use AIArmada\CommerceSupport\Support\ExchangeRateTable;

interface ExchangeRateTableProvider extends ExchangeRateProvider
{
    public function snapshot(): ExchangeRateTable;
}
