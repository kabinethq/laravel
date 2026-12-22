# Laravel · PHP

::: warning Early release
`kabinet/core` and `kabinet/laravel` are at 0.x: the API may still change between minor versions.
:::

| | |
| --- | --- |
| Framework | Laravel 9.52+ (0.x); 13+ from 1.0 |
| ORM | Eloquent |
| Requires | PHP 8.3+, Laravel 9.52 – 13 |
| Protocol | version 1.0, passes the conformance suite |

Why so old a Laravel: 0.x runs next to the admin panel you have now, so you can move to kabinet first and upgrade
Laravel later, not both at once. 1.0 will need Laravel 13.

## Introduction

The PHP backend is a framework-free core, `kabinet/core`, and an adapter for your framework; this section is
about `kabinet/laravel`. You describe your admin panel in PHP classes — resources, pages, actions — and the
adapter serves it as a JSON API under `/kabinet` (the prefix is yours to change). The Vue frontend renders it. It speaks the
same [protocol](/guide/protocol) as the Rust and Go backends, so the frontend works with it unchanged.

- [Resources](./resources), with [Fields](./fields), [Tables](./tables) and [Infolist](./infolist)
- [Files](./files)
- [Actions](./actions)
- [Pages and layout](./pages) and the [Menu](./menu)
- [Notifications](./notifications)
- [Authentication and security](./security)
- [Plugins](./plugins)

## Installation

```sh
composer require kabinet/laravel
```

`kabinet/laravel` brings `kabinet/core`. Plugins are packages of their own, required the same way.

Then set the panel up:

```sh
php artisan kabinet:install
php artisan migrate
```

`kabinet:install` creates:

- `config/kabinet.php`, with the API prefix, where the panel opens and the theme.
- `app/Providers/KabinetServiceProvider.php`, which defines the panel. The command also registers it, in
  `bootstrap/providers.php` (Laravel 11+) or in `config/app.php` (Laravel 9 and 10).
- An empty `app/Kabinet` directory for your resources and pages.
- The prebuilt panel in `public/vendor/kabinet`, downloaded from npm and checked against the registry's hash
  ([Frontend](#frontend)).

If a file already exists, the command leaves it alone. After updating the package, run it again: it downloads the
panel that release speaks with, or the newest one `version` allows.

`migrate` adds the panel's tables, all named `kabinet_*`: `kabinet_runs` and `kabinet_run_outcomes` (queued
actions), `kabinet_notifications` and `kabinet_uploads`; plugins may add theirs. Your own tables, `notifications`
included, are left alone.

The provider it creates looks like this:

```php
$this->app->singleton(Kabinet::class, fn () => (new Kabinet)
    ->allow(fn (User $user) => in_array($user->email, [
        // 'you@example.com',
    ], true))
    ->discover(app_path('Kabinet'), 'App\Kabinet')
    ->validate());
```

- `allow()` says who may sign in. Until you add a rule, nobody can: your `users` table may hold customers too.
  Replace the email list with a role check when you have roles. See [Authentication and
  security](./security).
- `discover()` registers every resource and page class in `app/Kabinet`. To control the order, list them with
  `->resource(...)` and `->page(...)` instead. `SORT` sets the menu order either way.
- `validate()` checks every page and action name when the app boots, so a typo fails at startup instead of on a
  request. A plugin may add its own resources after it; the panel checks those before it serves them.

Make your first resource:

```sh
php artisan kabinet:resource Post            # app/Kabinet/PostResource.php for App\Models\Post
php artisan kabinet:resource Post --model=Blog\\Article
php artisan kabinet:page Reports             # app/Kabinet/ReportsPage.php
```

`kabinet:resource` also writes the model's policy (`app/Policies/PostPolicy.php`) if the model has none. The
panel needs a policy for every model. The generated one lets panel users read and nobody write, and its
`scope()` method narrows lists to what `view` allows. If the policy already exists, the command only reminds you
that it needs a `scope()` method.

Last, say where the panel opens: `path` or `domain` in `config/kabinet.php` ([Frontend](#frontend)).

## What the package does

The adapter's service provider is auto-discovered and does most of the wiring. This is what it brings and what
is left to you:

| What | Who |
| --- | --- |
| Routes under `/kabinet` (or your prefix), with the protocol version check and Laravel's `web` group (session, cookies, CSRF) | package |
| A `kabinet` session guard on your default guard's user provider, or on a `kabinet` user provider if one is defined (unless you define your own guard) | package |
| Sign-in: `login`, `me`, `logout`, `csrf-cookie` | package |
| Migrations: `kabinet_runs`, `kabinet_run_outcomes`, `kabinet_notifications`, `kabinet_uploads` | package |
| `kabinet:prune-uploads` (old uploads and finished runs), scheduled daily | package; you run Laravel's scheduler |
| The menu, built from your resources and pages ([Menu](./menu)) | package; you may build or extend it |
| The `Kabinet` with your resources, pages and `allow()` rule | you (`kabinet:install` creates it) |
| A policy with a `scope()` method for every model in the panel | you (`kabinet:resource` creates one) |
| `users`, `sessions`, `jobs`, `job_batches`, `failed_jobs` tables | you (a new Laravel app has them) |
| A queue worker and a broadcasting server (Reverb, Pusher, Centrifugo), if you use them | you |

Queued actions run on Laravel's queue with job batches. Set `QUEUE_CONNECTION` (for example `database`) and
run `php artisan queue:work`. Actions that are not queued need no worker.

Your user model needs Laravel's `Notifiable` trait: the panel's notifications are Laravel notifications,
stored in the panel's own `kabinet_notifications` table (not the app's `notifications`). Those of finished queued
runs are pushed at once; see [Notifications](./notifications) for your own.

### Prefix

The API lives under `/kabinet`. To mount it elsewhere, set `kabinet.prefix` in `config/kabinet.php`; tell the
frontend the same (`createKabinet({ base: '/admin/api' })`):

```php
// config/kabinet.php
return ['prefix' => '/admin/api'];
```

To serve the panel on a host of its own, set `kabinet.domain`: its routes then answer on that host only. As
for any Laravel route domain, `{tenant}.example.com` works too:

```php
// config/kabinet.php
return ['domain' => env('KABINET_DOMAIN')]; // admin.example.com
```

The session cookie must reach that host: with the frontend on another subdomain, set `SESSION_DOMAIN` (for example
`.example.com`) and `SANCTUM_STATEFUL_DOMAINS` if you use Sanctum.

The client names the protocol it speaks in the `X-Kabinet-Protocol` header (`1.0`); a client of another major
version gets a 426 before anything else.

### Frontend

The package serves a prebuilt panel (`@kabinet/vue`'s `dist`, with the Ukrainian language pack and the Ledger
theme) on a path or a host of its own:

```php
// config/kabinet.php
return [
    'path' => '/admin',                     // https://example.com/admin
    // or 'domain' => env('KABINET_DOMAIN'), // https://admin.example.com; both together work too
];
```

Every page there is a small HTML page that loads the panel and tells it the API prefix and its own path, so
changing either needs no rebuild. With neither `path` nor `domain` the panel would take the whole site: it is not
served, and the log says so.

| `frontend` | The panel's files |
| --- | --- |
| `'local'` (default) | `public/vendor/kabinet`, from `kabinet:install`; until then the CDN's |
| `'cdn'` | cdn.jsdelivr.net |
| `false` | not served: your own build ([frontend](/guide/frontend)), with your components and themes |

`version` picks the `@kabinet/vue` release: exact (`'0.2.1'`) or a range (`'^0.2.1'`). By default it is the range
this package speaks with. The CDN serves a range's newest release; `kabinet:install` downloads it, and running it
again after a new release fetches that one, and updates the installed plugins (below). `kabinet:install --frontend`
only downloads the panel and `--plugins` only updates the plugins (`--frontend --plugins` does both), writing no
config or provider: for an app that builds its panel its own way, and for a deploy step.

`plugins` adds runtime plugins (`['/plugins/tabs/']`: folders with a `plugin.json`); they need no rebuild either.

`kabinet:plugin` installs a runtime plugin from npm, no Node needed:

```sh
php artisan kabinet:plugin install @kabinet/tinymce        # the newest release; @kabinet/tinymce@^0.1 for a range
php artisan kabinet:plugin update                          # each to the newest release in its range
php artisan kabinet:plugin list
php artisan kabinet:plugin remove @kabinet/tinymce
```

It puts the plugin in `public/vendor/kabinet-plugins`, checked against the registry's hash, and the panel loads it
without being listed in `plugins`. A plugin with a backend part names it in its `package.json`
(`"kabinet": {"composer": "vendor/package"}`), and `install` requires that package unless the app has it already.
`update` keeps each plugin in the range it was installed with (`^` its release when none was given), so a new minor
of a 0.x plugin waits for an `install` that names it. `remove` leaves the backend part to you. `registry` (`url`, `token`; `KABINET_REGISTRY`, `KABINET_REGISTRY_TOKEN`)
is asked first, then npmjs.org: a private registry needs to hold only the packages that are not public.

A plugin's options go in `plugin_options`, by package name; each plugin's docs say which it has:

```php
// config/kabinet.php
return ['plugin_options' => ['@kabinethq/tabs' => ['new' => 'start']]];
```

### Theme

The panel opens in the device's look (`system`) with no switcher. Set `kabinet.theme` to start it `light` or
`dark`, or to let users switch:

```php
// config/kabinet.php
return ['theme' => ['default' => 'system', 'switcher' => true]];
```

Apart from the look, the panel has a visual theme: the frontend's theme plugins name theirs (such as `slate`).
`name` is the one the panel opens in (`null`: the panel's default); `picker` lets users choose among the themes
the frontend has, and their choice stays on their device. Without `picker`, `name` is the only theme:

```php
// config/kabinet.php
return ['theme' => ['default' => 'system', 'name' => 'slate', 'picker' => true]];
```

### Brand

The header shows the app's name (`app.name`). Set `kabinet.brand` for another name, or a logo in its place:

```php
// config/kabinet.php
return ['brand' => ['name' => 'Acme', 'logo' => '/img/logo.svg']];
```

### Buttons

Buttons show an icon and their label. Set `kabinet.buttons` to `label` for text only, or `icon` for icons alone
(the label becomes the tooltip); an action may say its own with `button()`. A button without an icon shows its label.

```php
// config/kabinet.php
return ['buttons' => 'icon'];
```

### Headings

A table's title sits above its toolbar, with its actions (+ New, standalone actions) at its right; a table without a
title ends its toolbar with them. Left at `null`, the theme decides (a theme may draw bars), else `plain`. Set
`kabinet.headings` to `bar` to draw every card's title as a strip across its top,
in the accent color (CSS `--panel-heading-bg` and `--panel-heading-text` change it). A section around just one table
lends it its title, so the table's actions stand in the section's bar.

```php
// config/kabinet.php
return ['headings' => 'bar'];
```

A table block may give its own title or none: `Block::relation('logins', LoginResource::NAME, heading: 'Sign-ins')`,
`heading: false`.

### Tables

`kabinet.tables` sets every table's look; a table may say its own with the method in brackets. A look left at `null`
(the default) isn't sent: the theme's default applies, else the panel's, shown in the comments.

```php
// config/kabinet.php
'tables' => [
    'per_page' => 10,                          // ->perPage()
    'per_page_options' => [10, 25, 50, 100],   // ->perPageOptions(); per_page joins them
    'density' => null,                         // normal | compact; ->density('compact')
    'sticky' => ['header' => null, 'column' => null],  // off; ->sticky(header: true, column: true)
    'filters' => [
        'menu' => null,     // off: the filters behind a Filters button next to the search, as Nova shows them; ->filtersDropdown()
        'label' => null,    // on: the button's label; false: its icon alone; ->filterDisplay(label: false)
        'count' => null,    // on: how many filters are set, as a badge on it; ->filterDisplay(count: false)
        'chips' => null,    // on: the row of set filters under the toolbar; ->filterDisplay(chips: false)
    ],
    'actions' => [
        'column' => true,   // rows open by View / Edit / Delete icons, or a list such as ['view', 'edit']; false: by a click on the row; ->actionsColumn()
        'menu' => false,    // View, Edit and Delete in the row's menu, above its actions; ->actionsColumn(menu: true)
    ],
],
```

Each row shows only the buttons the user may use, its actions in one menu, and a click on the row does nothing: the record's key is the link that opens it ([Where a row opens](./tables#where-a-row-opens)).

Where a record action shows is its own: `->showOn('table', 'view', 'edit')`, any of them (`edit` is the form of an
existing record). Without it, a table's rows and the view page.

### Time zone

Moments are shown and entered in each user's own time zone. Set `kabinet.timezone` to show them in one zone
for everyone, such as a business that runs on Kyiv time wherever its staff are:

```php
// config/kabinet.php
return ['timezone' => 'Europe/Kyiv'];
```

A field's own `timezone()` wins over it. Either only changes what the user sees and types: the protocol still
carries UTC, and the database the app's time zone (`app.timezone`). Days are never shifted.

### Rich text

What a `RichEditor` keeps when it doesn't say itself ([RichEditor](./fields#richeditor)): BASIC by default. Set
`kabinet.rich_text` to one of `allow`, `disallow` or `raw`, as on a field:

```php
// config/kabinet.php
return ['rich_text' => ['disallow' => ['elements' => ['img'], 'attributes' => ['style']]]];
// or: ['allow' => ['elements' => ['div'], 'attributes' => ['class']]], or ['raw' => true]
```

`component` names the editor of every `RichEditor` without its own `->component(...)`, with its props, such as
the [TinyMCE plugin](/plugins/tinymce):

```php
return ['rich_text' => ['component' => ['kabinet/TinyMce', ['license_key' => 'gpl']]]];
```

A wrong shape, something that runs in `allow`, or a component not named `vendor/Component` fails the boot.
Without Laravel's config: `$kabinet->richText([...])`, the same array.

### Language

The panel speaks the app's language, `app.locale`: the bootstrap names it, and the frontend shows its own text
(buttons, the pager, dialogs) in it when a language pack for it is installed ([languages](https://kabinethq.com/guide/frontend#languages)). The
messages the package itself sends (validation, upload refusals, "Not Found") go through `__()`, so a JSON file in
`lang/` translates them; Ukrainian ships with the package. Labels and options are yours: pass them through
`__()` as any other text.

### Realtime

kabinet doesn't choose a realtime server: notifications go through Laravel's broadcasting with your default
connection (`BROADCAST_CONNECTION`), and the bootstrap tells the frontend what that connection speaks. The
frontend connects with the client you registered for it (`@kabinet/realtime-pusher`, `@kabinet/realtime-centrifugo`)
and polls without one.

| Driver | Bootstrap `realtime` | Auth endpoint (`{prefix}/broadcasting/auth`) |
| --- | --- | --- |
| `reverb`, `pusher` | `transport: pusher`, key, host, port, scheme; channel `private-kabinet.users.{id}` | Laravel's channel auth |
| `centrifugo` | `transport: centrifugo`, WebSocket URL; channel `kabinet.users#{id}` | a connection token (JWT, `sub` = the user) |
| anything else (`log`, `null`, Ably, …) | `null`: the frontend polls | — |

Reverb: set `BROADCAST_CONNECTION=reverb` and run `php artisan reverb:start`.

Centrifugo: install a broadcaster that registers the `centrifugo` driver (the demo uses
`opekunov/laravel-centrifugo-broadcaster`) and add its connection. The package publishes; kabinet signs the
connection token with `secret` and derives the WebSocket URL from `url`. Centrifugo needs user-limited channels
(`channel.without_namespace.allow_user_limited_channels`):

```php
// config/broadcasting.php
'centrifugo' => [
    'driver' => 'centrifugo',
    'url' => env('CENTRIFUGO_URL'),        // its HTTP API, e.g. http://127.0.0.1:8000
    'secret' => env('CENTRIFUGO_SECRET'),  // client.token.hmac_secret_key
    'apikey' => env('CENTRIFUGO_APIKEY'),  // http_api.key
],
```

::: warning Current limits
- The panel lives on the same origin as the frontend.
:::

## Running the demo

The demo is a small shop back office in `php/laravel-demo`: products, categories and suppliers. The API runs on
port 8310 and Reverb on 8370 (or Centrifugo from `docker-compose.yml` on 8400). It uses the database from the
repository's `docker-compose.yml`; point `.env` at any database Laravel supports to use another.

```sh
cd php/laravel-demo
composer install
php artisan migrate:fresh --seed
PHP_CLI_SERVER_WORKERS=4 php artisan serve --port=8310 --no-reload
php artisan reverb:start --host=127.0.0.1 --port=8370
php artisan queue:work --sleep=0.2
vendor/bin/phpunit
```

Run the server, Reverb and the worker in separate terminals. For Centrifugo instead of Reverb, run
`docker compose up -d --wait centrifugo` and start the server and the worker with `BROADCAST_CONNECTION=centrifugo`. The frontend for this backend is `js/demo` on
port 5301.
