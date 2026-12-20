# Data sources

## Introduction

A resource reads and writes its records through a **source**. A resource with `const MODEL` gets one made
for it (`ModelSource`, over Eloquent): nothing on this page is needed for it. A resource without a model
returns its own source from `source()`: one grouped SQL query, an API, a list in memory.

A source does only what it implements. Four narrow interfaces in `Kabinet\Source` say what that is:

| Interface | Methods | What the resource can then do |
| --- | --- | --- |
| `Lists` | `list(ListQuery $query, object $user): Page` | show a table (required) |
| `Finds` | `find`, `findMany`, `key`, `values` | give rows keys: open a record, its view page, pick it in a field |
| `Writes` | `create(array $values, object $user): object`, `update(object $record, array $values, object $user): void` | create and edit through the form |
| `Deletes` | `delete(object $record, object $user): void` | delete |

What a source doesn't implement, the server refuses and the schema doesn't offer: without `Finds` a
record's routes answer 404, without `Writes` a create or an update answers 405, without `Deletes` a delete
answers 405, and `can` says `false` for each. A source that writes or deletes must find its records too:
the panel fails at boot otherwise.

## A report without keys

A report grouped in SQL has rows but no records: nothing to open or change. `ArraySource::of` takes a closure
that returns every row for the filters, and does the rest in memory: search over the `searchable()` columns,
sort, the page, the [summaries](./tables#summaries).

```php
use Illuminate\Support\Facades\DB;
use Kabinet\Resource;
use Kabinet\Source\{ArraySource, Lists};
use Kabinet\Table\{BadgeColumn, ListQuery, NumberColumn, SelectFilter, Summary, Table};

class SalesByCountryResource extends Resource
{
    public const NAME = 'sales-by-country';
    public const LABEL = 'Sales by country';
    public const GROUP = ['Sales'];

    public function table(): Table
    {
        return Table::make()
            ->columns([
                BadgeColumn::make('country')->label('Country')->sortable(),
                BadgeColumn::make('status')->options(OrderStatus::class)->label('Status')->sortable(),
                NumberColumn::make('orders')->label('Orders')->sortable()->summarize(Summary::Sum),
            ])
            ->filters([SelectFilter::make('status')->options(OrderStatus::class)->label('Status')])
            ->paginated(false);
    }

    public function source(): Lists
    {
        return ArraySource::of(fn (ListQuery $query, object $user) => DB::table('orders')
            ->join('customers', 'customers.id', '=', 'orders.customer_id')
            ->where('orders.team_id', $user->team_id)
            ->when($query->filter['status'] ?? null, fn ($orders, string $status) => $orders->where('orders.status', $status))
            ->groupBy('customers.country', 'orders.status')
            ->select('customers.country', 'orders.status')
            ->selectRaw('count(*) as orders')
            ->get());
    }
}
```

A row is an object or an array; its properties are the columns' keys. Without `Finds` the table has no keys
(`keyed: false` in its schema): rows come without `id`, `version` and `can`, and the frontend shows no
checkboxes, no row actions and doesn't open them. Such a resource has no global search either.

A report is exported as it shows with `Export::columns` (the `kabinet/export` package): the columns' labels,
their text (a badge's option label) and the summaries last, for the list's filters, search and order. A filter
the report can't do without starts on its own value with `->default(fn () => date('Y'))->required()`
([Filters](./tables#filters)).

```php
public function allActions(): array
{
    return [...parent::allActions(), Export::columns($this)->authorize(fn (User $user) => $user->isManager())];
}
```

`ArraySource` is for a few hundred rows. A longer list pages in its own query: implement `Lists` and return
`new Page($records, total: $total)`.

## The list query

`list` gets a `Kabinet\Table\ListQuery` that the table has already checked: a sort by a column that isn't
`sortable()`, an unknown filter or a bad filter value answers 422 before the source runs.

| Property | Value |
| --- | --- |
| `page` | the page, from 1 |
| `perPage` | the page size; `null` when the table isn't paged: every row |
| `sort` | `price` or `-price`, or `null`; `sortKey()` and `descending()` split it |
| `search` | the search text, or `null` |
| `filter` | each used filter's value, parsed: a `BooleanFilter` gives a `bool`, a `SelectFilter` the option, a `RangeFilter` `['min' => ?int, 'max' => ?int]`, a `DateFilter` the day (`YYYY-MM-DD`; with `week()` its Monday), a `DateRangeFilter` `['from' => ?string, 'before' => ?string]` (days, or with `time()` moments as the app's zone's `Y-m-d H:i:s`) |
| `searchable` | the keys of the `searchable()` columns |
| `summaries` | the summaries the table shows, by column key |

`Page` takes the records, the total (`null`: the count of the records given) and the summaries keyed by column
and summary (`['orders' => ['sum' => 16]]`).

Filters on a custom table are only the UI and the value check: the source applies them in its own query. A
filter's `query(...)` closure, a relationship filter, a `TrashedFilter` and a dotted column work on models
only; on a resource without one they fail the boot.

## Records with a computed key

`Finds` gives rows keys. A key is any string; one made of several values is `Key::compose(...)`, and
`Key::parts($key)` gives the values back. Each part is URL-encoded, so a part may hold a `:`.

```php
use Kabinet\Key;
use Kabinet\Source\{Finds, Lists, Page};

final class OrderBuckets implements Finds, Lists
{
    public function list(ListQuery $query, object $user): Page { /* … */ }

    public function find(string $key, object $user): ?object
    {
        return $this->findMany([$key], $user)[0] ?? null;
    }

    /** One query for any number of keys: a table's `to` column calls it once per page. */
    public function findMany(array $keys, object $user): array { /* … */ }

    public function key(object $record): string
    {
        return Key::compose($record->customer_id, $record->status);
    }

    public function values(object $record): array
    {
        return get_object_vars($record);
    }
}
```

`find` returns `null` for a key the user may not see, the same as for one that doesn't exist: both are 404.
A record is an object: a model, a DTO, a `stdClass`. Its version, for the form's conflict check, is worked out
from `values`. With an `infolist()` the row opens on its view page.

## Writing

`Writes::create` gets the form's checked values and returns the new record; `update` changes the record
`find` gave. The form's rules run first, as for a model. The transaction is the source's: the core sends the
change event (a change log, realtime) after `create` or `update` returns.

A file field (`FileUpload`, `ImageUpload`) and a model `relationship()` field need a model; on a custom
resource they fail the boot.

## Relations between sources

A column or a select can name another resource's records by key with `to(Resource::class, $title)`. Any
resource whose source implements `Finds` can be the target, a model resource too.

```php
TextColumn::make('warehouse')->to(WarehouseResource::class, 'name'),
RelationshipSelect::make('warehouse')->to(WarehouseResource::class, 'name')->required(),
```

The column holds the key and shows the target's `title`: the whole page's keys go to one `findMany`. The
select searches the target's list and accepts only a key the target's `find` returns for the user. The target
must implement `Finds`; otherwise the panel fails at boot. Searching and sorting by such a column aren't
supported yet.

## Access

A model's records go to the model's policy. A custom resource has no model: the policy is asked about the
resource class, with no record, so register one for it:

```php
Gate::policy(SalesByCountryResource::class, ReportPolicy::class);

class ReportPolicy
{
    public function viewAny(User $user): bool { return true; }
    public function view(User $user): bool { return true; }
}
```

Which records a user sees is the source's own check: it gets the user in every call.

## Without pages

`->paginated(false)` makes a table send every row at once, and the frontend hides the pager. It works on any
table, a model's too. The list's `meta` is one page of all the rows. Over 1000 rows (`Page::LIMIT`) the list
isn't cut: it answers 422, keyed `list`. Narrow it with filters, or page it.

## What a custom resource doesn't have

- Record and bulk actions: a custom resource declaring one fails the boot. A standalone action gets the list query
  (`ListQuery`, checked and parsed as `list` gets it) instead of a query builder: `$this->list($user, $query)` reads its rows.
- Metrics read through the model: a metric on a custom resource takes `->using(fn (ListQuery $query, object $user, ?int $range) => …)`
  and returns its data itself.
- Soft deletes, restore and a `TrashedFilter`.
