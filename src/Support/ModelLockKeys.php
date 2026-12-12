<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Support;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

final class ModelLockKeys
{
    /**
     * @param  list<mixed>  $ids
     * @return list<string>|null
     */
    public static function normalize(Model $model, array $ids): ?array
    {
        $uuidKey = in_array(HasUuids::class, class_uses_recursive($model), true) && in_array($model->getKeyName(), $model->uniqueIds(), true);
        $integerKey = in_array($model->getKeyType(), ['int', 'integer'], true);
        $keys = [];

        foreach ($ids as $id) {
            if (! is_string($id) || mb_trim($id) === '') {
                return null;
            }

            if ($uuidKey) {
                if (! Str::isUuid($id)) {
                    return null;
                }

                $id = mb_strtolower($id);
            } elseif ($integerKey) {
                if (preg_match('/^[+-]?[0-9]+$/D', $id) !== 1) {
                    return null;
                }

                $digits = mb_ltrim($id, '+-0');
                $id = $digits === '' ? '0' : (str_starts_with($id, '-') ? '-' : '') . $digits;

                if (filter_var($id, FILTER_VALIDATE_INT) === false) {
                    return null;
                }
            }

            $keys[] = $id;
        }

        $keys = array_values(array_unique($keys));
        sort($keys, SORT_STRING);

        return $keys;
    }
}
