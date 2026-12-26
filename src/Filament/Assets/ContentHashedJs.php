<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Filament\Assets;

use AIArmada\CommerceSupport\Filament\Assets\Concerns\ResolvesContentHashVersion;
use Filament\Support\Assets\Js;

final class ContentHashedJs extends Js
{
    use ResolvesContentHashVersion;
}
