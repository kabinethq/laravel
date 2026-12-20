# Plugins

## Introduction

A plugin adds to the panel without changing it: a change log, webhooks, a search index. It uses three public
hooks on `Kabinet\Kabinet` — an event for every record change, routes under a record, and extra keys in a
resource's schema. A plugin built on these hooks alone runs on every PHP adapter.

## The record-changed event

To react to every change the panel makes, listen for `Kabinet\RecordChanged` with `Kabinet::listen()`. It
fires once per record for a create, an update, a delete, a restore, or an action that changed the record.

```php
use Kabinet\Change;
use Kabinet\RecordChanged;

$kabinet->listen(function (RecordChanged $change) {
    if ($change->resource === ProductResource::NAME && $change->type === Change::Updated) {
        Log::info("{$change->user->name} changed product {$change->key}", [
            'before' => $change->before,
            'after' => $change->after,
        ]);
    }
});
```

| Property | Holds |
| --- | --- |
| `resource` | the resource's name, such as `products` |
| `key` | the record's key, as a string |
| `type` | `Change::Created`, `Updated`, `Deleted`, `Restored` or `Action` |
| `before`, `after` | every form field's value, as the API shows it; `null` where there is no record |
| `user` | who made the change |
| `action` | the action's name, for a change made by an action |

An action that deletes or restores its record is reported as `Deleted` or `Restored`, with `action` set. An
update or action that changed none of the form's fields fires nothing.

::: tip
Listeners run inside the change's database transaction. What they write commits with the change, and an
exception in a listener rolls the change back.
:::

::: warning
`before` and `after` hold every field, including those the user may not see. Filter them by the reader's
access before showing them.
:::

## Hooks

To serve a plugin's own API under a record, add a record route with `Kabinet::recordRoute()`. It answers
`GET /kabinet/resources/{resource}/records/{id}/{name}` with the panel's own middleware: signed-in users only,
JSON out. The handler gets the core's request and the route's resource name and record key, and returns a
`Kabinet\Http\Response`. It is plain PHP, so the same plugin runs on every PHP adapter.

```php
use Kabinet\Http\{HttpError, Request, Response};

$kabinet->recordRoute('history', function (Request $request, string $resource, string $id) use ($kabinet) {
    // The route answers under every resource: this history is the products' only.
    $resource === 'products' || throw new HttpError(404);
    $products = $kabinet->get($resource, $request->user);
    $product = $products->find($request->user, $id) ?? throw new HttpError(404);
    $products->allows($request->user, 'view', $product) || throw new HttpError(404);

    return Response::json(['data' => DB::table('product_history')->where('record_key', $id)->latest('id')->get()]);
});
```

`$kabinet->get()` returns the resource only if the user may open it, `find()` reads the record through the
policy's `scope`, and `allows()` asks its `view`. Use all three, so your route follows the same access rules as
the panel's own. The route is registered for every resource, so a handler that reads data of one resource checks
the name, or keys its data by the resource as well as the record. The panel's own
record routes (`view`, `restore`, …) win over a plugin's of the same name.

`Kabinet::resourceRoute()` does the same under a resource: `GET /kabinet/resources/{resource}/{name}`, or `POST`
with `'POST'` as the third argument, such as a filter component's suggestions or saved queries. The handler gets the
request and the resource name; check it with `$kabinet->get()` as above. The panel's own resource routes win.

```php
$kabinet->resourceRoute('queries', function (Request $request, string $resource) use ($kabinet) {
    $kabinet->get($resource, $request->user);

    return Response::json(['id' => SavedQuery::create(['query' => $request->input['query']])->id], 201);
}, 'POST');
```

To tell the frontend that a resource has the plugin, add a key to its schema with `Kabinet::extendSchema()`. It
arrives under the schema's `extensions` (`schema.extensions.history`), apart from the panel's own keys; two plugins
adding one key is an error.

```php
$kabinet->extendSchema(fn (Resource $resource, $user) => $resource::NAME === 'products' ? ['history' => true] : []);
```
