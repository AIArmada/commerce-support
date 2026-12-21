<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Authorization\Contracts;

interface DescribesPermission
{
    public function label(): string;
}
