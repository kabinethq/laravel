# kabinet/laravel

`kabinet/core` on Laravel 9.52+: Eloquent, policies, the local disk, the queue and the app's broadcasting behind
the core's ports, and the panel's JSON API under `/kabinet` (session, CSRF, sign-in, runs, notifications). The
prefix is `config('kabinet.prefix')`. Notifications are pushed through the app's broadcasting connection:
Reverb or Pusher (bootstrap `transport: pusher`), a Centrifugo broadcaster (`centrifugo`, token at
`{prefix}/broadcasting/auth`), anything else — the frontend polls.

The service provider (auto-discovered) sets the ports, brings the migrations (`kabinet_runs`, `kabinet_run_outcomes`,
`kabinet_notifications`, `kabinet_uploads`), the `kabinet` session guard (unless the app defines one) and the routes. Every
model a resource lists needs a policy with a `scope(User $user, Builder $query)` method.

The guard signs in the users of the app's default guard, or those of a `kabinet` user provider when the app or a
package defines one. A model adds values that aren't columns to what the panel reads with a `kabinetValues()` method.

Docs: `docs/` (published on kabinethq.com as Backends › Laravel · PHP).

License: MIT.
