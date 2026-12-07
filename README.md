# kabinet/laravel

The Laravel adapter for [kabinet](https://kabinethq.com): describe an admin panel in PHP classes (resources,
pages, actions) and serve it as a JSON API under `/kabinet`, rendered by the kabinet Vue frontend.

## Requirements

- PHP 8.3+
- Laravel 9.52 – 13

## Install

```sh
composer require kabinet/laravel
php artisan kabinet:install
php artisan migrate
```

`kabinet:install` writes `config/kabinet.php` (API prefix and theme), `app/Providers/KabinetServiceProvider.php`
(registered for you) and an empty `app/Kabinet` directory. `migrate` adds the panel's own `kabinet_*` tables.

## Quick start

1. Say who may sign in, in `app/Providers/KabinetServiceProvider.php`:

   ```php
   $this->app->singleton(Kabinet::class, fn () => (new Kabinet)
       ->allow(fn (User $user) => in_array($user->email, ['you@example.com'], true))
       ->discover(app_path('Kabinet'), 'App\Kabinet')
       ->validate());
   ```

2. Make a resource for a model:

   ```sh
   php artisan kabinet:resource Post    # app/Kabinet/PostResource.php, and app/Policies/PostPolicy.php if missing
   php artisan kabinet:page Reports     # a custom page
   ```

   Every model in the panel needs a policy with a `scope(User $user, Builder $query)` method; the generated
   one lets panel users read and nobody write.

3. Mount the frontend, [`@kabinet/vue`](https://www.npmjs.com/package/@kabinet/vue), on the same origin:
   https://kabinethq.com/guide/frontend

Queued actions need a queue worker (`php artisan queue:work`). Realtime notifications go through the app's
broadcasting connection (Reverb, Pusher or Centrifugo); with any other driver the frontend polls.

## Learn more

- Docs: https://kabinethq.com/backends/laravel-php/
- Live demo: https://demo.kabinethq.com
- The core this adapter runs: [`kabinet/core`](https://packagist.org/packages/kabinet/core)

## License

MIT
