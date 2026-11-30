<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Support;

use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Grammar;

final readonly class IdentifierExpression implements Expression
{
    /**
     * @param  literal-string  $template
     * @param  list<string|Expression>  $identifiers
     * @param  list<int>  $tableIndexes
     */
    public function __construct(
        private string $template,
        private array $identifiers,
        private array $tableIndexes = [],
    ) {}

    public function getValue(Grammar $grammar): string
    {
        $values = [];

        foreach ($this->identifiers as $index => $identifier) {
            $values[] = $identifier instanceof Expression
                ? $identifier->getValue($grammar)
                : (in_array($index, $this->tableIndexes, true) ? $grammar->wrapTable($identifier) : $grammar->wrap($identifier));
        }

        return vsprintf($this->template, $values);
    }
}
