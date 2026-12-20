# Tables

## Introduction

A table is a resource's list. It says which columns a user sees, which filters they may use, and how the
list is searched, sorted, paged and summed. The server checks every list request against the table: a
column that isn't `sortable()` can't be sorted, a filter that isn't declared can't be used, and a table
without a `searchable()` column has no search box.

A resource returns its table from `table()`. The same table also backs the resource's
[blocks on pages](#tables-on-pages), its [global search](#global-search) hits and the record's `title`.

```php
use App\Enums\ProductStatus;
use Kabinet\Table\{BadgeColumn, BooleanColumn, BooleanFilter, NumberColumn, SelectFilter, Summary, Table, TextColumn};

public function table(): Table
{
    return Table::make()
        ->columns([
            TextColumn::make('sku')->label('SKU')->sortable()->searchable()->width('8rem'),
            TextColumn::make('name')->label('Name')->sortable()->searchable(),
            TextColumn::make('category.name')->label('Category')->searchable()->filter('category_id'),
            NumberColumn::make('price')->label('Price')->sortable()->summarize(Summary::Sum),
            BadgeColumn::make('status')->options(ProductStatus::class)->label('Status')->filter('status'),
            BooleanColumn::make('active')->label('Active'),
        ])
        ->filters([
            SelectFilter::make('status')->options(ProductStatus::class)->label('Status'),
            SelectFilter::make('category_id')->relationship('category', 'name')->label('Category'),
            BooleanFilter::make('active')->label('Active'),
        ])
        ->perPage(25)
        ->perPageOptions([25, 50, 100]);
}
```

## Defining a table

`Table::make()` starts an empty table. Each method returns the table, so calls chain.

| Method | Effect |
| --- | --- |
| `columns(array $columns)` | adds columns, in display order; call it again to add more |
| `filters(array $filters)` | adds filters, in display order |
| `defaultSort(string $column, string $direction = 'asc')` | the order when the client asks for none; see [Sorting](#sorting) |
| `perPage(int $perPage)` | the page size when the client asks for none: 1 to 100; without it, `kabinet.tables.per_page` (`10`) |
| `perPageOptions(array $sizes)` | the page sizes the UI offers; must include `perPage` |
| `refresh(int $seconds)` | the client reloads the page it shows every N seconds while it is on screen |
| `paginated(false)` | every row on one page, no pager; at most 1000 rows ([Without pages](./sources#without-pages)) |
| `countTotal(false)` | while filters or a search narrow the list, it doesn't also count every record (`34 of 340 rows`): one query less on a large table |
| `searchable(false)` | no search box though columns are searchable, and no global search hits; selects that look its records up still search |
| `filtersDropdown(bool $dropdown = true)` | the filters behind a Filters button next to the search, as Nova shows them; without it, as `kabinet.tables.filters.menu` says |
| `filterDisplay(?bool $label, ?bool $count, ?bool $chips)` | the Filters button's label and count badge, and the row of set filters; those not given as `kabinet.tables.filters` says |
| `density(string $density)` | `normal` or `compact` rows; without it, as `kabinet.tables.density` says |
| `sticky(bool $header = true, bool $column = false)` | the header row, and the first column, stay in view while the table scrolls |
| `actionsColumn(bool\|array $buttons = true)` | rows open by buttons, not a click: View, Edit and Delete as icons, or those named (`['view', 'edit']`), as the user may; the row's actions in one menu; `menu: true` puts View, Edit and Delete in it too. `false`: a click anywhere on the row opens it. Without it, as `kabinet.tables.actions` says: all three |
| `opens(string $page)` | where a row's key links: `view` (the default; without an infolist, the form), `edit`, or the name of a record page; see [Where a row opens](#where-a-row-opens) |

`perPageOptions` takes distinct sizes from 1 to 100, and must contain the table's `perPage`; otherwise the
panel fails at boot. The options only shape the UI: the client may still ask for any `per_page` up to 100.

`refresh` takes at least 2 seconds; a smaller value throws when the table is built.

### Where a row opens

A row opens by its buttons, and by its key, which is a link: the `#` column, or your own column of the model's key.
The key goes to the view page, or to the form when the resource has no infolist. `opens` picks another place:

```php
Table::make()->opens('edit')     // the form; who may not edit the record gets its view page
Table::make()->opens('finance')  // the record page `finance` (`recordPages`); who may not open it gets a 403
```

Like any link, Ctrl, Cmd or a middle click opens it in a new tab. The View and Edit buttons stay as they are. A page
the resource doesn't have fails the panel's boot.

With `actionsColumn(false)` there are no such buttons: a click anywhere on the row opens it, at the same place.

## Columns

Every column is made with `make($key)`. The key is a model attribute, or a related record's attribute with a
dot (`category.name`, see [Relation columns](#relation-columns)). These methods work on every column type:

| Method | Effect |
| --- | --- |
| `label(string $label)` | the column's heading |
| `sortable(?Closure $sortBy = null)` | users may sort by it; see [Sorting](#sorting) |
| `width(string $width)` | a CSS length such as `8rem`, `120px`, `20%` or `12ch`; columns without one share the rest |
| `copyable()` | a button next to the value copies it as shown |
| `toggleable(bool $hidden = false)` | the user may hide the column in the table's settings (⚙), or with `hidden: true` show it |
| `filter(string $key)` | shows filter `key` in the column's header instead of the filter bar |
| `edit(string $key)` | users may change form field `key` from the cell; see [Inline edit](#inline-edit) |
| `visible(Closure $visible)` | who sees the column; see [Who sees what](#who-sees-what) |
| `display(Closure $display)` | the server's text for the value; see [Display](./resources#display) |
| `computed(Closure $value)` | a value worked out per record; see [Computed columns](./resources#computed-columns) |
| `url(Closure $url, bool $newTab = true)` | the value as a link: `fn (Model $record) => ?string`, an `http(s)`, `mailto:`, `tel:`, `viber:` or same-site (`/…`) address, `null` for none; in a new tab unless `newTab: false` |
| `links(Closure $links)` | links after the value, each with its label: `fn (Model $record) => [['label' => 'Viber', 'url' => 'viber://chat?number=…'], …]`, addresses as `url` takes, `[]` for none; opened as `url`'s `newTab` says |
| `link(string\|false\|null $resource, ?Closure $record, ?string $opens)` | which record the value links to, or `false` for none; a related record's text links to it by itself; see [Links to records](#links-to-records) |
| `component(string $name, array $props = [])` | renders the cell with your own frontend component; see [Your own component](./resources#your-own-component) |

::: tip
Without `label()` a column is labelled from its key: `unit_price` becomes "Unit price". Filters too.
:::

`filter('status')` and `edit('status')` name a filter of the table and a field of the form. A name that
doesn't exist fails the panel's boot.

### Links to records

A `TextColumn` of a related record (`client.email`, or `warehouse_code` with `to()`) links to that record by itself,
when a resource of its model is registered and the user may see the record there: the resource's policy answers
`viewAny` and `view`. Otherwise it is plain text. It opens as that resource opens its own records: the view page,
else the form, as a page, drawer or modal. `link` changes that:

```php
TextColumn::make('client.email'),                                                 // links by itself
TextColumn::make('client.email')->link(false),                                    // plain text
TextColumn::make('client.email')->link(ClientResource::class, opens: 'edit'),     // the form, or a record page's name
BadgeColumn::make('client.status')->link(ClientResource::class),                  // any other column type
TextColumn::make('buyer')->computed(fn (Order $order) => $order->client?->email)  // no relation: say which record
    ->link(ClientResource::class, fn (Order $order) => $order->client),
```

With several resources over one model the link goes to the first one registered; name another with `link`. A column
with a `url` keeps its own address. Who may not `update` the record gets its view page instead of the form, and a
record page links only for those its `authorize` allows.

A related record comes with the list's own eager load, so links add no queries. What a `record` closure reads is
yours to load, in the table's `query`.

### TextColumn

Text. It is the only column type that can be searched.

```php
TextColumn::make('name')->label('Name')->sortable()->searchable(),
```

| Method | Effect |
| --- | --- |
| `searchable()` | includes the column in the table's search box; see [Search](#search) |

### NumberColumn

A number. It is the only column type that can be summed or averaged.

```php
NumberColumn::make('price')->label('Price')->sortable()
    ->summarize(Summary::Sum)
    ->summarize(Summary::Avg),
```

| Method | Effect |
| --- | --- |
| `summarize(Summary $summary, string\|false\|null $label = null)` | shows `Summary::Sum` or `Summary::Avg` under the column, named `label` (`false`: the number alone); call once per summary; see [Summaries](#summaries) |

### DateColumn

A day, or with `time()` a moment shown in the user's time zone. The row carries `YYYY-MM-DD` or ISO 8601 in
UTC, whatever the model's cast returns.

```php
DateColumn::make('placed_on')->label('Placed on')->sortable(),
DateColumn::make('created_at')->label('Created')->time(),
```

| Method | Effect |
| --- | --- |
| `time()` | the value is a moment, not a day |
| `timezone(string $zone)` | a moment shown in this IANA zone for every user, over the panel's [`kabinet.timezone`](./#time-zone); implies `time()` |

### BadgeColumn

One of fixed options, shown by its label. Use it for status-like columns.

```php
BadgeColumn::make('status')->options(ProductStatus::class)->label('Status'),
BadgeColumn::make('country')->options(['ua' => 'Ukraine', 'pl' => 'Poland'])->label('Country'),
```

| Method | Effect |
| --- | --- |
| `options(array\|string $options)` | `value => label` pairs, or a backed enum class that implements `Kabinet\HasLabel` |

The row carries the stored value; the frontend shows its label. Sorting a badge column sorts by the stored
value, not by the label.

### BooleanColumn

Yes or no. It has no methods of its own.

```php
BooleanColumn::make('active')->label('Active')->width('5rem'),
```

### ImageColumn

The record's image, small. Its column keeps the file's path; the panel serves the file to whoever sees the column.

```php
ImageColumn::make('photo')->label('Photo')->width('8rem'),                          // the form's `ImageUpload` of this key
ImageColumn::make('logo')->disk('s3'),                                              // a column the form doesn't have
ImageColumn::make('cover')->disk('public')
    ->computed(fn (Slide $slide) => $slide->images['47']['image/jpeg'] ?? null),    // a path from elsewhere
```

With a form's file field of the same key the column shows that field's file, from its disk. Any other column names its
`disk()` (without one, the panel's), and `computed()` gives a path that isn't a column of its own; those need a key the
form has no file field for, or the panel fails to boot. `display()` and `component()` throw. Each image is a request of
its own, made as the row scrolls into view.

### Relation columns

A dotted key shows an attribute of a belongs-to related record: `category.name` reads the model's
`category` relationship and shows the related record's `name`.

```php
TextColumn::make('category.name')->label('Category')->searchable()->filter('category_id'),
```

The related records of a whole page load in one query, through the related model's policy `scope` when a
resource shows that model; a model no resource shows is read through the record, with no policy scope (see
[RelationshipSelect](./fields#relationshipselect)). When the user may not see the related record, or there is
none, the cell is `null`.

A relation column can be searched and, through a to-one (belongs-to) relation, sorted:
`TextColumn::make('topic.title')->sortable()` orders by the related value, as a subquery per row, with rows
without one where the database puts nulls. A related record the user may not see sorts as `null`, as its cell
shows it. A sortable column over a to-many relation fails the boot. Pair the column with a
relationship filter (`filter('category_id')`) to let users narrow by it.

On a to-many relation (`products.name` on a belongs-to-many `products`), the cell is a list: the titles of
the linked records the user may see, ordered by title. The whole page's links load together, and a search
matches a row when any of its titles does.

```php
TextColumn::make('products.name')->label('Products')->searchable(),
```

A column can also show a record of another resource by its key, whatever that resource's source:
`TextColumn::make('warehouse')->to(WarehouseResource::class, 'name')`. See
[Relations between sources](./sources#relations-between-sources).

## Filters

Filters narrow the list. Only declared filters are accepted: an unknown key in `filter[…]` is a `422`.

Every filter is made with `make($key)`. The key is the `filter[key]` name in the list request and, unless
you pass a `query`, the database column it compares. These methods work on every filter type:

| Method | Effect |
| --- | --- |
| `label(string $label)` | the filter's label |
| `dependsOn(array $keys)` | other filters whose values narrow this one's options, by key or as key => related column |
| `query(Closure $query)` | narrows with your own query instead of `where key …` |
| `default(mixed $value)` | the value it starts with: an option, `true`, a range's `['min' => 5]`; a closure is asked on every request |
| `required()` | it can't be cleared: without a value the list takes `default`, which it then needs |
| `visible(Closure $visible)` | who may see and use the filter |

Each table's settings (⚙ next to the search) let the user hide or show its `toggleable` columns, pick its density
and rows per page, and drag a header's edge to move the border between two columns; Reset goes back to the
server's. The browser keeps them per page without the record's id, as "Remember filters" does.

The Filters menu (`kabinet.tables.filters.menu`) lists every filter, those a column's header shows too, in the
order of `filters()`. Its "Remember filters" keeps the table's filters, search and sort in the browser, per page
without the record's id (`/resources/clients/:id/edit`); a link that carries its own filters wins.

`query` gets the query builder and the value after the filter has parsed and checked it: a `bool`, an
option's value, or a range `['min' => ?int, 'max' => ?int]`. The core runs it inside a parenthesised group
of its own, so an `orWhere` in it can't widen the user's scope. Keep the value a bound parameter.

```php
BooleanFilter::make('on_sale')->label('On sale')
    ->query(fn (Builder $query, bool $onSale) => $query->whereRaw(
        $onSale ? "status = 'published' AND active" : "status <> 'published' OR NOT active"
    )),
```

A filter keyed like a computed column must have a `query`; without one the panel fails at boot.

A report is empty without its year: `default` starts it on the current one, and `required` keeps it set. The
server takes `default` too, so a link or an export without the filter shows the same rows.

```php
SelectFilter::make('year')->options(['2025' => '2025', '2026' => '2026'])->default(fn () => date('Y'))->required(),
```

### SelectFilter

One of a list of options, or one related record.

```php
SelectFilter::make('status')->options(ProductStatus::class)->label('Status'),
SelectFilter::make('category_id')->relationship('category', 'name')->label('Category'),
```

| Method | Effect |
| --- | --- |
| `options(array\|string\|Closure $options)` | `value => label` pairs, a list of option arrays, a backed enum class that implements `HasLabel`, or a closure that returns any of these, called on each request that needs the options |
| `relationship(string $relationship, string $title)` | the options are the related records the user may see, shown by `title` |

With fixed options, the list is the allowlist: any other value is a `422`. An option array may carry
`depends`, the values of parent filters it applies to:

```php
SelectFilter::make('status_reason')->label('Reason')->dependsOn(['status'])->options([
    ['value' => 'pending_review', 'label' => 'Pending review', 'depends' => ['status' => ['draft']]],
    ['value' => 'discontinued', 'label' => 'Discontinued', 'depends' => ['status' => ['archived']]],
]),
```

An option without `depends` always applies. One with it applies only when each parent's value is listed, so
with a blank parent it doesn't apply. Every parent an option names must be in `dependsOn`, or the panel fails
at boot.

With `relationship`, the frontend fetches options from the server, searched by `title` and ordered by it, up
to 50 at a time. They go through the related model's policy `scope`, when a resource shows it, and the
filter's own `scope(fn (User $user, Builder $query) => …)`, as a [RelationshipSelect](./fields#relationshipselect)'s.
A record the user may not see is refused with the same message as a key that doesn't exist.

`dependsOn` on a relationship filter narrows its options by the parent filter's value. The parent's key is
a column of the related table: with `dependsOn(['category_id'])`, suppliers are narrowed by their own
`category_id`. Map a key to another column as `dependsOn(['to_type_id' => 'type_id'])`. A parent without a
value narrows nothing.

```php
SelectFilter::make('supplier_id')->relationship('supplier', 'name')->label('Supplier')
    ->dependsOn(['category_id']),
```

### BooleanFilter

True or false.

```php
BooleanFilter::make('active')->label('Active'),
```

The value must be exactly `true` or `false`. `1`, `0` or `TRUE` are refused.

### RangeFilter

A minimum, a maximum, or both, inclusive.

```php
RangeFilter::make('price')->label('Price'),
```

The request sends `filter[price][min]=100&filter[price][max]=500`. Either end may be left out; an empty range
matches everything. Each end must be an integer written as JSON writes it: `1.5`, `1e2` and `007` are
refused. For a decimal column, add `decimal()`: an end may then have a fractional part, such as `9.99`.
Use it only on a decimal column: a database won't compare an integer column with `1.5`.

```php
RangeFilter::make('total')->label('Total')->decimal(),
```

### DateRangeFilter

The days from one date up to another, or with `time()` the moments in between.

```php
DateRangeFilter::make('placed_on')->label('Placed on'),
DateRangeFilter::make('shipped_at')->label('Shipped at')->time(),
```

The request sends `filter[placed_on][from]=2026-12-01&filter[placed_on][before]=2026-12-08`: `from` is
inclusive and `before` exclusive, so that is the first week of December. Either end may be left out. The
user picks days, inclusive on both ends; the frontend sends the day after the last one as `before`. Below the
days it offers Today, Yesterday, Last 7 days, This month and Last month, in the user's calendar.

The ends are days (`YYYY-MM-DD`), or with `time()` moments in UTC (`2026-11-30T22:00:00Z`): the frontend sends
the moment each picked day begins in the user's time zone. Days on a date-time column without `time()` are
the app's time zone's days. `timezone('Europe/Kyiv')` picks the days in that zone instead, over the panel's
[`kabinet.timezone`](./#time-zone); it implies `time()`.

### DateFilter

One day, picked in a calendar. With `week()` the user picks a week: the calendar starts on Monday, tints the
picked day's week, and the filter's value is that week's Monday.

```php
DateFilter::make('placed_on')->label('Day'),
DateFilter::make('placed_on')->label('Week')->week(),
```

The request sends `filter[placed_on]=2026-12-03`. A day matches that day; with `week()` any day turns into its
week's Monday, and the rows from that Monday up to the next one match.

### TextFilter

A text field. By default the column must equal the text; `query()` matches it the app's own way, such as a
phone number normalized and looked up exactly. The value arrives trimmed; a blank field filters nothing.

```php
TextFilter::make('phone')->label('Phone')
    ->query(fn (Builder $clients, string $phone) => $clients->whereHas('phones', fn (Builder $phones) => $phones->where('phone', Phone::e164($phone)))),
```

Any filter can be edited by your own frontend component instead: `component('acme/Query', $props)` names a
component a plugin registers. It gets the filter's props, `id`, `label`, `resource` and `modelValue` (the filter's
text), and emits `update:modelValue` with new text; a bundle without it shows a text box. The value is one string in
the URL, so a long query is JSON, or a short key your plugin stores through its own
[resource route](./plugins#hooks):

```php
TextFilter::make('query')->label('Query')->component('acme/Query', ['fields' => ['status', 'total']])
    ->query(fn (Builder $orders, string $query) => QueryBuilder::apply($orders, json_decode($query, true))),
```

The chip above the table shows a filter's value, or its start when long. `display()` words it on the server
instead, such as a saved query's name for its key; it gets the value as sent, and null leaves the chip as is:

```php
TextFilter::make('query')->component('acme/Query')
    ->display(fn (string $id) => SavedQuery::find($id)?->name),
```

### TrashedFilter

For a model with Eloquent's `SoftDeletes`. Without it, a list shows live records only.

```php
TrashedFilter::make(),
```

| Method | Effect |
| --- | --- |
| `make(string $key = 'trashed')` | a select labelled "Deleted" with two options: `with` (deleted records too) and `only` (just deleted records) |

## Search

The search box looks for the term in every `searchable()` column at once. It is a literal,
case-insensitive substring match: `%`, `_` and `\` in the term match themselves, not patterns. A relation
column is searched among the related records the user may see.

A term that is exactly a record's key, such as `42` or a lowercase UUID, also finds that record.

A table without a `searchable()` column has no search box, and a `search` request to it is a `422`.

Search runs inside the user's scope and next to the filters: it narrows what the filters already selected.

### Your own search

`search()` replaces the column search with the app's query, such as an exact lookup on an indexed column picked
by what the term looks like. The table is then searchable without `searchable()` columns. The query runs in a
group of its own, so its `orWhere` doesn't escape the filters.

```php
Table::make()->search(fn (Builder $clients, string $term) => match (true) {
    str_contains($term, '@') => $clients->where('email', $term),
    ctype_digit($term) => $clients->whereKey($term)->orWhereHas('companies', fn (Builder $c) => $c->where('code', $term)),
    default => $clients->whereHas('phones', fn (Builder $p) => $p->where('phone', Phone::e164($term))),
})
```

### Changing the list's query

`query()` changes the list's query after its search and filters, given the filter values as the client sends
them (defaults filled in). A computed column then reads what it eager loaded, narrowed by a filter, without N+1.

```php
Table::make()
    ->columns([TextColumn::make('manager')->computed(fn (Client $client) => $client->management?->manager?->name)])
    ->query(fn (Builder $clients, array $filters) => $clients->with(['management' => fn ($m) => $m->where('project_id', $filters['project'] ?? null)]))
```

### Global search

A resource takes part in the panel's global search when it sets `SEARCH_TITLE` to one of its table's
columns. Global search runs each resource's own table search and shows up to five records per resource.

```php
public const SEARCH_TITLE = 'name';     // the hit's title
public const SEARCH_SUBTITLE = 'sku';   // optional: the hit's second line
```

Both constants name table columns; a name that isn't a column fails the boot. A user who doesn't see the
`SEARCH_TITLE` column, or whose table has nothing searchable, gets no hits from that resource. A hidden or
`null` subtitle is left out. The `SEARCH_TITLE` column is also each record's `title` in list rows, the form
and the view page.

## Sorting

Only `sortable()` columns can be sorted. A request to sort by anything else is a `422`.

```php
TextColumn::make('name')->label('Name')->sortable(),
```

The request names one column: `sort=price` ascending, `sort=-price` descending. After that, rows are always
ordered by their key, so rows with equal values keep their page from one request to the next.

To sort by something other than the column itself, pass a closure. It gets the query builder and the
direction, `asc` or `desc`. A computed column can only be sorted this way.

```php
NumberColumn::make('orders')->label('Orders')
    ->computed(fn (Customer $customer) => $customer->orders()->count())
    ->sortable(fn (Builder $query, string $direction) => $query->orderBy(
        Order::selectRaw('count(*)')->whereColumn('orders.customer_id', 'customers.id'),
        $direction,
    )),
```

The direction reaches your closure only as one of those two words.

A [relation column](#relation-columns) through a to-one relation sorts by the related value with no closure:
`TextColumn::make('topic.title')->sortable()`, and `defaultSort('topic.title')`.

### Default sort

Without `sort`, rows come in key order. `defaultSort` picks another order; the column must be `sortable()`,
or the panel fails at boot. A client's `sort` still wins.

```php
Table::make()
    ->columns([
        TextColumn::make('id')->label('ID')->sortable(),
        TextColumn::make('number')->label('Number')->sortable(),
    ])
    ->defaultSort('id', 'desc');
```

The UI marks that column as sorted. A column named after the model's key (`id` here) shows the key, so the
UI drops its own `#` column.

## Paging

Every list is paged. The request sends `page` and `per_page`:

| Parameter | Accepted | Otherwise |
| --- | --- | --- |
| `page` | an integer from 1 to 1,000,000 | page 1 |
| `per_page` | an integer from 1 to 100 | the table's `perPage` |

A bad `page` or `per_page` falls back quietly, as an old bookmark should. A page past the last one is empty.
The response's `meta` has `page`, `per_page`, `total` and `last_page`.

A short list can come whole: `->paginated(false)` sends every row in one response and the frontend shows no
pager. Over 1000 rows the list answers 422 (keyed `list`) instead of cutting it. See
[Data sources](./sources#without-pages).

## Summaries

A `NumberColumn` can show a sum and an average under the table.

```php
NumberColumn::make('price')->label('Price')->summarize(Summary::Sum)->summarize(Summary::Avg),
```

A summary is named by the client (`Sum 33 695`); `summarize(Summary::Sum, 'Total')` names it, and
`summarize(Summary::Sum, false)` shows the number alone.

| Summary | Result |
| --- | --- |
| `Summary::Sum` | the total; keeps the column's type (an integer for an integer column) |
| `Summary::Avg` | the average, as a float |

Summaries cover every row the list selects, not just the visible page: the user's scope, the search and the
filters all apply. Over no rows a summary is `null`. They come in the list response as `summaries`, keyed by
column and summary: `{ "price": { "sum": 1234, "avg": 61.7 } }`.

A column hidden from the user takes its summaries with it. A computed column can't be summarized; that fails
the boot.

## Inline edit

`edit($field)` lets users change a form field from the column's cell. A pencil opens the field, together with
the fields that read it (`dependsOn`, `visibleWhen`, `sync`).

```php
BadgeColumn::make('status')->options(ProductStatus::class)->label('Status')->edit('status'),
TextColumn::make('category.name')->label('Category')->edit('category_id'),
```

The field may differ from the column: a relation column `category.name` edits the `category_id` field. The
field must be in the resource's form, or the panel fails at boot.

The cell saves as an ordinary partial update of the record, `PATCH …/records/{id}` with the changed values
and the record's version. Nothing is new on the server: the policy's `update`, the field's rules, its
`visible` and `readonly`, and the version check all apply as they do on the form. The frontend offers the
pencil only to a user who may update the record and change that field.

## Who sees what

Columns and filters take `visible()`, a closure that gets the user:

```php
NumberColumn::make('quantity')->label('Quantity')->summarize(Summary::Sum)
    ->visible(fn (User $user) => $user->role !== Role::Viewer),
RangeFilter::make('quantity')->label('Quantity')
    ->visible(fn (User $user) => $user->role !== Role::Viewer),
```

A hidden column is gone for that user before anything reads the table: it isn't in the schema or the rows,
it can't be searched or sorted by, and its summaries aren't computed. A hidden filter isn't in the schema,
and using it is a `422`, as for a filter that doesn't exist.

::: tip
Hide the matching filter with the column. A range filter over a hidden column would let a user guess its
values one request at a time.
:::

Which records a user sees at all comes from the model policy's `scope`; see [Access](./resources#access).
Every list, search, filter option and summary runs inside it.

## Tables on pages

A resource's table can sit on any page, as `Block::table`. It uses the resource's own endpoints, table and
policy. See [Pages and layout](./pages) for the rest of the page.

```php
Block::table('products', filters: ['status' => 'draft'], actions: ['reprice']),
```

| Argument | Effect |
| --- | --- |
| `filters` | fixed `filter[…]` values the UI hides |
| `actions` | which of the resource's actions the table offers; all when absent |
| `recordFilter` | on a resource's view or edit page: the filter that gets the page record's key |
| `Block::relation($relation, $resource)` | on a resource's view or edit page: the record's to-many relation, listed by `$resource` ([Relation managers](./resources#relation-managers)) |
| `id` | names the table for other blocks: a detail table's `master`, a metric's `table` |
| `master` | from `Block::master($id, $filter)`: the selected row of table `$id` goes into filter `$filter` |
| `formMode` | `page`, `modal` or `drawer`: how records opened from this table show |

Every filter a block names, in `filters`, `recordFilter` or `master`, must be a filter of the resource's
table, or the panel fails at boot.

::: warning
Fixed `filters` narrow the list for convenience. They are not a security boundary: the client sends them
like any other filter. What a user may see is the policy's `scope`.
:::

`formMode` beats the resource's `FORM_MODE` for the records this table opens, their edit form and its
**+ New**; `viewMode`, only their view page (`VIEW_MODE`). A list can open records as pages while a relation table on a customer's page opens them in a
drawer:

```php
Block::relation('orders', OrderResource::NAME, formMode: 'drawer'),
```

## The list request

The frontend lists records with `GET {prefix}/resources/{resource}/records`:

```text
?page=2&per_page=25&sort=-price&search=desk&filter[status]=draft&filter[price][min]=100
```

The response:

```json
{
  "data": [
    { "id": "7", "title": "Desk", "values": { "name": "Desk", "price": 120 }, "can": { "update": true, "delete": true }, "version": "…" }
  ],
  "meta": { "page": 2, "per_page": 25, "total": 61, "last_page": 3 },
  "summaries": { "price": { "sum": 7340 } }
}
```

A row's `values` hold the table's columns only, computed and related values included. A row also has
`display` when a column has [display text](./resources#display) for it. Record keys are always strings.

A bad `sort`, `search` or filter value is a `422`. All problems come back at once, keyed by parameter:
`sort`, `search`, `filter.status`. A blank filter value counts as no filter.
