---
paths:
  - src/**
  - config/**
  - tests/**
---

# Laravel Package Architecture Rules (`AIArmada\CommerceSupport`)

## Commerce Support boundaries
Use the owning ReferenceData, Reporting, UserPreferences, SignedDownloads, SlugRedirects and Webhooks feature APIs. Commerce Support must never import concrete downstream packages or assume a host application's tenant model.

## Package-Safety Laws
- Never import host application code (`App\\*`) inside `src/`.
- Never mutate host globals (`Model::shouldBeStrict()`, `Model::unguard()`, `DB::prohibitDestructiveCommands()`, `Date::use()`).
- Never call `env()` outside `config/`, `sleep()`/`Sleep::sleep()`, `dd()`/`dump()`/`ray()`, or add inline `@phpstan-ignore` suppressions.
- Never keep backward-compatibility shims, legacy wrappers, or leftover dead files; update callers and delete superseded code in the same change.
- Keep `src/Contracts/` and `src/Data/` free of Eloquent models, `Illuminate\\Http\\*`, Actions, and Drivers.
- From the Commerce monorepo root, run `vendor/bin/dune architecture`, the root PHPStan configuration, and affected Pest and Pint checks. Independent applications choose their own architecture tooling.
