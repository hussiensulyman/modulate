# Third-Party Package Compatibility

This document covers known compatibility notes for popular Laravel packages when used with Modulate.

Most packages work without any changes. The ones listed here either generate files into default Laravel locations or interact with the `User` model — both of which need minor attention after running `modulate:init`.

***

## Categories

### No action needed

These packages are fully compatible with Modulate out of the box:

#### `laravel/telescope`

---
package: laravel/telescope
status: compatible
notes: Telescope runs independently of module structure and works out of the box.
action: "-"
---

#### `barryvdh/laravel-debugbar`

---
package: barryvdh/laravel-debugbar
status: compatible
notes: Debugbar automatically collects module routes, queries, and events.
action: "-"
---

#### `laravel/horizon`

---
package: laravel/horizon
status: compatible
notes: Horizon monitors queued jobs from any module namespace without extra setup.
action: "-"
---

#### `spatie/laravel-activitylog`

---
package: spatie/laravel-activitylog
status: compatible
notes: Activitylog works with Eloquent models inside modules without extra setup.
action: "-"
---

#### `spatie/laravel-backup`

---
package: spatie/laravel-backup
status: compatible
notes: Backup operates at the database and filesystem level independently of modules.
action: "-"
---

Also compatible with zero configuration: `predis/predis`, `phpredis`, `league/flysystem-*`, and all standard Laravel queue, mail, and cache drivers.

***

### Needs minor setup

#### `laravel/sanctum`

---
package: laravel/sanctum
status: needs-setup
notes: Sanctum may reference App\Models\User when running strict module isolation.
action: "Add HasApiTokens to User model in Auth module"
---

Sanctum's migration references `App\Models\User`. If you ran `modulate:init --strict`, update the Sanctum config:

```php
// config/sanctum.php
'guard' => ['web'],

// If needed, publish and update Sanctum's HasApiTokens reference:
// use App\Modules\Auth\Models\User instead of App\Models\User
```

When migrating an existing app, `modulate:init` preserves the body of `app/Models/User.php` (including `HasApiTokens` and existing relations) as it moves into `Auth/Models/User.php`, and backs up the original under `storage/modulate-init-backup-<timestamp>/`. If you install Sanctum after running `modulate:init`, add `HasApiTokens` to `app/Modules/Auth/Models/User.php`.

#### `spatie/laravel-permission`

---
package: spatie/laravel-permission
status: needs-setup
notes: Role traits must be applied to the relocated Auth module user model.
action: "Add HasRoles trait to Auth module User model"
---

Add `HasRoles` trait to the `User` model in its new location:

```php
// app/Modules/Auth/Models/User.php
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasRoles;
}
```

#### `tymon/jwt-auth`

---
package: tymon/jwt-auth
status: needs-setup
notes: JWTSubject implementation must be added to the modularized Auth user model.
action: "Implement JWTSubject on Auth module User model"
---

Implement the `JWTSubject` interface on the `User` model in its new location:

```php
// app/Modules/Auth/Models/User.php
use Tymon\JWTAuth\Contracts\JWTSubject;

class User extends Authenticatable implements JWTSubject
{
    public function getJWTIdentifier() { return $this->getKey(); }
    public function getJWTCustomClaims() { return []; }
}
```

#### `laravel/passport`

---
package: laravel/passport
status: needs-setup
notes: Passport requires HasApiTokens on the relocated Auth module User model.
action: "Add HasApiTokens to Auth module User model and update config/auth.php when using --strict"
---

Same as Sanctum — add `HasApiTokens` to the `User` model in its new location and update `config/auth.php` if using `--strict`.

***

### Generates files to default locations

These packages generate files into `app/Http/Controllers/` or similar default paths. After running their generators, move the generated files into the correct module.

#### `laravel/breeze`

---
package: laravel/breeze
status: needs-setup
notes: Breeze generators target default Laravel app and routes directories.
action: "Move generated auth controllers and routes into Auth module"
---

Breeze generates controllers, views, and routes into default Laravel locations. After installing:

1. Move controllers from `app/Http/Controllers/Auth/` → `app/Modules/Auth/Controllers/Web/`
2. Move routes from `routes/auth.php` into `app/Modules/Auth/Routes/web.php`
3. Update namespaces in moved files
4. Delete the original files

#### `laravel/jetstream`

---
package: laravel/jetstream
status: needs-setup
notes: Jetstream generators scaffold controllers, actions, views, and tests into default Laravel directories.
action: "Move generated Jetstream auth and team files into the appropriate modules"
---

Same approach as Breeze. Jetstream generates more files — controllers, actions, views, tests. Move them module by module after generation.

#### `filament/filament`

---
package: filament/filament
status: needs-setup
notes: Filament can stay in app/Filament or be mapped into a dedicated Admin module.
action: "Choose admin structure and configure Filament paths accordingly"
---

Filament generates resources into `app/Filament/`. This is fine to leave as-is if Filament is your admin panel — it operates as its own parallel structure. Alternatively, treat Filament as its own module: `app/Modules/Admin/` and configure Filament's paths accordingly.

***

### Special cases

#### `laravel/nova`

---
package: laravel/nova
status: compatible
notes: Nova operates independently of module structure and keeps resources in app/Nova.
action: "-"
---

Nova operates independently of your app structure and is fully compatible with Modulate. Keep Nova resources in `app/Nova/` as normal.

#### `livewire/livewire`

---
package: livewire/livewire
status: needs-setup
notes: Module-scoped Livewire components require namespace registration or #[Component] attributes.
action: "Configure Livewire component namespace or register module components explicitly"
---

Livewire components can live inside a module:

```
app/Modules/Course/
└── Livewire/
    └── CoursePlayer.php
```

Configure Livewire's component namespace in `config/livewire.php` or use the `#[Component]` attribute to explicitly register components.

#### `inertiajs/inertia-laravel`

---
package: inertiajs/inertia-laravel
status: compatible
notes: Inertia render() works seamlessly from module controllers.
action: "-"
---

Fully compatible. Controllers live in your modules as normal. Inertia's `render()` calls work regardless of where the controller lives.

***

## Contributing Compatibility Notes

If you find a package that needs special setup with Modulate, contributions to this file are welcome. Open a PR with:

- Package name and version tested
- What the issue is
- The exact steps to resolve it

See [CONTRIBUTING.md](CONTRIBUTING.md) for how to contribute.

***

Use `php artisan modulate:doctor` to automatically check installed packages against this compatibility matrix.
