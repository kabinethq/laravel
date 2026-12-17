# Notifications

## Introduction

The panel has its own notifications: a short message to one user, with a title, a body and a status. The
frontend shows them in a list with an unread count. A queued action sends one when its run ends; your code can
send them too.

A notification is a Laravel notification. It is stored in the panel's `kabinet_notifications` table, not the
app's `notifications`. The frontend reads the list by polling and, when your broadcasting connection is one
kabinet knows, also gets each new notification pushed as it arrives.

## Requirements

- The user model uses Laravel's `Notifiable` trait.
- The package's migrations have run: they create `kabinet_notifications`.

Polling needs nothing else. Push needs a broadcasting server; see [Realtime](#realtime).

## Sending notifications

Create a `Kabinet\Laravel\Notification` with a title, a body and a status, and send it to the user:

```php
use Kabinet\Laravel\Notification;

$user->notifyNow(new Notification('Prices updated', '120 products repriced.', Notification::SUCCESS));
```

| Status | Meaning |
| --- | --- |
| `Notification::SUCCESS` | `success`: it went well |
| `Notification::WARNING` | `warning`: it went, with problems |
| `Notification::DANGER` | `danger`: it failed |

Sending only stores the notification. The user sees it on the next poll, within 30 seconds.

### Pushing it at once

To push it to the user's open panel as well, give the notification its id before you send it, then call
`push()`. The push carries the stored row, so it needs the id the row was stored under: Laravel would
otherwise pick an id for its own copy of the notification.

```php
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Kabinet\Laravel\Notification;

$notification = new Notification('Prices updated', '120 products repriced.', Notification::SUCCESS);
$notification->id = (string) Str::uuid();
$user->notifyNow($notification);

DB::afterCommit(fn () => $notification->push($user));
```

Push after the store commits, as `DB::afterCommit` does above. If the push is lost, the next poll still shows
the stored row.

::: tip
`push()` goes straight to your default broadcasting connection. With a driver kabinet doesn't know (`log`,
`null`, …) it still calls it; the frontend just doesn't listen, and polling shows the notification.
:::

## Notifications from queued actions

When a queued action's run ends, its user gets one notification, stored and then pushed:

| The run | Title | Body | Status |
| --- | --- | --- | --- |
| finished, nothing failed | `{label} finished` | `{n} succeeded, {m} failed.` | `success` |
| finished, some records failed | `{label} finished` | `{n} succeeded, {m} failed.` | `warning` |
| broke (a job failed for good) | `{label} failed` | `{n} succeeded, {m} failed.` | `danger` |

`{label}` is the action's label. A run sends exactly one notification, even when a job is retried: whoever
closes the run first stores it, in the same transaction that closes the run. See
[Queued actions](./actions#queued-actions).

## Reading notifications

The frontend uses three endpoints, all for the signed-in user only:

| Endpoint | What it does |
| --- | --- |
| `GET {prefix}/notifications` | the 50 newest, and `meta.unread`, the count of unread ones |
| `POST {prefix}/notifications/{id}/read` | marks one read; a notification already read keeps its `read_at` |
| `POST {prefix}/notifications/read-all` | marks every unread one read |

Another user's notification is "not found". Each item is
`{ id, title, body, status, read_at, created_at }`; the dates are ISO 8601 in UTC.

In your own code, `StoredNotification::of($user)` is the query of a user's panel notifications, newest first:

```php
use Kabinet\Laravel\StoredNotification;

$unread = StoredNotification::of($user)->whereNull('read_at')->count();
```

## The `kabinet_notifications` table

The table has the shape of Laravel's notifications table: `id` (UUID), `type`, `notifiable_type`,
`notifiable_id`, `data`, `read_at`, `created_at`, `updated_at`. `data` holds the title, the body and the
status. kabinet doesn't delete old rows; prune them yourself if you need to.

## Realtime

kabinet doesn't run a realtime server. It pushes through Laravel's broadcasting with your default connection
(`BROADCAST_CONNECTION`), and tells the frontend in the bootstrap how to listen:

```json
"notifications": { "poll": 30, "realtime": { "transport": "pusher", … } }
```

`poll` is the number of seconds between polls; it is fixed at 30. `realtime` depends on the connection's
driver:

| Driver | `realtime` | The user's channel |
| --- | --- | --- |
| `reverb`, `pusher` | `transport: pusher`, `key`, `host`, `port`, `scheme` | `private-kabinet.users.{id}` |
| `centrifugo` | `transport: centrifugo`, `url` (the WebSocket endpoint) | `kabinet.users#{id}` |
| anything else (`log`, `null`, Ably, …) | `null`: the frontend only polls | — |

Both transports also carry `auth_endpoint` (`{prefix}/broadcasting/auth`), `channel` and `event`
(`notification.created`). The event's payload is the same item the list returns. Secrets never leave the
server.

On the frontend, install the client for your transport. For the prebuilt panel it is a runtime plugin:

```bash
php artisan kabinet:plugin install @kabinet/realtime-pusher      # Reverb, Pusher
php artisan kabinet:plugin install @kabinet/realtime-centrifugo  # Centrifugo
```

A frontend of your own registers it in `createKabinet({ realtime: [...] })`. Without one, the frontend polls.

::: warning Same host as the backend
The browser connects to the host the backend publishes to: the Pusher connection's `options.host`, or
Centrifugo's `url`. If the browser must reach the server by another address (a proxy, a container network),
the bootstrap doesn't support that yet.
:::

### Reverb and Pusher

Set `BROADCAST_CONNECTION=reverb` (or `pusher`) and configure the connection as Laravel does. The bootstrap
reads `key` and the `options` `host`, `port` and `scheme`. For Pusher without a `host`, it uses
`ws-{cluster}.pusher.com`; the port defaults to 443 and the scheme to `https`.

```php
// config/broadcasting.php
'reverb' => [
    'driver' => 'reverb',
    'key' => env('REVERB_APP_KEY'),
    'secret' => env('REVERB_APP_SECRET'),
    'app_id' => env('REVERB_APP_ID'),
    'options' => [
        'host' => env('REVERB_HOST'),
        'port' => env('REVERB_PORT', 443),
        'scheme' => env('REVERB_SCHEME', 'https'),
        'useTLS' => env('REVERB_SCHEME', 'https') === 'https',
    ],
],
```

Then run the server:

```sh
php artisan reverb:start
```

### Centrifugo

Install a broadcaster that registers the `centrifugo` driver (the demo uses
`opekunov/laravel-centrifugo-broadcaster`) and add its connection. The broadcaster publishes. kabinet signs
the browser's connection token with `secret` and derives the WebSocket URL from `url`
(`http://host:8000` becomes `ws://host:8000/connection/websocket`).

```php
// config/broadcasting.php
'centrifugo' => [
    'driver' => 'centrifugo',
    'url' => env('CENTRIFUGO_URL'),        // its HTTP API, e.g. http://127.0.0.1:8000
    'secret' => env('CENTRIFUGO_SECRET'),  // client.token.hmac_secret_key
    'apikey' => env('CENTRIFUGO_APIKEY'),  // http_api.key
],
```

In Centrifugo's own config, set `client.token.hmac_secret_key` to the same secret and allow user-limited
channels (`channel.without_namespace.allow_user_limited_channels`).

### Channel auth

A user joins only their own channel.

- **Reverb, Pusher.** `{prefix}/broadcasting/auth` is Laravel's channel auth. kabinet registers the channel
  `kabinet.users.{id}` on its `kabinet` guard, and allows it only when `{id}` is the signed-in user's key. A
  guest gets a 403.
- **Centrifugo.** `{prefix}/broadcasting/auth` answers `{ "token": "…" }`: an HS256 JWT whose `sub` is the
  signed-in user's key. A guest gets a 403. The channel `kabinet.users#{id}` is user-limited, so Centrifugo
  itself lets only the connection whose `sub` is `{id}` subscribe. The token lives 10 minutes, and the client
  asks for a new one when it runs out. It is short because it can't be revoked at logout.

The auth endpoint skips the CSRF check: it changes nothing.

### Channels of your own

A custom page can listen to a channel of yours over the panel's connection (`useChannel` in `@kabinet/vue`).
Declare the channel as Laravel does, on the `kabinet` guard, and broadcast to it as a private channel:

```php
// routes/channels.php
Broadcast::channel('orders.{id}', fn (User $user, string $id) => $user->can('view', Order::find($id)), ['guards' => ['kabinet']]);

// anywhere
broadcast(new OrderShipped($order)); // broadcastOn(): new PrivateChannel("orders.{$order->id}")
```

Both transports check the same rule. Reverb and Pusher use Laravel's channel auth as is. For Centrifugo, the
auth endpoint answers `{ "channel": "orders.42" }` with a subscription token when the rule allows it, and a 403
otherwise. Centrifugo verifies that token with the same `client.token.hmac_secret_key`.
