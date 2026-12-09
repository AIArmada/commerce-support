---
title: Installation
---

# Installation

## Requirements

- PHP 8.6+
- Laravel 13+
- PostgreSQL 19 (latest minor release)

## Composer Installation

```bash
composer require aiarmada/commerce-support
```

The service provider auto-registers via Laravel package discovery.

## AI Guidelines and Skills

Commerce Support ships only its own integration guidance and development skill in `resources/boost/`. Laravel Boost can discover these resources when configured to include `aiarmada/commerce-support`.

Architecture governance is independent of Commerce Support. Applications and standalone packages that choose Dune install `aiarmada/dune` directly as a development dependency and follow its own installation instructions. Commerce Support does not install or publish Dune.

## Publish Configuration

```bash
php artisan vendor:publish --tag=commerce-support-config
```

This creates `config/commerce-support.php`.

## Environment Variables

```env
# Morph key type for polymorphic relations (uuid, ulid, or int)
COMMERCE_MORPH_KEY_TYPE=uuid


# Default currency used by shared money helpers
COMMERCE_DEFAULT_CURRENCY=MYR

# Enable fail-closed owner resolver enforcement for owner-aware apps
COMMERCE_OWNER_ENABLED=false

# Owner resolver class (for multi-tenancy)
COMMERCE_OWNER_RESOLVER=App\Support\TenantOwnerResolver
```

## Owner Resolver Setup

For multi-tenancy, create an owner resolver:

```php
<?php

namespace App\Support;

use AIArmada\CommerceSupport\Contracts\OwnerResolverInterface;
use Illuminate\Database\Eloquent\Model;

class TenantOwnerResolver implements OwnerResolverInterface
{
    public function resolve(): ?Model
    {
        // Option 1: Filament tenancy
        return \Filament\Facades\Filament::getTenant();

        // Option 2: Authenticated user's store
        return auth()->user()?->currentStore;

        // Option 3: Spatie multitenancy
        return \Spatie\Multitenancy\Models\Tenant::current();
    }
}
```

Register in config:

```php
// config/commerce-support.php
'owner' => [
    'resolver' => App\Support\TenantOwnerResolver::class,
],
```

When `COMMERCE_OWNER_ENABLED=true`, boot fails closed if the resolver is still `NullOwnerResolver`, so wire the resolver before enabling owner mode in production.

## Verify Installation

```bash
php artisan list
```

Confirm that `commerce:install` and `commerce:setup` appear in the Artisan command list.

## Interactive Setup

For a guided configuration wizard:

```bash
php artisan commerce:setup
```

This prompts for:
- CHIP payment gateway credentials
- J&T Express shipping credentials

## Installing Other Commerce Packages

Use the unified installer for all commerce packages:

```bash
# List available packages
php artisan commerce:install --list

# Install all migrations
php artisan commerce:install --all

# Install specific packages
php artisan commerce:install --tags=cart-migrations,vouchers-migrations

# Include config files
php artisan commerce:install --all --with-config
```
