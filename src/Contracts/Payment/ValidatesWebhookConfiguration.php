<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Contracts\Payment;

interface ValidatesWebhookConfiguration
{
    public function validateWebhookConfiguration(): void;
}
