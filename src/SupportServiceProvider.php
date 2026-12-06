<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport;

use AIArmada\CommerceSupport\Contracts\ExchangeRateProvider;
use AIArmada\CommerceSupport\Contracts\OwnerResolverInterface;
use AIArmada\CommerceSupport\Contracts\Payment\PaymentSubjectResolverInterface;
use AIArmada\CommerceSupport\Contracts\PublicDnsResolver;
use AIArmada\CommerceSupport\Drivers\Http\PinnedHttpClient;
use AIArmada\CommerceSupport\Drivers\SystemPublicDnsResolver;
use AIArmada\CommerceSupport\Platform\ExtensionRegistry;
use AIArmada\CommerceSupport\Platform\FeatureCatalog;
use AIArmada\CommerceSupport\Platform\FeatureModule;
use AIArmada\CommerceSupport\Support\AuditableModelRegistry;
use AIArmada\CommerceSupport\Support\ConditionalMigrationLoader;
use AIArmada\CommerceSupport\Support\CurrencyConverter;
use AIArmada\CommerceSupport\Support\LoggableModelRegistry;
use AIArmada\CommerceSupport\Support\NullOwnerResolver;
use AIArmada\CommerceSupport\Support\OwnerContext;
use AIArmada\CommerceSupport\Support\OwnerModelLookup;
use AIArmada\CommerceSupport\Support\OwnerScopeConfigFactory;
use AIArmada\CommerceSupport\Support\OwnerScopeOverride;
use AIArmada\CommerceSupport\Support\Payment\ActorPaymentSubjectDriver;
use AIArmada\CommerceSupport\Support\Payment\GuestPaymentSubjectDriver;
use AIArmada\CommerceSupport\Support\Payment\PaymentSubjectResolver;
use AIArmada\CommerceSupport\Support\Payment\PaymentTimestampColumns;
use AIArmada\CommerceSupport\Support\PublicHttpUrlGuard;
use AIArmada\CommerceSupport\Support\SettingsExchangeRateProvider;
use AIArmada\CommerceSupport\Support\SettingsMigrationPath;
use AIArmada\CommerceSupport\Targeting\Contracts\TargetingEngineInterface;
use AIArmada\CommerceSupport\Targeting\TargetingEngine;
use Filament\Support\Assets\Js;
use Filament\Support\Facades\FilamentAsset;
use Filament\Tables\Table;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Laravel\Octane\Events\RequestReceived;
use Laravel\Octane\Events\RequestTerminated;
use Laravel\Octane\Events\TaskReceived;
use Laravel\Octane\Events\TaskTerminated;
use Laravel\Octane\Events\TickReceived;
use Laravel\Octane\Events\TickTerminated;
use OwenIt\Auditing\AuditingServiceProvider;
use ReflectionClass;
use RuntimeException;
use Spatie\Activitylog\ActivitylogServiceProvider;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;
use Spatie\MediaLibrary\MediaLibraryServiceProvider;
use Spatie\WebhookClient\WebhookClientServiceProvider;

/**
 * Support Service Provider
 *
 * Foundation service provider for all AIArmada Commerce packages.
 * Provides core helper methods, utilities, and base functionality.
 */
final class SupportServiceProvider extends PackageServiceProvider
{
    /** @var array<string, FeatureModule>|null */
    private ?array $featureModules = null;

    public function configurePackage(Package $package): void
    {
        $package
            ->name('commerce-support')
            ->hasConfigFile('commerce-support')
            ->hasMigrations([
                '1970_01_01_000005_create_saved_searches_table',
                '1970_01_01_000006_create_reports_table',
                '1970_01_01_000007_create_notification_preferences_table',
                '1970_01_01_000008_create_languages_table',
                '1970_01_01_000009_create_currencies_table',
                '1970_01_01_000010_create_timezones_table',
                '1970_01_01_000011_create_slug_redirects_table',
            ])
            ->hasCommands([
                Commands\SetupCommand::class,
                Commands\BoostInstallCommand::class,
                Commands\BoostUpdateCommand::class,
                Commands\BoostIndexRulesCommand::class,
                Commands\PublishMigrationsCommand::class,
                Commands\InstallCommand::class,
            ]);

        if (class_exists(Widget::class)) {
            $package->hasViews('commerce-support');
        }
    }

    public function packageRegistered(): void
    {
        $this->app->scoped(OwnerModelLookup::class);
        $this->app->scoped(PaymentTimestampColumns::class);
        $this->registerOwnerResolver();
        $this->registerExchangeRates();
        $this->registerPaymentSubjectResolver();
        $this->registerTargetingEngine();
        $this->registerPinnedHttpTransport();
        $this->registerOctaneListeners();
        $catalog = FeatureCatalog::load(dirname(__DIR__), __NAMESPACE__);
        $this->app->singleton(ExtensionRegistry::class, fn ($app): ExtensionRegistry => new ExtensionRegistry($app, $catalog['extensions']));

        $this->featureModules = [];

        foreach (array_keys($catalog['features']) as $feature) {
            $module = $this->featureModule($feature);
            $module->register($this->app);

            $this->featureModules[$feature] = $module;
        }
    }

    private function registerOctaneListeners(): void
    {
        $flush = static function (): void {
            OwnerContext::flushState();
            OwnerScopeOverride::flushState();

            if (app()->bound(AuditableModelRegistry::class)) {
                app(AuditableModelRegistry::class)->flush();
            }

            if (app()->bound(LoggableModelRegistry::class)) {
                app(LoggableModelRegistry::class)->flush();
            }
        };

        if (class_exists(RequestReceived::class)) {
            $this->app->make('events')->listen(RequestReceived::class, $flush);
        }

        if (class_exists(RequestTerminated::class)) {
            $this->app->make('events')->listen(RequestTerminated::class, $flush);
        }

        if (class_exists(TaskReceived::class)) {
            $this->app->make('events')->listen(TaskReceived::class, $flush);
        }

        if (class_exists(TaskTerminated::class)) {
            $this->app->make('events')->listen(TaskTerminated::class, $flush);
        }

        if (class_exists(TickReceived::class)) {
            $this->app->make('events')->listen(TickReceived::class, $flush);
        }

        if (class_exists(TickTerminated::class)) {
            $this->app->make('events')->listen(TickTerminated::class, $flush);
        }
    }

    private function registerPinnedHttpTransport(): void
    {
        $this->app->singleton(PublicDnsResolver::class, SystemPublicDnsResolver::class);
        $this->app->singleton(PublicHttpUrlGuard::class, fn ($app): PublicHttpUrlGuard => new PublicHttpUrlGuard($app->make(PublicDnsResolver::class)));
        $this->app->singleton(PinnedHttpClient::class);
    }

    public function bootingPackage(): void
    {
        $this->configureFilamentTables();
        $this->registerFilamentAssets();
        $this->registerTagModel();
        $this->loadDependencyMigrations();
        $this->validateMorphKeyType();
        $this->ensureOwnerResolverIsConfiguredWhenOwnerModeEnabled();
    }

    private function registerFilamentAssets(): void
    {
        if (! class_exists(FilamentAsset::class) || ! class_exists(Js::class)) {
            return;
        }

        // Filament 5's FileUpload initializes FilePond only after its root is visible.
        // Schema Tabs hide inactive panels with visibility/position CSS, and activating
        // a tab may not change dimensions, so Filament's observers can miss the change.
        // A later browser resize then triggers initialization, which explains the bug.
        // Keep this shared hook at the Filament integration seam so every
        // AIArmada Filament adapter receives the fix without modifying vendor files.
        // Re-test it against Filament upgrades before removing it.
        FilamentAsset::register([
            Js::make('file-upload-tabs', __DIR__ . '/../resources/js/file-upload-tabs.js'),
        ], 'aiarmada/commerce-support');
    }

    private function configureFilamentTables(): void
    {
        if (! class_exists(Table::class)) {
            return;
        }

        Table::configureUsing(
            static fn (Table $table): Table => $table->deferColumnManager(false),
        );
    }

    private function registerTagModel(): void
    {
        config(['tags.tag_model' => Models\Tag::class]);
        config(['tags.taggable.table_name' => config(
            'commerce-support.database.tables.taggables',
            'taggables',
        )]);
    }

    private function loadDependencyMigrations(): void
    {
        // Registration must not consult live tables: providers boot before
        // migrate:fresh, migrate:refresh and migrate:reset drop anything, so a
        // table-exists check would wrongly skip registration. Run-time safety
        // lives in the migrations themselves (idempotent up methods).

        $settingsMigrationPath = __DIR__ . '/../database/migrations/1970_01_01_000001_create_settings_table.php';

        $publishedSettingsMigrations = glob(database_path('migrations/*_create_settings_table.php'));

        if (is_file($settingsMigrationPath)
            && (! is_array($publishedSettingsMigrations) || $publishedSettingsMigrations === [])) {
            $this->loadMigrationsFrom($settingsMigrationPath);
        }

        $auditsMigrationPath = $this->resolveCommerceSupportAuditMigrationPath()
            ?? $this->resolveDependencyPath(
                AuditingServiceProvider::class,
                'database/migrations/audits.stub',
                'vendor/owen-it/laravel-auditing/database/migrations/audits.stub'
            );

        if ($auditsMigrationPath !== null) {
            ConditionalMigrationLoader::loadFileIfMissing(
                $this,
                $auditsMigrationPath,
                'create_audits_table'
            );
        }

        $activityLogMigrationsPath = $this->resolveDependencyPath(
            ActivitylogServiceProvider::class,
            'database/migrations',
            'vendor/spatie/laravel-activitylog/database/migrations'
        );

        if ($activityLogMigrationsPath !== null) {
            ConditionalMigrationLoader::loadDirectoryIfMissing(
                $this,
                $activityLogMigrationsPath
            );
        }

        $tagsMigrationPath = dirname(__DIR__) . '/database/migrations/1970_01_01_000002_create_tag_tables.php.stub';

        if (is_file($tagsMigrationPath)) {
            ConditionalMigrationLoader::loadFileIfMissing(
                $this,
                $tagsMigrationPath,
                'create_tag_tables'
            );
        }

        $mediaMigrationPath = $this->resolveDependencyPath(
            MediaLibraryServiceProvider::class,
            'database/migrations/create_media_table.php.stub',
            'vendor/spatie/laravel-medialibrary/database/migrations/create_media_table.php.stub'
        );

        if ($mediaMigrationPath !== null) {
            ConditionalMigrationLoader::loadFileIfMissing(
                $this,
                $mediaMigrationPath
            );
        }

        if ($this->shouldLoadWebhookCallsMigration()) {
            $webhookCallsMigrationPath = dirname(__DIR__) . '/database/migrations/1970_01_01_000004_create_webhook_calls_table.php.stub';

            if (is_file($webhookCallsMigrationPath)) {
                ConditionalMigrationLoader::loadFileIfMissing(
                    $this,
                    $webhookCallsMigrationPath,
                    'create_webhook_calls_table'
                );
            }
        }
    }

    private function shouldLoadWebhookCallsMigration(): bool
    {
        if (! class_exists(WebhookClientServiceProvider::class)) {
            return false;
        }

        $configs = config('webhook-client.configs', []);

        if (! is_array($configs)) {
            return false;
        }

        foreach ($configs as $config) {
            if (! is_array($config)) {
                continue;
            }

            $name = $config['name'] ?? null;
            $webhookModel = $config['webhook_model'] ?? null;
            $processWebhookJob = $config['process_webhook_job'] ?? null;

            if (is_string($name) && $name !== ''
                && is_string($webhookModel) && $webhookModel !== ''
                && is_string($processWebhookJob) && $processWebhookJob !== '') {
                return true;
            }
        }

        return false;
    }

    private function resolveDependencyPath(
        string $providerClass,
        string $relativePath,
        string $fallbackBasePath
    ): ?string {
        if (class_exists($providerClass)) {
            $providerFile = (new ReflectionClass($providerClass))->getFileName();

            if (is_string($providerFile) && $providerFile !== '') {
                $packageRoot = dirname($providerFile, 2);
                $resolved = $packageRoot . '/' . mb_ltrim($relativePath, '/');

                if (is_file($resolved) || is_dir($resolved)) {
                    return $resolved;
                }
            }
        }

        $fallback = base_path($fallbackBasePath);

        if (is_file($fallback) || is_dir($fallback)) {
            return $fallback;
        }

        return null;
    }

    private function resolveCommerceSupportAuditMigrationPath(): ?string
    {
        $path = dirname(__DIR__) . '/database/migrations/1970_01_01_000003_create_audits_table.php.stub';

        return is_file($path) ? $path : null;
    }

    private function validateMorphKeyType(): void
    {
        $morphKeyType = (string) config('commerce-support.database.morph_key_type', 'uuid');

        if (! in_array($morphKeyType, ['int', 'uuid', 'ulid'], true)) {
            throw new InvalidArgumentException(
                sprintf('Invalid morph key type: %s (allowed: int, uuid, ulid)', $morphKeyType)
            );
        }

        Schema::defaultMorphKeyType($morphKeyType);
    }

    /**
     * Ensure owner mode is not enabled with the no-op resolver.
     *
     * NullOwnerResolver always returns null for the current owner, which means:
     * - Multi-tenancy is effectively disabled
     * - All data is treated as "global" (no tenant isolation)
     * - Owner scopes will not filter data
     */
    private function ensureOwnerResolverIsConfiguredWhenOwnerModeEnabled(): void
    {
        $ownerModeEnabled = OwnerScopeConfigFactory::fromGlobal()->enabled;

        if (! $ownerModeEnabled) {
            return;
        }

        if (! $this->app->bound(OwnerResolverInterface::class)) {
            throw new RuntimeException('OwnerResolverInterface must be bound when commerce-support owner mode is enabled.');
        }

        $resolver = $this->app->make(OwnerResolverInterface::class);

        if ($resolver instanceof NullOwnerResolver) {
            throw new RuntimeException(
                'NullOwnerResolver is configured while commerce-support owner mode is enabled. ' .
                'Configure commerce-support.owner.resolver with a resolver that implements ' . OwnerResolverInterface::class . '.'
            );
        }
    }

    /**
     * Get the services provided by the provider.
     *
     * @return array<string>
     */
    public function provides(): array
    {
        return [];
    }

    private function registerOwnerResolver(): void
    {
        if ($this->app->bound(OwnerResolverInterface::class)) {
            return;
        }

        /** @var class-string $resolverClass */
        $resolverClass = (string) config('commerce-support.owner.resolver', NullOwnerResolver::class);

        if ($resolverClass === '' || ! class_exists($resolverClass)) {
            throw new InvalidArgumentException(sprintf('Invalid owner resolver class: %s', $resolverClass));
        }

        if (! is_a($resolverClass, OwnerResolverInterface::class, true)) {
            throw new InvalidArgumentException(
                sprintf('%s must implement %s', $resolverClass, OwnerResolverInterface::class)
            );
        }

        $this->app->scoped(OwnerResolverInterface::class, function ($app): OwnerResolverInterface {
            /** @var class-string<OwnerResolverInterface> $resolverClass */
            $resolverClass = (string) config('commerce-support.owner.resolver', NullOwnerResolver::class);

            $resolver = $app->make($resolverClass);

            if (! $resolver instanceof OwnerResolverInterface) {
                throw new InvalidArgumentException(
                    sprintf('%s must implement %s', $resolverClass, OwnerResolverInterface::class)
                );
            }

            return $resolver;
        });
    }

    private function registerExchangeRates(): void
    {
        $this->app->singleton(ExchangeRateProvider::class, SettingsExchangeRateProvider::class);
        $this->app->singleton(CurrencyConverter::class);

        $this->registerSettingsMigrationPath();
    }

    private function registerSettingsMigrationPath(): void
    {
        SettingsMigrationPath::register($this->app, __DIR__ . '/../database/settings');
    }

    private function registerTargetingEngine(): void
    {
        $this->app->singleton(TargetingEngineInterface::class, function (): TargetingEngineInterface {
            return new TargetingEngine;
        });
    }

    public function packageBooted(): void
    {
        foreach ($this->featureModules ?? [] as $module) {
            $module->boot($this->app);
        }
    }

    private function featureModule(string $feature): FeatureModule
    {
        $class = __NAMESPACE__ . '\\Features\\' . $feature . '\\FeatureModule';
        $module = $this->app->make($class);

        if (! $module instanceof FeatureModule) {
            throw new RuntimeException("Invalid feature module [{$class}].");
        }

        return $module;
    }

    private function registerPaymentSubjectResolver(): void
    {
        $this->app->singleton(PaymentSubjectResolver::class, function (): PaymentSubjectResolver {
            $resolver = new PaymentSubjectResolver;
            $resolver->register(new ActorPaymentSubjectDriver);
            $resolver->register(new GuestPaymentSubjectDriver);

            return $resolver;
        });

        $this->app->alias(PaymentSubjectResolver::class, PaymentSubjectResolverInterface::class);
    }
}
