---
title: Configuration
---

# Configuration

## Configuration File

The published `config/commerce-support.php` has these top-level keys, in this order:

```php
<?php

use AIArmada\CommerceSupport\Support\NullOwnerResolver;

return [
    /*
    |--------------------------------------------------------------------------
    | Database
    |--------------------------------------------------------------------------
    */
    'database' => [
        // Morph key type: 'uuid', 'ulid', or 'int'
        'morph_key_type' => env('COMMERCE_MORPH_KEY_TYPE', 'uuid'),
        'tables' => [
            'saved_searches' => env('COMMERCE_SUPPORT_TABLE_SAVED_SEARCHES', 'saved_searches'),
            'reports' => env('COMMERCE_SUPPORT_TABLE_REPORTS', 'reports'),
            'notification_preferences' => env('COMMERCE_SUPPORT_TABLE_NOTIFICATION_PREFERENCES', 'notification_preferences'),
            'languages' => env('COMMERCE_SUPPORT_TABLE_LANGUAGES', 'languages'),
            'currencies' => env('COMMERCE_SUPPORT_TABLE_CURRENCIES', 'currencies'),
            'timezones' => env('COMMERCE_SUPPORT_TABLE_TIMEZONES', 'timezones'),
            'tags' => env('COMMERCE_SUPPORT_TABLE_TAGS', 'tags'),
            'taggables' => env('COMMERCE_SUPPORT_TABLE_TAGGABLES', 'taggables'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Defaults
    |--------------------------------------------------------------------------
    */
    'currency' => [
        'default' => env('COMMERCE_DEFAULT_CURRENCY', 'MYR'),
        'exchange_rates' => [
            'base' => env('COMMERCE_EXCHANGE_RATE_BASE', 'USD'),
            'rates' => [
                // Units per one base unit: 1 USD = 4.70 MYR.
                // 'MYR' => 4.7,
            ],
            'history' => [
                // Dated snapshots for historical reporting, keyed by Y-m-d.
                // '2026-01-01' => ['MYR' => 4.2],
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Features
    |--------------------------------------------------------------------------
    */
    'owner' => [
        // Global owner scope defaults and resolver enforcement
        'enabled' => env('COMMERCE_OWNER_ENABLED', false),
        'include_global' => env('COMMERCE_OWNER_INCLUDE_GLOBAL', false),
        'auto_assign_on_create' => env('COMMERCE_OWNER_AUTO_ASSIGN_ON_CREATE', true),
        'owner_type_column' => env('COMMERCE_OWNER_TYPE_COLUMN', 'owner_type'),
        'owner_id_column' => env('COMMERCE_OWNER_ID_COLUMN', 'owner_id'),

        // Class implementing OwnerResolverInterface
        'resolver' => env('COMMERCE_OWNER_RESOLVER', NullOwnerResolver::class),

        // Optional morph type for team-aware integrations
        'team_type' => env('COMMERCE_OWNER_TEAM_TYPE'),
    ],

    'targeting' => [
        'trust_proxy_headers' => env('COMMERCE_TARGETING_TRUST_PROXY_HEADERS', false),
    ],

    'filesystem' => [
        'disk' => env('COMMERCE_FILESYSTEM_DISK'),
    ],

    'health' => [
        // Gate ability required to view CommerceHealthWidget
        'view_ability' => 'viewCommerceHealth',
    ],

    'filament' => [
        'navigation' => [
            'enabled' => true,
            'top_bar' => false,
            'groups' => [],
            'packages' => [],
            'items' => [],
        ],
    ],
];
```

## Configuration Options

### Database Settings

#### `morph_key_type`

Controls the Schema default morph key type for polymorphic relationships. For owner columns it applies only to morphs declared with the guideline-literal `nullableMorphs('owner')`; migrations that declare an explicit `nullableUuidMorphs('owner')` ignore this setting, as do non-owner holder morphs with explicit string or uuid columns (seating hosts and holders, pass registrations), which stay independent so they keep accepting both integer-like and uuid keys whatever the owner key shape is. Packages that document non-owner morph columns as following this setting (for example Cashier CHIP `billable_id` and CHIP customer `subject_id`) choose their column type from this value while keeping owner columns UUID.

| Value | Description |
|-------|-------------|
| `uuid` | UUIDs (default, recommended) |
| `ulid` | ULIDs |
| `int` | Auto-incrementing integers (unsupported — see below) |

> **Warning**: `morph_key_type=int` is effectively unsupported. Only some owner migrations use `nullableMorphs('owner')`; the rest pin `nullableUuidMorphs('owner')`, so `int` produces a mixed schema (bigint owner columns next to uuid ones) and uuid-keyed owners become unwritable on strict drivers. Use uuid (or ulid) owner keys. Apps that must keep integer owners should plan a migration to uuid keys instead of setting `int`.

```php
'database' => [
    'morph_key_type' => 'uuid',
],
```

#### `tables`

Physical table names for the shared reference tables. Every model reads its own
name from this map (`getTable()`), so remapping here also remaps the matching
migrations.

**Default:** `saved_searches`, `reports`, `notification_preferences`,
`languages`, `currencies`, `timezones`, `tags`, `taggables`

```php
'database' => [
    'tables' => [
        'currencies' => 'currencies',
        'languages' => 'languages',
    ],
],
```

### Owner Settings

#### `enabled`

Global default for owner scoping across the monorepo.

**Default:** `false`

When `true`, Commerce Support fails closed during boot if `OwnerResolverInterface` resolves to `NullOwnerResolver`. This prevents an application from enabling owner mode while silently running without tenant isolation.

```php
'owner' => [
    'enabled' => true,
    'resolver' => App\Support\TenantOwnerResolver::class,
    'team_type' => App\Models\Team::class,
],
```

Each setting is resolved independently: explicit model override, non-null package `owner` setting, non-null global `commerce-support.owner` setting, then the corresponding `OwnerScopeConfig::DEFAULT_*` constant. Explicit `false` is never treated as missing.

| Setting | System default |
| --- | --- |
| `enabled` | `false` |
| `include_global` | `false` |
| `auto_assign_on_create` | `true` |
| `owner_type_column` | `owner_type` |
| `owner_id_column` | `owner_id` |

Use `OwnerScopeConfigFactory::fromConfig('products.owner')` or the model's `ownerScopeConfig()` rather than reading individual config keys directly. The configured column names must match the actual database schema.

#### `team_type`

Optional morph type used by team-aware integrations when the owner is represented by a dedicated team model. Leave it `null` unless the application needs an explicit team morph class.

**Default:** `null`

#### `resolver`

The class responsible for resolving the current tenant/owner context.

**Default:** `NullOwnerResolver::class` (single-tenant/no-owner mode)

```php
'owner' => [
    'resolver' => App\Support\TenantOwnerResolver::class,
],
```

### Currency Settings

#### `exchange_rates`

Static exchange rates for reporting-only conversion. Rates are units per one base unit, so with base `USD`, `['MYR' => 4.7]` prices one USD at 4.70 MYR. The base always implies `1.0`; unknown, zero, and negative rates resolve to null so callers fail soft.

```php
'currency' => [
    'default' => 'MYR',
    'exchange_rates' => [
        'base' => 'USD',
        'rates' => ['MYR' => 4.7, 'EUR' => 0.92],
        'history' => ['2026-01-01' => ['MYR' => 4.2]],
    ],
],
```

Pass `$asOf` to `rate()`, `convertMinor()`, or `totalMinor()` to use dated historical evidence only. Snapshots on or before that date compose oldest first, without borrowing any undated current rate. Before the first snapshot or when any required currency leg is missing, the result is null. Omit `$asOf` only for explicitly current reporting. Use `forReport()` to capture one immutable built-in rate table across related totals; disclosure distinguishes the requested valuation date, actual settings/config source and per-currency quote dates. Current rates are undated. Custom providers retain the contract and may supply an immutable table through `ExchangeRateTableProvider`; otherwise per-leg provenance is unavailable. Conversion uses source and target currency precision, half-away-from-zero rounding and checked integer results; missing, invalid or overflowing conversions cannot produce a partial total.

For provenance, use `convertMinorResult()` or `totalMinorResult()`. Each result binds its amount and disclosure to the same built-in rate snapshot; there is no separate post-conversion disclosure lookup. `forReport()` pins one table across multiple operations. Custom providers without rate evidence return null source and dates; failed and identity-only conversions do not claim rate provenance.

To feed rates from a database table or a live provider, bind your own `AIArmada\CommerceSupport\Contracts\ExchangeRateProvider` singleton — `CurrencyConverter` resolves it from the container. Custom providers must honor `$asOf` the same way.

The default provider reads the `commerce-exchange-rates` settings group first and falls back to this config when settings are unmigrated, so config-driven deployments keep working unchanged. Manage settings at runtime through the filament-commerce-support Exchange Rates page: edit the base and current rates, and snapshot them to append a dated history entry for historical reporting.

### Targeting Settings

#### `trust_proxy_headers`

Whether proxy/CDN-style request headers (`X-Channel`, `CF-IPCountry`,
`X-Region`, `X-City`, `X-Timezone`, ...) may steer targeting channel, geo,
and timezone resolution.

**Default:** `false`

Keep this disabled unless the deployment guarantees these headers originate
from trusted infrastructure. Shoppers can otherwise set them directly and
steer discount-gating rules. Prefer passing server-resolved values through
targeting `metadata`. See [Targeting Engine](./06-targeting-engine.md).

```php
'targeting' => [
    'trust_proxy_headers' => false,
],
```

### Filesystem Settings

#### `disk`

Optional disk name used by `OwnerFilesystem` for all owner-scoped file
operations. Set it to a private disk to guarantee tenant files never land
on a public default disk.

**Default:** `null` (uses the application default disk)

```php
'filesystem' => [
    'disk' => 'local',
],
```

### Health Settings

#### `view_ability`

Gate ability required by `CommerceHealthWidget::canView()`.

**Default:** `viewCommerceHealth`

```php
'health' => [
    'view_ability' => 'viewCommerceHealth',
],
```

Define the ability in your application's authorization layer:

```php
Gate::define('viewCommerceHealth', fn (User $user): bool => $user->isAdmin());
```

### Filament Navigation Settings

#### `enabled`

Enables the central Commerce navigation builder when `CommerceNavigationPlugin` is registered on a panel.

**Default:** `true`

#### `top_bar`

Renders the Commerce navigation entries in the Filament top bar instead of the
sidebar.

**Default:** `false`

#### `groups`

Defines the preferred group order and group presentation.

```php
'filament' => [
    'navigation' => [
        'groups' => [
            'Catalog' => ['label' => 'Catalog', 'sort' => 10],
            'Sales' => ['label' => 'Sales', 'sort' => 20],
            'Operations' => ['label' => 'Operations', 'sort' => 30, 'collapsed' => true],
        ],
    ],
],
```

#### `packages`

Sets defaults for all navigation items from a Commerce Filament package. Package-specific item keys can hide individual menu entries or override their group/sort.

```php
'filament' => [
    'navigation' => [
        'packages' => [
            'filament-products' => [
                'group' => 'Catalog',
                'items' => [
                    'products' => ['sort' => 10],
                    'attributes' => ['visible' => false],
                ],
            ],
            'filament-orders' => [
                'group' => 'Sales',
            ],
        ],
    ],
],
```

#### `items`

Overrides a single resource or page by class string. This is the most precise option and works even when a package item key is not obvious.

```php
'filament' => [
    'navigation' => [
        'items' => [
            AIArmada\FilamentProducts\Resources\AttributeResource::class => [
                'visible' => false,
            ],
            AIArmada\FilamentGrowth\Pages\GrowthDashboard::class => [
                'group' => 'Insights',
                'sort' => 5,
            ],
        ],
    ],
],
```

Supported item keys are `visible`, `hidden`, `group`, `parent_item`, and `sort`. Hiding navigation does not authorize or block direct URL access; use policies and owner scoping for security.

## Environment Variables

| Variable | Default | Description |
|----------|---------|-------------|
| `COMMERCE_MORPH_KEY_TYPE` | `uuid` | Polymorphic key type |
| `COMMERCE_SUPPORT_TABLE_LANGUAGES` | `languages` | Shared language reference table |
| `COMMERCE_SUPPORT_TABLE_CURRENCIES` | `currencies` | Shared currency reference table |
| `COMMERCE_SUPPORT_TABLE_TIMEZONES` | `timezones` | Shared timezone reference table |
| `COMMERCE_DEFAULT_CURRENCY` | `MYR` | Default currency code used by `MoneyNormalizer::format()`, `FormatsMoney`, and `currency_symbol()` |
| `COMMERCE_EXCHANGE_RATE_BASE` | `USD` | Reporting base currency for static exchange rates |
| `COMMERCE_OWNER_ENABLED` | `false` | Global owner scope default; requires a concrete owner resolver when enabled |
| `COMMERCE_OWNER_INCLUDE_GLOBAL` | `false` | Include global records by default |
| `COMMERCE_OWNER_AUTO_ASSIGN_ON_CREATE` | `true` | Automatically assign the current owner |
| `COMMERCE_OWNER_TYPE_COLUMN` | `owner_type` | Default owner type column |
| `COMMERCE_OWNER_ID_COLUMN` | `owner_id` | Default owner ID column |
| `COMMERCE_OWNER_RESOLVER` | `NullOwnerResolver::class` | Owner resolver class |
| `COMMERCE_OWNER_TEAM_TYPE` | `null` | Optional owner team morph class |
| `COMMERCE_TARGETING_TRUST_PROXY_HEADERS` | `false` | Allow proxy/CDN headers to steer targeting resolution |
| `COMMERCE_FILESYSTEM_DISK` | `null` | Disk used by `OwnerFilesystem` |
| `COMMERCE_SUPPORT_TABLE_SAVED_SEARCHES` | `saved_searches` | Shared saved-search table |
| `COMMERCE_SUPPORT_TABLE_REPORTS` | `reports` | Shared report table |
| `COMMERCE_SUPPORT_TABLE_NOTIFICATION_PREFERENCES` | `notification_preferences` | Shared notification-preference table |
| `COMMERCE_SUPPORT_TABLE_TAGS` | `tags` | Shared tag table |
| `COMMERCE_SUPPORT_TABLE_TAGGABLES` | `taggables` | Shared taggable pivot table |

## JSONB columns

Use `$table->jsonb('items')` directly in migrations.

## Per-Package Configuration

Each commerce package can define its own owner scope configuration:

```php
// In package config (e.g., config/cart.php)
'owner' => [
    'enabled' => env('CART_OWNER_ENABLED'),
    'include_global' => env('CART_OWNER_INCLUDE_GLOBAL'),
    'auto_assign_on_create' => env('CART_OWNER_AUTO_ASSIGN_ON_CREATE'),
],
```

Models use `HasOwnerScopeConfig` to read from their package's config:

```php
use AIArmada\CommerceSupport\Traits\HasOwner;
use AIArmada\CommerceSupport\Traits\HasOwnerScopeConfig;

class CartModel extends Model
{
    use HasOwner, HasOwnerScopeConfig;

    protected static string $ownerScopeConfigKey = 'cart.owner';
    protected static ?bool $ownerScopeEnabled = null;
    protected static ?bool $ownerScopeIncludeGlobal = null;
}
```
