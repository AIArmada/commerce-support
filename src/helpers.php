<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder as SchemaBuilder;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\Schema;

if (! function_exists('commerce_morph_key')) {
    /**
     * Add a nullable morph ID using Laravel's configured default morph key type.
     */
    function commerce_morph_key(Blueprint $table, string $prefix): void
    {
        $column = "{$prefix}_id";

        if (SchemaBuilder::$defaultMorphKeyType === 'ulid') {
            $table->ulid($column)->nullable();

            return;
        }

        if (SchemaBuilder::$defaultMorphKeyType === 'uuid') {
            $table->uuid($column)->nullable();

            return;
        }

        $table->unsignedBigInteger($column)->nullable();
    }
}

if (! function_exists('commerce_schema_create_if_missing')) {
    /**
     * Create a table only when it does not already exist.
     *
     * @param  Closure(Blueprint): void  $callback
     */
    function commerce_schema_create_if_missing(string $table, Closure $callback): void
    {
        if (Schema::hasTable($table)) {
            return;
        }

        Schema::create($table, $callback);
    }
}

if (! function_exists('commerce_csrf_middleware')) {
    /**
     * Resolve the framework CSRF middleware across the supported framework variants.
     *
     * @return class-string
     */
    function commerce_csrf_middleware(): string
    {
        $preventRequestForgery = 'Illuminate\\Foundation\\Http\\Middleware\\PreventRequestForgery';

        if (class_exists($preventRequestForgery)) {
            return $preventRequestForgery;
        }

        return VerifyCsrfToken::class;
    }
}

if (! function_exists('currency_symbol')) {
    /**
     * Get currency symbol for display in forms/tables.
     *
     * @param  string|null  $code  Currency code, defaults to config
     * @return string Currency symbol (RM, $, €, etc.)
     */
    function currency_symbol(?string $code = null): string
    {
        $code ??= config('commerce-support.currency.default', 'MYR');

        return match ($code) {
            'MYR' => 'RM',
            'USD' => '$',
            'EUR' => '€',
            'GBP' => '£',
            'JPY' => '¥',
            'SGD' => 'S$',
            'AUD' => 'A$',
            default => mb_strtoupper($code),
        };
    }
}
