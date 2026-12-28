<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Features\UserPreferences\Actions;

use AIArmada\CommerceSupport\Features\UserPreferences\Models\NotificationPreference;
use AIArmada\CommerceSupport\Features\UserPreferences\Support\NotificationPreferenceContent;
use AIArmada\CommerceSupport\Support\ModelLockKeys;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Arr;
use InvalidArgumentException;

final readonly class SaveNotificationPreference
{
    /** @param array<string,mixed> $content */
    public function execute(Model & Authenticatable $user, array $content, ?string $id = null): NotificationPreference
    {
        $preferenceModel = new NotificationPreference;

        if (! $user->exists || $user->getConnection() !== $preferenceModel->getConnection()) {
            throw new InvalidArgumentException('The user must be persisted.');
        }

        if ($id !== null) {
            $keys = ModelLockKeys::normalize($preferenceModel, [$id]);

            if ($keys === null) {
                throw (new ModelNotFoundException)->setModel(NotificationPreference::class, [$id]);
            }

            $id = $keys[0];
        }

        $preference = $id === null
            ? new NotificationPreference
            : NotificationPreference::query()->whereMorphedTo('user', $user)->whereKey($id)->firstOrFail();

        $attributes = Arr::only($content, $preference->getFillable());
        $validated = NotificationPreferenceContent::validate(
            array_replace($preference->only($preference->getFillable()), $attributes),
        );

        $preference->fill($validated);
        $preference->user()->associate($user);
        $preference->saveOrFail();

        return $preference;
    }
}
