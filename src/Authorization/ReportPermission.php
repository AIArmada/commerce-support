<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Authorization;

use AIArmada\CommerceSupport\Authorization\Contracts\DescribesPermission;

enum ReportPermission: string implements DescribesPermission
{
    case UpdateReport = 'commerce-support.updateReport';
    case TransitionReport = 'commerce-support.transitionReport';
    case DeleteReport = 'commerce-support.deleteReport';

    public function label(): string
    {
        return match ($this) {
            self::UpdateReport => 'Update report',
            self::TransitionReport => 'Transition report',
            self::DeleteReport => 'Delete report',
        };
    }
}
