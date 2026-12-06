<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Features\Reporting\Api;

enum ReportStatus: string
{
    case Open = 'open';
    case Triaged = 'triaged';
    case Resolved = 'resolved';
    case Dismissed = 'dismissed';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Open',
            self::Triaged => 'Triaged',
            self::Resolved => 'Resolved',
            self::Dismissed => 'Dismissed',
        };
    }
}
