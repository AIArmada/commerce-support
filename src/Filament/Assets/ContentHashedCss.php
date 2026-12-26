<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Filament\Assets;

use AIArmada\CommerceSupport\Filament\Assets\Concerns\ResolvesContentHashVersion;
use Filament\Support\Assets\Css;

final class ContentHashedCss extends Css
{
    use ResolvesContentHashVersion;
}
