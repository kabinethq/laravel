# Actions

## Introduction

An action is a command a user runs from the panel: restock a product, deactivate a few suppliers, reprice
everything in a list. You write only what happens to one record. The panel finds the record through the
policy, checks access, validates the action's form and runs your code in a database transaction (on the default
connection: a model on another connection writes outside it, so a failure there isn't rolled back with it). See
[concepts](/guide/concepts#actions) for the rules every backend follows.

## Record and bulk actions

To add a button to a record, return an `Action::record` from the resource's `actions()`. The handler gets
the user, the record and the form's values.

```php
use Kabinet\Action;

public function actions(): array
{
    return [
        Action::record('restock', function ($user, Product $product, array $values) {
            $product->increment('quantity', $values['amount']);
        }),
    ];
}
```

To run the same code on every selected row, use `Action::bulk`. Each record is checked and run on its own,
in its own transaction; one that fails doesn't stop the others.

```php
Action::bulk('deactivate', function ($user, Product $product) {
    $product->active = false;
    $product->save();
})->confirm('Deactivate the selected products?'),
```

The answer counts the outcome: `{ total, succeeded, failed, failures }`. A user can also run a bulk action
on every record the list matches, across all pages. The panel reads every matching key into memory and, for a
queued action, keeps one outcome per record: fine for tens of thousands of records. For more, write a standalone
action that works through the list query itself.

To run once on all the selected records, such as one export of the selection, add `together()`. The handler
gets the records as a list. Each is still found and authorized as for a bulk action; one that isn't is left
out and counted as failed. The handler runs in one transaction, so if it fails, every record fails. A
together action can't be queued: for a list too long for one request, use a queued standalone action.

```php
Action::bulk('export', fn ($user, array $documents, array $values) => ExportJob::dispatch($documents, $values))
    ->together(),
```

For work on the list as a whole, use `Action::standalone`. Its handler gets a query of the records the user
may see, narrowed by the list's filters. No record's policy is asked: whoever may list the records (`viewAny`)
may run it, so one that changes data names who may with `authorize()`:

```php
Action::standalone('restock_empty', function ($user, Builder $products, array $values) {
    $count = $products->where('quantity', 0)->update(['quantity' => $values['amount']]);

    return Effect::message("Restocked {$count} products.");
})->authorize(fn (User $user) => $user->can('restock', Product::class)),
```

The options read the same on every kind:

| Method | What it does |
| --- | --- |
| `label('Duplicate')` | the button's text; the name, capitalized, by default |
| `confirm('Sure?')` | asks before running |
| `group('More')` | shows the action in a dropdown with others of the group |
| `inMenu()` | puts its button in the `⋯` menu where it shows (a card's header, a bulk bar), after the others |
| `destructive()` | shows it red; a record or bulk action then checks `delete` per record |
| `showOn('table', 'view', 'edit')` | where a record action shows: a table's rows, the view page, the edit form; without it, `table` and `view` |
| `icon('send')` | an icon on its button: a name the frontend's icons have (Lucide's) |
| `button('icon')` | how its button shows: `icon`, `label` or `both`; the panel's `buttons` by default |
| `authorize(fn (User $user) => …)` | who may run it at all; others don't see it |
| `ability('view')` | the policy ability checked per record; `update` by default, `delete` for a `destructive()` one |
| `visible(fn (Product $product) => …)` | record actions only: which records it is for now |

To refuse one record with a message the user sees, abort with a 4xx status in the handler. Being
`destructive()`, this one checks the policy's `delete` for each record, not `update`:

```php
Action::record('discard', function ($user, Product $product) {
    $product->status === ProductStatus::Draft || abort(403, 'Only drafts can be discarded.');
    $product->delete();
})->destructive()->confirm('Discard this draft?'),
```

::: tip
`bulkDeletes()` on the resource adds the built-in bulk delete; it returns who may use it, or `null` for none.
Export (CSV / XLSX) comes with the `kabinet/export` package: add its action after the built-in ones.

```php
use Kabinet\Export\Export;

public function allActions(): array
{
    return [
        ...parent::allActions(),
        Export::action($this)->authorize(fn (User $user) => $user->can('export', Product::class)),
    ];
}
```
:::

When an action only makes sense for some records, say which with `visible()`. It gets the record; for the
others the button is gone, and running it anyway is refused with a 403 before your handler runs, so the handler
no longer checks the state itself:

```php
Action::record('ship', function ($user, Order $order) {
    $order->status = OrderStatus::Shipped;
    $order->save();
})->visible(fn (Order $order) => $order->status === OrderStatus::Paid),
```

Each record tells the client which of its record actions this user may run on it now, as `can.actions`
(`["ship"]` only for a paid order): who may run the action at all (`authorize`), the per-record policy ability
(`ability`), that the record isn't in the trash, and `visible()`.

## Action forms

When an action needs input, add fields with `field()`. They are the same fields as in the resource form,
with the same rules and the same per-user `visible()` and `readonly()`. A select of the model's own relationship
(`relationship()`) needs the record, so only a record action has it (pick with `to()` elsewhere); the panel
refuses others at boot. A `FileInput` goes with any action: see [Files in action forms](./files#files-in-action-forms).

```php
Action::record('restock', function ($user, Product $product, array $values) {
    $product->increment('quantity', $values['amount'], Arr::only($values, 'price'));
})
    ->field(NumberInput::make('amount')->label('Amount')->required()->min(1))
    ->field(NumberInput::make('price')->label('New price')->min(0)
        ->readonly(fn (User $user) => $user->role !== Role::Editor)),
```

The values are validated before anything runs; a bad one is a `422` for that field. `helperText()` puts a hint
under a field.

Fields that depend on the record go in `forRecord()`, such as the letters of an order's own template. It takes the
record and returns fields, which go after the action's own or replace the one with the same key; the client reads
them for the record before it opens the form, and a run is checked against them:

```php
Action::record('send_invoice', fn ($user, Order $order, array $values) => /* … */)
    ->forRecord(fn (Order $order) => [
        Select::make('letter')->label('Letter')->options(fn () => $order->template->letters->pluck('name', 'id')->all()),
    ]),
```

A record action may word its label by the record: `->label(fn (Letter $letter) => $letter->paused ? 'Resume' : 'Send')`.
Rows and the view page show that label; the action's own, from its name, is used where no record is at hand.

A rule that needs several fields goes on the action with `rule()`. It gets the values and, for a record action, the
record (null otherwise); it returns errors keyed by field, and `:attribute` becomes the field's label:

```php
->rule(fn (array $values, ?Product $product) => $values['price'] < $product->cost
    ? ['price' => 'The :attribute is below cost.']
    : [])
```

## Queued actions

A bulk action over many records can take longer than a request. Mark it `queued()`: the request only
validates, answers `202` with a run id, and a queue worker does the work.

```php
Action::bulk('reprice', function ($user, Product $product, array $values) {
    $product->price = intdiv($product->price * (100 + $values['percent']), 100);
    $product->save();
})
    ->label('Change prices')
    ->queued()
    ->field(NumberInput::make('percent')->label('Percent')->required()->min(-90)),
```

The handler is the same as a normal bulk action's. Each record is one job in a Laravel job batch. The
frontend polls `GET /kabinet/runs/{run}` for progress and gets a notification when the run finishes.

You need a running worker:

```sh
php artisan queue:work
```

::: tip
Each record is changed exactly once, even if a worker dies mid-run: the change and its outcome commit
together, and a retried job skips records that are already done.
:::

A standalone action can be queued too. Its handler then also gets the `Kabinet\Run` and returns a
`Kabinet\BulkResult`; the built-in export works this way and leaves its file on the run. A finished run and its file are deleted a day
after the run started (`kabinet:prune-uploads`).

::: warning
Record actions can't be queued; `queued()` on one throws a `LogicException`.
:::

## Form actions

`Action::form()` puts a button into the record form, new or edited. It hands the form's unsaved values to
the handler and puts the values it returns back into the form. It saves nothing: the user reviews the
result and saves as usual, and the save validates it.

```php
Action::form('summarize', fn ($user, array $values, ?Post $post) => [
    'summary' => Llm::summary($post?->body ?? $values['body'] ?? ''),
])
    ->label('Generate summary')
    ->queued(),
```

`$values` are as the form sent them, not validated. `$post` is the record an edit form edits, found in the
user's scope and allowed `update` (else 404 / 403), and `null` in a new record's form: read from it what the
form doesn't send, such as read-only fields and unchanged files, or hand its id to a service. Only keys that
are fields of the form are filled.
Who may run it: whoever may list the records, until `ability()` or `authorize()` asks for more.

Queued, the handler runs in the worker and the form takes its values when the run is done; the button
waits meanwhile. A finished form run sends no notification: its result is in the form.

## Effects

An action can tell the UI what to do next by returning a `Kabinet\Effect`. Without one, the UI just shows
the updated record or list.

```php
Action::record('replicate', function ($user, Product $product, array $values) {
    $copy = $product->replicate()->forceFill(['sku' => $values['sku'], 'quantity' => 0]);
    $copy->save();

    return Effect::open(ProductResource::NAME, $copy);
})->field(TextInput::make('sku')->label('SKU')->required()->unique(Product::class)),
```

| Effect | What the UI does |
| --- | --- |
| `Effect::message('Done.')` | shows the message |
| `Effect::open('products', $record)` | opens that record |
| `Effect::open('clients', $record, page: 'finance')` | opens that record's page `finance`; see [Record pages](./resources#record-pages) |
| `Effect::download('label.txt', $contents)` | the browser saves the file |
| `Effect::modal('Stock', 'KeyValue', ['items' => …])` | shows a frontend component in a dialog |
| `Effect::modal('Offer', 'Html', ['html' => $view->render()])` | shows a whole HTML document, such as an email, in a dialog; it runs no script and keeps its own styles |
| `Effect::url('/previews/7', newTab: true)` | goes to an `http(s)` or same-site address, here in a new tab |
| `Effect::event('prices.announced', [...])` | passes an event to your custom components |

A record action answers with the record's envelope (`{ id, title, values, can, version }`) and its effect
under `effect`; a standalone one answers `{ effect }`. If the handler deleted its record, the answer is a `deleted` effect and the UI leaves the page.

::: tip
A download only reads the record, so give it `->ability('view')`: everyone who may see the product may
download its label.
:::
