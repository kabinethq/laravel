# Authentication and security

## Introduction

The panel is an API: every request is checked on the server, whatever the frontend shows or hides. This page
covers who may sign in, how a session works, what every request checks, and the limits that keep one user from
tying up the server.

## Who may sign in

The panel signs users in with its own `kabinet` session guard, on your `users` provider. Your `users` table may
hold customers as well as staff, so the panel needs a rule for who is staff. Give it one with `allow()`:

```php
$this->app->singleton(Kabinet::class, fn () => (new Kabinet)
    ->allow(fn (User $user) => $user->is_staff)
    ->resource(ProductResource::class)
    ->validate());
```

The rule is checked at sign-in and on every request after it:

- At sign-in, a user it refuses gets the same answer as a wrong password, so the form doesn't tell who is staff.
- A signed-in user it stops allowing (you changed their role) gets a 403 on their next request.

::: warning
Without `allow()` nobody can sign in: sign-in answers a 500 and the log names the missing rule. A forgotten
rule must not open the panel to every user in the table.
:::

To sign in with another provider or table, define a `kabinet` guard in `config/auth.php`; the package then
keeps yours.

## Sessions and CSRF

The frontend is served from the same site as the API, so the panel uses Laravel's session cookie and CSRF
protection, as Sanctum's SPA flow does. There are no API tokens.

| Endpoint | What it does |
| --- | --- |
| `GET /kabinet/csrf-cookie` | sets the `XSRF-TOKEN` cookie before the first write |
| `POST /kabinet/login` | `{ email, password }`; starts a new session (a new session id) |
| `GET /kabinet/me` | the signed-in user |
| `POST /kabinet/logout` | ends the session on the server too |

Every write needs the CSRF token (the `X-XSRF-TOKEN` header) or a browser that says the request comes from
the same origin (`Sec-Fetch-Site: same-origin`, which pages can't forge). A guest's request is a 401.

### Login throttling

Only failed attempts count:

- 5 a minute for one email from one address. The email is compared in ASCII, so `ánn@` and `ann@` share a
  counter, as an accent-insensitive database collation would find the same user for both.
- 30 a minute from one address across all emails, against password spraying.

Past either limit the answer is a 429 with `Retry-After`.

## What every request checks

| Check | Where |
| --- | --- |
| Signed in, and allowed by `allow()` | every route but sign-in |
| The policy's `viewAny` | every request to a resource, its page blocks and its menu entry |
| The policy's `scope` | every list, lookup, total, option list and bulk command: records outside it are a 404 |
| The record's ability (`view`, `update`, `delete`, …) | every request about one record, in bulk too; a record `view` refuses is a 404 like one outside the scope |
| Field visibility and read-only | what a user reads and writes, actions and sync included |
| An action's `authorize()` | before it runs, and again in the queue worker |

Policies and fields are covered in [Resources › Access](./resources#access).

::: tip
The panel wraps your `scope()` in its own group. An `orWhere` in it can't swallow the filters and keys the
panel adds after it.
:::

Some things are open unless you say otherwise. A page is open to every panel user until you override
`Page::allows()`. An action or a metric is open to everyone who may open its resource until you give it
`authorize()`. Do it for anything that changes data outside one record.

## Limits

| What | Limit |
| --- | --- |
| Rows per page (`per_page`) | 100 |
| Page number | 1,000,000; past it the first page |
| A bulk command's `ids` | 1,000 (422 past it) |
| A bulk command over all matching records, run in the request | 1,000 records (422 past it); queue the action for more |
| A file or image field, an action's file input | 10 MB unless the field sets `maxSize()` |
| Uploads (`POST /kabinet/uploads`) | 30 a minute per user |
| A custom page's `POST` endpoints | 60 a minute per user, counted apart from uploads |

Uploads no save took, and finished queued runs with their files, are deleted after a day by `kabinet:prune-uploads`, which the package schedules daily.
Run Laravel's scheduler (`php artisan schedule:work`, or `schedule:run` from cron) so it runs. See
[Files](./files).

## Record versions

Every record the panel sends carries a `version`, and a write with a stale one is a 409. The version covers
every column of the row, those the user may not see too, so it is a keyed hash (HMAC with your `APP_KEY`): a
user can't test guesses of a hidden column against it. Rotating `APP_KEY` changes every version, so forms open
at that moment get one 409.

## Realtime

A user joins only their own notification channel, and only while `allow()` lets them into the panel. A Centrifugo connection token lives 10 minutes and can't be
revoked, so a browser that signed out stops receiving within 10 minutes. See [Notifications](./notifications).

## Things to know

- `unique()` on a field checks the whole table, not the user's `scope`. In a multi-tenant app it tells a user
  whether a value exists in another tenant.
- `RichEditor::raw()`, and `kabinet.rich_text` set to `raw`, store and send the HTML as written, scripts included.
  Use them only where trusted users write the content.
- A relationship to a model without a registered resource isn't scoped: the panel can't know which of its rows the
  user may see. Narrow it with `scope()` on the field or filter.
- A relation manager checks the page record's `update` to attach, detach or edit a link, and the related resource's
  own policy for its records. There are no separate attach or detach abilities: say "no" in `update`, or leave the
  relation off the page.
- A record page's `authorize()` also guards the relations only it lists. A relation the view or edit page lists
  too is guarded by the resource's policy alone.
- A field that writes a related model through a dotted key (`profile.phone`) writes it under the parent's `update`;
  the related model's policy isn't asked.
- `Table::query()` and a relationship's `scope()` get the list's own query, already narrowed by `scope`. A top-level
  `orWhere` there widens it: group your conditions (`$query->where(fn ($q) => $q->where(…)->orWhere(…))`).
- Fixed `filters` on a page's table narrow the list for convenience. What a user may see is the `scope`.
- A plugin's record route (`Kabinet::recordRoute`) gets the resource name and record key unchecked: it must call
  `Kabinet::get()` and `Resource::find()` itself.
- A plugin's resource route (`Kabinet::resourceRoute`) gets the resource name unchecked: it must call
  `Kabinet::get()` itself.
- Routes you add under the prefix get nothing from the panel: put them behind `web`, `auth:kabinet` and
  `Kabinet\Laravel\AllowedUser`.
