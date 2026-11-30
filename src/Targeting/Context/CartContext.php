<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Targeting\Context;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use ReflectionMethod;

/**
 * Cart-specific context for targeting evaluation.
 *
 * Encapsulates all cart-related data used in targeting rules:
 * - Cart value and quantity
 * - Product identifiers (SKUs)
 * - Product categories
 * - Cart items and metadata
 */
readonly class CartContext
{
    /**
     * @param  int  $value  Cart subtotal in minor units (cents)
     * @param  int  $quantity  Total item quantity
     * @param  array<string>  $productIdentifiers  SKUs or product IDs
     * @param  array<string>  $productCategories  Category slugs
     * @param  array<string, mixed>  $metadata  Cart metadata
     * @param  Collection<int, mixed>|null  $items  Cart items collection
     */
    public function __construct(
        public int $value = 0,
        public int $quantity = 0,
        public array $productIdentifiers = [],
        public array $productCategories = [],
        public array $metadata = [],
        public ?Collection $items = null,
    ) {}

    /**
     * Create context from a cart instance.
     */
    public static function fromCart(mixed $cart): self
    {
        if ($cart === null) {
            return new self;
        }

        return new self(
            value: self::extractCartValue($cart),
            quantity: self::extractCartQuantity($cart),
            productIdentifiers: self::extractProductIdentifiers($cart),
            productCategories: self::extractProductCategories($cart),
            metadata: self::extractCartMetadata($cart),
            items: self::extractCartItems($cart),
        );
    }

    public function hasProduct(string $identifier): bool
    {
        return in_array($identifier, $this->productIdentifiers, true);
    }

    public function hasCategory(string $category): bool
    {
        return in_array($category, $this->productCategories, true);
    }

    public function hasMetadata(string $key): bool
    {
        return array_key_exists($key, $this->metadata);
    }

    public function getMetadata(string $key, mixed $default = null): mixed
    {
        return $this->metadata[$key] ?? $default;
    }

    /**
     * Get quantity of a specific product in cart.
     */
    public function getProductQuantity(string $identifier): int
    {
        if ($this->items === null) {
            return 0;
        }

        return $this->items
            ->filter(function ($item) use ($identifier): bool {
                $sku = $item->getAttribute('sku') ?? $item->id ?? null;

                return $sku === $identifier;
            })
            ->sum(fn ($item) => $item->quantity ?? 1);
    }

    private static function extractCartValue(mixed $cart): int
    {
        if (is_object($cart) && method_exists($cart, 'getRawSubtotalWithoutConditions')) {
            return $cart->getRawSubtotalWithoutConditions();
        }

        if (is_object($cart) && method_exists($cart, 'getSubtotal')) {
            return (int) $cart->getSubtotal();
        }

        return 0;
    }

    private static function extractCartQuantity(mixed $cart): int
    {
        if (is_object($cart) && method_exists($cart, 'getItems')) {
            $items = $cart->getItems();
            if ($items instanceof Collection) {
                return $items->sum(fn ($item) => $item->quantity ?? 1);
            }
        }

        if (is_object($cart) && method_exists($cart, 'getTotalQuantity')) {
            return $cart->getTotalQuantity();
        }

        return 0;
    }

    /**
     * @return array<string>
     */
    private static function extractProductIdentifiers(mixed $cart): array
    {
        if (! is_object($cart) || ! method_exists($cart, 'getItems')) {
            return [];
        }

        $items = $cart->getItems();
        if (! $items instanceof Collection) {
            return [];
        }

        return $items
            ->map(function ($item): ?string {
                $sku = $item->getAttribute('sku') ?? null;
                if ($sku !== null) {
                    return (string) $sku;
                }

                $model = $item->associatedModel ?? null;
                if ($model === null) {
                    return $item->id ?? null;
                }

                if (is_object($model) && method_exists($model, 'getSku')) {
                    return $model->getSku();
                }

                if (is_object($model) && property_exists($model, 'sku')) {
                    return $model->sku;
                }

                return $item->id ?? null;
            })
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return array<string>
     */
    private static function extractProductCategories(mixed $cart): array
    {
        if (! is_object($cart) || ! method_exists($cart, 'getItems')) {
            return [];
        }

        $items = $cart->getItems();
        if (! $items instanceof Collection) {
            return [];
        }

        self::preloadAssociatedCategories($items);

        return $items
            ->flatMap(function ($item): array {
                $category = $item->getAttribute('category') ?? null;
                if ($category !== null) {
                    return is_array($category) ? $category : [(string) $category];
                }

                $model = $item->associatedModel ?? null;
                if ($model === null) {
                    return [];
                }

                if (is_object($model) && method_exists($model, 'getCategories')) {
                    return $model->getCategories();
                }

                if ($model instanceof Model && method_exists($model, 'categories') && $model->relationLoaded('categories')) {
                    $categories = $model->getRelationValue('categories');

                    if ($categories instanceof Collection) {
                        return $categories->pluck('slug')->all();
                    }
                }

                if (is_object($model) && property_exists($model, 'category')) {
                    return [$model->category];
                }

                if (is_object($model) && property_exists($model, 'category_id')) {
                    return [(string) $model->category_id];
                }

                return [];
            })
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Eager-load the `categories` relation for associated cart models with one
     * query per model class, so category extraction never lazy-loads per line.
     *
     * @param  Collection<int, mixed>  $items
     */
    private static function preloadAssociatedCategories(Collection $items): void
    {
        /** @var Collection<int, Model> $models */
        $models = $items
            ->filter(fn ($item) => ($item->getAttribute('category') ?? null) === null)
            ->map(fn ($item) => $item->associatedModel ?? null)
            ->filter(fn ($model) => $model instanceof Model
                && ! method_exists($model, 'getCategories')
                && method_exists($model, 'categories')
                && ! $model->relationLoaded('categories'));

        foreach ($models->groupBy(fn (Model $model): string => $model::class) as $group) {
            $keys = $group->map(fn (Model $model) => $model->getKey())
                ->filter(fn ($key) => $key !== null)
                ->unique()
                ->values();

            if ($keys->isEmpty()) {
                continue;
            }

            $first = $group->first();

            if (! $first instanceof Model) {
                continue;
            }

            $class = $first::class;

            $loaded = $class::query()->whereKey($keys->all())->with('categories')->get()
                ->keyBy(fn (Model $model): int | string => $model->getKey());

            foreach ($group as $model) {
                $match = $loaded->get($model->getKey());

                if ($match instanceof Model && $match->relationLoaded('categories')) {
                    $model->setRelation('categories', $match->getRelation('categories'));
                }
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function extractCartMetadata(mixed $cart): array
    {
        if (is_object($cart) && method_exists($cart, 'getAllMetadata')) {
            $metadata = $cart->getAllMetadata();

            return is_array($metadata) ? $metadata : [];
        }

        if (is_object($cart) && method_exists($cart, 'getMetadata')) {
            $metadataMethod = new ReflectionMethod($cart, 'getMetadata');

            if ($metadataMethod->getNumberOfRequiredParameters() > 0) {
                return [];
            }

            $metadata = $cart->getMetadata();

            return is_array($metadata) ? $metadata : [];
        }

        return [];
    }

    /**
     * @return Collection<int, mixed>|null
     */
    private static function extractCartItems(mixed $cart): ?Collection
    {
        if (! is_object($cart) || ! method_exists($cart, 'getItems')) {
            return null;
        }

        $items = $cart->getItems();

        return $items instanceof Collection ? $items : null;
    }
}
