---
title: Usage
---

# Usage

This page is the canonical entry point for `aiarmada/commerce-support`. Read it first when you need
to choose the right primitive, contract, or helper before diving into the deeper foundation docs.

## 1. Pick the right support surface

- [Multi-tenancy](14-multi-tenancy.md) — owner scoping, explicit global context, route binding, and write guards
- [Payment Contracts](05-payment-contracts.md) — common payment abstractions for gateway packages
- [Targeting Engine](06-targeting-engine.md) — rule evaluation and eligibility checks
- [Auditing & Logging](07-auditing-logging.md) — shared business logging and compliance auditing
- [Webhooks](08-webhooks.md) — base webhook validation and processing patterns
- [Health Checks](09-health-checks.md) — health-reporting primitives and widget support
- [Traits & Utilities](10-traits-utilities.md) — reusable traits, helpers, and common support utilities
- [Isolation Primitives](11-isolation-primitives.md) — owner-scoped cache, filesystem, queue, and middleware helpers
- [Actions](12-actions.md) — reusable action classes for owner-safe and package-safe orchestration
- [Reference Data](13-reference-data.md) — language lookup tables and ISO 639-1 seeding
- Filament navigation — central menu grouping/hiding for apps that install many `filament-*` packages

## 2. Use the owner-safety primitives by default

When a package stores owner-aware data, start with the owner primitives here instead of inventing a
package-local pattern:

```php
use AIArmada\CommerceSupport\Support\OwnerContext;
use AIArmada\CommerceSupport\Support\OwnerWriteGuard;

OwnerContext::withOwner($owner, function () use ($payload): void {
    OwnerWriteGuard::findOrFailForOwner(Location::class, $payload['location_id']);
});
```

## 3. Reuse shared helpers instead of hand-rolling infrastructure

```php
use AIArmada\CommerceSupport\Support\MoneyNormalizer;
use AIArmada\CommerceSupport\Persistence\OwnerCache;

$amount = MoneyNormalizer::toCents(9990);

$summary = OwnerCache::remember($owner, 'cart.summary', now()->addMinutes(30), function () use ($cart) {
    return $cart->computeSummary();
});
```

`MoneyNormalizer::fromDecimal()` and `MoneyNormalizer::toDecimalString()` accept a currency code as their second argument. They use its minor-unit precision and default to two decimal places when omitted. For example, `MoneyNormalizer::fromDecimal('1.234', 'KWD')` returns `1234`.

`MoneyNormalizer::format()` now defaults to `MYR` when you omit the currency code. Pass an explicit code whenever a downstream package or UI contract needs a different currency.

## 4. Use the shared catalog contracts

`Buyable` and `Priceable` are the canonical contracts for sellable catalog
records. Implement them in the catalog package; Cart, Pricing, Checkout, and
Filament consume them without depending on Products.

```php
use AIArmada\CommerceSupport\Contracts\Buyable;
use AIArmada\CommerceSupport\Contracts\Priceable;
use AIArmada\CommerceSupport\Support\BuyableLineData;
use Illuminate\Database\Eloquent\Model;

final class Variant extends Model implements Buyable, Priceable
{
    public function getBuyableIdentifier(): string
    {
        return (string) $this->getKey();
    }

    public function getBuyableCatalogIdentifier(): ?string
    {
        return (string) $this->product_id;
    }

    public function getBuyableName(): string
    {
        return (string) $this->name;
    }

    public function getBuyablePrice(): int
    {
        return (int) $this->price;
    }

    public function getBuyableCurrency(): string
    {
        return mb_strtoupper((string) $this->currency);
    }

    public function getBuyableAttributes(): array
    {
        return [
            BuyableLineData::ATTRIBUTE_WEIGHT => 750,
            BuyableLineData::ATTRIBUTE_DIMENSIONS => ['length' => 20, 'width' => 10, 'height' => 5],
            BuyableLineData::ATTRIBUTE_REQUIRES_SHIPPING => true,
            BuyableLineData::ATTRIBUTE_IS_TAXABLE => true,
            BuyableLineData::ATTRIBUTE_TAX_CLASS => 'standard',
        ];
    }

    // Implement the remaining stock and quantity-rule methods.
}
```

`BuyableLineData::fromBuyable()` validates the sellable identity, title,
currency, and minor-unit price before Cart writes a line.

## 5. Convert currencies for display only

`CurrencyConverter` folds per-currency minor-unit amounts into reporting totals. Converted totals are approximations for display and aggregation — never feed them into balances, payouts, or any other money movement.

```php
use AIArmada\CommerceSupport\Support\CurrencyConverter;

$converter = app(CurrencyConverter::class);

$converter->convertMinor(47000, 'MYR', 'USD'); // 10000 with MYR => 4.7
$converter->totalMinor(['USD' => 10000, 'MYR' => 47000], 'USD'); // 20000

// null when any leg lacks a rate: render the per-currency breakdown instead.
$converter->totalMinor(['USD' => 10000, 'THB' => 5000], 'USD'); // null
```

Totals refuse partial conversion: when any leg lacks a rate the whole total is null, so callers show a per-currency breakdown instead of a misleading number.

Use `convertMinorResult()` or `totalMinorResult()` when displaying rate provenance. The returned `conversion` field is bound to the same immutable table as the amount. Capture `forReport()` once for a multi-metric report. Do not perform a separate rate lookup after conversion.

## 6. Standardize Filament package navigation

When an application installs many Commerce Filament packages, register the shared navigation plugin once on the panel:

```php
use AIArmada\CommerceSupport\Support\Filament\CommerceNavigationPlugin;

public function panel(Panel $panel): Panel
{
    return $panel
        ->plugins([
            CommerceNavigationPlugin::make(),
            // Other Commerce Filament plugins...
        ]);
}
```

Then configure groups and hidden entries in `config/commerce-support.php` under `filament.navigation`. This keeps menu shape in the application, while packages still register their resources, pages, routes, policies, and owner-scoped queries normally.

## 7. Treat the deep docs as task guides

Use the linked pages above as task-focused guides. `commerce-support` is intentionally broad; the
canonical usage path here helps AI and humans decide which foundation document to read next.

## 8. Console commands

```bash
# Publish migrations and, with --with-config, config for detected Commerce packages
php artisan commerce:install --list
php artisan commerce:install --all
php artisan commerce:install --tags=cart-migrations,affiliates-migrations
php artisan commerce:install --all --with-config

# Publish migration files only, preserving original timestamps
php artisan commerce:publish-migrations --list
php artisan commerce:publish-migrations --all

# Interactive env wizard (CHIP, J&T Express, JSON column type)
php artisan commerce:setup --force

# Reference data seeding
php artisan db:seed --class="AIArmada\CommerceSupport\Database\Seeders\LanguageSeeder"
php artisan db:seed --class="AIArmada\CommerceSupport\Database\Seeders\CurrencySeeder"
php artisan db:seed --class="AIArmada\CommerceSupport\Database\Seeders\TimezoneSeeder"
```

`--dry-run` lists what would be published, `--force` overwrites existing published files, and
`--tags=` accepts `*-migrations` (always) plus `*-config` (only with `--with-config`).


## Authorization foundation

Permission keys are canonical and configuration-free:
`PermissionKey::for('OrderItem', 'viewAny')` returns `order-item.viewAny`, and
`PermissionKey::forModel(Order::class, 'viewAny')` derives the subject from
the model class basename. Register extra model actions and capabilities on
the `PermissionCatalog` singleton (`registerModelActions()`,
`registerCapability()`, `registerEnum()`); authz core merges catalog
capabilities into custom permissions and catalog names into `authz:sync`,
and Filament discovery merges catalog model actions into resource
permissions. Policies can use the `AuthorizesModelPermissions` trait
(`$this->hasModelPermission($user, Model::class, 'viewAny')`), and Filament
surfaces can check abilities with `FilamentGate::allows()` /
`FilamentGate::allowsFor()` / `FilamentGate::authorize()`, which delegate to
`Gate::forUser()` without manual super-admin checks.

## Saved searches and reporting

Set `commerce-support.saved_searches.max_per_owner` to a non-negative integer to enforce an owner quota; `null` means unlimited. Use a nullable text `query`, JSONB `filters` and `meta`, nullable geographic radius and coordinates (`radius_km`, `lat`, `lng`), and the generic `NotificationCadence` values in `notify`. Host-specific filter keys remain in `filters`. `CreateSavedSearch`, `DeleteOwnerSavedSearchesAction`, and `RestoreOwnerSavedSearchesAction` serialize changes on the persisted owner row. The reporting lifecycle uses `Open`, `Triaged`, `Resolved`, and `Dismissed`, with explicit reopening to `Open`. First terminal timestamps remain recorded across reopen operations. `ManageReportActorLifecycleAction` preserves report history when reporter or handler identities are detached. `DeleteReports::execute($ids, $actor)` requires a persisted authenticatable actor on the report connection. Register the separate `ReportPermission` Gate abilities (`UpdateReport`, `TransitionReport`, `DeleteReport`); every selected existing report must be authorized before deletion begins. Update permission does not imply deletion permission.


## Slug redirects

`RecordSlugRedirectAction` maintains historical source paths for a persisted redirectable identity. Hosts supply canonical local paths and optionally implement `FirstSlugVisitReader`; no analytics package is required. `SaveSlugRedirectAction` validates and saves a manual redirect, `ResolveSlugRedirectAction` resolves a path to its final destination, and `MarkSlugRedirectUsedAction`, `DeleteSlugRedirectAction`, and `PurgeSlugRedirectsAction` own usage and cleanup writes. Graph mutations serialize on a PostgreSQL transaction-scoped advisory lock and reject self-redirects, cycles, and cross-record redirect chains. Save and record lock the persisted redirectable before acquiring the graph lock; this is compatible with callers such as CanonicalSlug that already hold the target row lock. Delete and purge acquire the graph lock without taking target row locks. Destination-path equality lookups use a PostgreSQL hash index. The source path uses a PostgreSQL hash-backed equality exclusion constraint instead of a B-tree unique index: exact source uniqueness and equality lookup are preserved even when a full-length multibyte destination becomes a historical source. Apply the owning base migration on a clean schema.
