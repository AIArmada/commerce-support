<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Features\UserPreferences\Exceptions;

use DomainException;

final class SavedSearchQuotaExceeded extends DomainException
{
    public function __construct(public readonly int $maximum)
    {
        parent::__construct('Saved search quota exceeded.');
    }
}
