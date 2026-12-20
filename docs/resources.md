# Resources

## Introduction

A resource puts an Eloquent model into the panel. It says how records are listed (the table), edited (the
form) and viewed (the infolist), and what can be done to them (actions). You write one resource class per
model you want to manage. See [concepts](/guide/concepts#resources) for the ideas behind each part.

This page is the overview. Every option is in the references: [Fields](./fields), [Tables](./tables),
[Infolist](./infolist) and [Files](./files).

A resource without a model, such as a report grouped in SQL or records from an API, returns its own source
from `source()`: see [Data sources](./sources).

## Declaring a resource

To add a model to the panel, extend `Kabinet\Resource`, set its constants and return a form and a table.

```php
use App\Models\Supplier;
use Kabinet\Form\{Form, TextInput, Toggle};
use Kabinet\Resource;
use Kabinet\Table\{BooleanColumn, Table, TextColumn};

class SupplierResource extends Resource
{
    public const MODEL = Supplier::class;
    public const NAME = 'suppliers';        // used in URLs: /kabinet/resources/suppliers/…
    public const LABEL = 'Suppliers';       // the menu entry
    public const TITLE = 'All suppliers';   // optional: the screen's heading and browser tab, LABEL when absent
    public const GROUP = ['Inventory', 'Partners']; // optional: the menu groups it sits in, outermost first
    public const ICON = 'truck';            // optional: an icon's name in the frontend's registry (Lucide names)
    public const SORT = 10;                 // optional: its place in the menu among its siblings, lower first (see Menu)
    public const FORM_MODE = 'modal';       // page (default), modal or drawer
    public const VIEW_MODE = 'page';        // optional: how the view page opens, FORM_MODE when absent
    public const SEARCH_TITLE = 'name';     // a table column: adds the resource to global search
    public const MENU = false;              // optional: keep it out of the menu built from resources
    public const READONLY = true;           // optional: no create or edit, whatever the policy says

    public function form(): Form
    {
        return Form::make([
            TextInput::make('name')->label('Name')->required()->maxLength(255),
            Toggle::make('active')->label('Active'),
        ]);
    }

    public function table(): Table
    {
        return Table::make()->columns([
            TextColumn::make('name')->label('Name')->sortable()->searchable(),
            BooleanColumn::make('active')->label('Active'),
        ]);
    }
}
```

A constant can't call a translator. To translate the label, the groups or the heading, override the static
methods that read them, `label()`, `group()` and `heading()` (a page has them too):

```php
public static function label(): string
{
    return __('shop.suppliers');
}
```

In `app/Kabinet` the panel finds it by itself (`discover`); elsewhere, register it with `->resource(SupplierResource::class)` (see [Installation](./#installation)).

Some columns must come from the signed-in user, never from the request — a tenant or an author. Return them
from `presets()`:

```php
public function presets(): array
{
    return ['team_id' => fn ($user) => $user->team_id];
}
```

Everything else is optional:

| Method | What it returns |
| --- | --- |
| `infolist()` | the view page's entries; without it a record opens in its form |
| `actions()` | the resource's [actions](./actions) |
| `metrics()` | numbers for [dashboard blocks](./pages#metrics) |
| `bulkDeletes()` | who may use the built-in bulk delete |
| `pages()` | the resource's own screens, as [block trees](./pages) |

::: tip
A model that uses Eloquent's `SoftDeletes` gets a trash for free: delete, restore and delete permanently.
:::

## Form

The form decides which columns a user can edit. Each rule you add, such as `required()` or `min(0)`, is sent
to the frontend and also validated on the server.

```php
use Kabinet\Form\{Form, ImageUpload, NumberInput, Select, TextInput};

public function form(): Form
{
    return Form::make([
        TextInput::make('sku')->label('SKU')->required()->maxLength(32)->unique(),
        TextInput::make('name')->label('Name')->required()->maxLength(255),
        NumberInput::make('price')->label('Price')->required()->min(0)->default(0),
        Select::make('status')->options(ProductStatus::class)->label('Status')->required(),
        ImageUpload::make('photo')->label('Photo')->maxSize(1048576),
    ]);
}
```

Fields: `TextInput`, `NumberInput`, `Toggle`, `Select`, `RelationshipSelect`, `MarkdownEditor`, `RichEditor`, `CodeEditor`, `FileUpload`,
`ImageUpload`, `Repeater`. `options()` takes a backed enum class or a list. A failed rule is a `422` with the message
under the field's name.

To show a field only for some values of another, give it a condition the browser can check, and the options
that fit each value:

```php
Select::make('status_reason')->label('Reason')->required()->dependsOn(['status'])
    ->visibleWhen(['op' => 'in', 'args' => [['field' => 'status'], ['value' => ['draft', 'archived']]]])
    ->options([
        ['value' => 'pending_review', 'label' => 'Pending review', 'depends' => ['status' => ['draft']]],
        ['value' => 'discontinued', 'label' => 'Discontinued', 'depends' => ['status' => ['archived']]],
    ]),
```

When the fields themselves depend on the record, such as an image per size its slider shows, add them with
`forRecord()`:

```php
Form::make([TextInput::make('title')->required()])
    ->forRecord(fn (Slide $slide) => array_map(
        fn (string $size) => ImageUpload::make("images->{$size}")->label($size),
        $slide->slider?->sizes ?? [],
    )),
```

They go after the form's own fields, or in place of the one with the same key: a setting's `value` may be a
`NumberInput` for one row and a `CodeEditor` for another. The record's page, its uploads, validation and saving all use
them. A new record has only the form's own fields, so it is saved first; lists and bulk actions know only those
too. The closure runs on every read and write of a record, its deletion included, so let it stand a missing relation.
A `RelationshipSelect` or `MorphToSelect` can't be among them.

When only the server can tell a field's state, because it needs the database, use `sync()`. The frontend
asks again whenever a listed field changes; the rule may return `required`, `readonly` and `value`. Saving
applies the same rule.

```php
Toggle::make('active')->label('Active')
    ->sync(['supplier_id'], fn (array $values, User $user) => self::heldBySupplier($values, $user)
        ? ['readonly' => true, 'value' => false]
        : []),
```

### Repeater

A list of rows kept in one JSON column, each row edited by the repeater's own fields:

```php
Repeater::make('contacts')->label('Contacts')->fields([
    TextInput::make('name')->label('Name')->required()->maxLength(100),
    TextInput::make('phone')->label('Phone'),
    Toggle::make('primary')->label('Primary'),
])->maxItems(5),
```

The column is a nullable `json` one, cast to `array` on the model. The client gets a list, `[]` for a NULL column, and every row has each
field's key, in order; a save keeps only those keys and stores `null` as no rows. `minItems()` and `maxItems()`
bound the count. The list is checked first, then each row by its fields, as a create would check them: an error
is keyed `contacts.1.name`. A row field is a `TextInput`, `MarkdownEditor`, `NumberInput`, `Select` or `Toggle`
with no `visible`, `readonly`, `unique`, `sync`, `default`, `dependsOn` or `visibleWhen`: anything else throws
when the panel boots.

On the view page, a `TableEntry` shows the rows as a small table, one column per entry, keyed by the
row's keys:

```php
TableEntry::make('contacts')->label('Contacts')->entries([
    TextEntry::make('name')->label('Name'),
    TextEntry::make('phone')->label('Phone'),
    BooleanEntry::make('primary')->label('Primary'),
]),
```

Its value is the rows with those keys only, `[]` when there are none. A row entry is a `TextEntry`,
`NumberEntry`, `BadgeEntry` or `BooleanEntry`; it is hidden with the repeater field, like any entry.

### Your own component

A field can be rendered by a component of your frontend instead of the built-in one. Name it
`vendor/Component`, so it never clashes with a built-in, and pass the props it needs:

```php
NumberInput::make('quantity')->label('Quantity')->required()->min(0)
    ->component('acme/Stepper', ['step' => 5]),
```

The component gets its props next to the field's own (`label`, `required`, `min`); where both name the same
prop, the field's wins. The server still checks the value as this field: the component changes how the field
looks, not what it accepts. It throws on another name, and on a file field, whose uploads the client finds by the
built-in component. The component starts from the field's `default`, or empty; register it on the
frontend (see Frontend → Your own components).

A table column and a view entry take `component` the same way, with the same props rule:

```php
NumberColumn::make('price')->label('Price')->sortable()->summarize(Summary::Sum)
    ->component('acme/Money', ['currency' => 'EUR']),
NumberEntry::make('price')->label('Price')->component('acme/Money', ['currency' => 'EUR']),
```

The column still sorts, searches, filters and sums as the column it was built as, and the record's value is
sent unchanged: the component only shows it. `FileEntry` and `ImageEntry` throw, as file fields do.

## Table

The table is the resource's list. Mark the columns users may sort and search by; anything else is refused.

```php
use Kabinet\Table\{BadgeColumn, NumberColumn, Summary, Table, TextColumn};

public function table(): Table
{
    return Table::make()
        ->columns([
            TextColumn::make('sku')->label('SKU')->sortable()->searchable()->width('8rem'),
            TextColumn::make('name')->label('Name')->sortable()->searchable(),
            NumberColumn::make('price')->label('Price')->sortable()
                ->summarize(Summary::Sum)->summarize(Summary::Avg),
            BadgeColumn::make('status')->options(ProductStatus::class)->label('Status')->filter('status'),
        ])
        ->perPageOptions([10, 25, 50, 100])
        ->refresh(60); // reload the visible page every 60 seconds
}
```

Columns: `TextColumn`, `NumberColumn`, `BadgeColumn`, `BooleanColumn`. `filter('status')` puts that filter
in the column's header instead of the filter bar. `edit('status')`: the user can change the form field `status`
from the cell (a pencil opens it with the fields that depend on it).

### Display

`display` gives the server's text for a value, shown instead of it. The row keeps the value itself, so
sorting, summaries, filters, search and export still use it. The closure gets the value and the record;
returning `null` means no text for that one. It works on every column and view entry, custom components
included, except `FileEntry` and `ImageEntry`, which throw.

```php
NumberColumn::make('quantity')->label('Quantity')
    ->display(fn (int $quantity) => $quantity === 0 ? 'Out of stock' : "{$quantity} in stock"),
```

The texts travel as the record's `display` in list rows and on the view page only. A column hidden from the user takes
its text with it.

### Computed columns

A computed column has no database column: its value is worked out per record and sent like any other.

```php
BooleanColumn::make('on_sale')->label('On sale')
    ->computed(fn (Product $product) => $product->status === ProductStatus::Published && $product->active),
```

Entries take `computed` too; a computed entry needs a computed column of the same key, which decides who
sees it. Computed values appear in list rows and on the view page only, not in the form's record.

A computed column has nothing to query, so the app sorts and filters by it with its own query. Pass
`sortable` a closure that gets the query and the direction, `asc` or `desc`. A filter keyed like the
column takes `query`, a closure that gets the query and the value as the filter parsed it:

```php
BooleanColumn::make('on_sale')->label('On sale')->filter('on_sale')
    ->computed(fn (Product $product) => $product->status === ProductStatus::Published && $product->active)
    ->sortable(fn (Builder $query, string $direction) => $query->orderByRaw(
        "CASE WHEN status = 'published' AND active THEN 1 ELSE 0 END {$direction}"
    )),

BooleanFilter::make('on_sale')->label('On sale')
    ->query(fn (Builder $query, bool $onSale) => $query->whereRaw(
        $onSale ? "status = 'published' AND active" : "status <> 'published' OR NOT active"
    )),
```

Plain `sortable()`, `searchable()`, summaries or a filter without `query` on a computed column fail the
panel's boot. Any column may use a sort closure, and any filter may use `query`.

## Filters and search

Filters let users narrow the list. Add them to the table; only declared filters are accepted.

```php
use Kabinet\Table\{BooleanFilter, RangeFilter, SelectFilter, TrashedFilter};

->filters([
    SelectFilter::make('status')->options(ProductStatus::class)->label('Status'),
    BooleanFilter::make('active')->label('Active'),
    RangeFilter::make('price')->label('Price'),
    SelectFilter::make('category_id')->relationship('category', 'name')->label('Category'),
    SelectFilter::make('supplier_id')->relationship('supplier', 'name')->label('Supplier')
        ->dependsOn(['category_id']),     // options narrowed by the chosen category
    TrashedFilter::make(),                // show deleted records too, or only them
])
```

A filter's `query(fn ($query, $value) => …)` replaces its own `where key …`. The value arrives already
parsed and checked: a bool, an option, or a range `['min' => ?int, 'max' => ?int]`. Keep the value as a
bound parameter. The core runs the closure in a parenthesised group of its own, so an `OR` in it
can't widen the user's scope.

The search box looks in every `searchable()` column, relation columns such as `category.name` included.
Global search uses the same search and shows `SEARCH_TITLE` and `SEARCH_SUBTITLE` for up to five records
per resource. The same `SEARCH_TITLE` column is every record's `title` (list rows, the form, the view page), when
the user sees it.

## Access

Access comes from the model's Laravel policy. The panel asks it before anything else and hides what the user
may not do: the menu entry, buttons, records.

| Policy method | Checked for |
| --- | --- |
| `viewAny` | the menu entry and every request to the resource |
| `view`, `update`, `delete` | one record |
| `create` | new records and imports |
| `restore`, `forceDelete` | a record in the trash |
| `scope` | every list and lookup: which records the user may see |

`scope` is the one method Laravel doesn't have. It turns `view` into a query condition, so lists, filters
and totals only ever see the user's records.

```php
class ProductPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Product $product): bool
    {
        return $user->team_id === $product->team_id;
    }

    public function scope(User $user, Builder $query): Builder
    {
        return $query->where('team_id', $user->team_id);
    }
}
```

::: warning
A model without a policy `scope` method can't be listed: the panel refuses rather than show every row.
`scope` must select exactly the records `view` allows. Opening one record asks both, so a record `view` refuses
is a 404 even inside the scope; lists ask `scope` alone.
:::

`READONLY` refuses `create` and `update` before the policy is asked: no create button, no edit form, no import.
`delete` and actions still go to the policy, so a read-only resource can still have actions that change records.

To hide a field from some users, or let them see it without changing it, pass a check to `visible()` or
`readonly()`:

```php
NumberInput::make('quantity')->visible(fn (User $user) => $user->role !== Role::Viewer),
NumberInput::make('price')->readonly(fn (User $user) => $user->role !== Role::Editor),
```

A hidden field is gone for that user: not in the schema, the rows, the totals, the sorts or the input.
Input for a read-only field is ignored. Columns and filters take `visible()` too.

::: tip
Hide the matching column and filter as well. A range filter over a hidden column would let a user guess
its values.
:::

## Relationships

Relationships use the model's Eloquent relations. To let users pick a related record, use a
`RelationshipSelect` with the relation's name and the column to show:

```php
use Kabinet\Form\RelationshipSelect;

RelationshipSelect::make('category_id')->relationship('category', 'name')->label('Category')->required(),
RelationshipSelect::make('supplier_id')->relationship('supplier', 'name')->dependsOn(['category_id']),
```

The options are searched on the server and read through the related model's policy `scope`, so users only
see records they may view. To show the related name in the table or the infolist, use a dot path:
`TextColumn::make('category.name')`.

To manage a category's products on the category's own page, add a products table narrowed to that category.
`recordFilter` names a filter of the products table that receives the category's key:

```php
public function pages(): array
{
    return [...parent::pages(), 'edit' => [
        Block::form(self::NAME),
        Block::tabs([Block::tab('Products', [Block::table(ProductResource::NAME, recordFilter: 'category_id')])]),
    ]];
}
```

A table may open its records differently from the resource's `FORM_MODE`: `formMode` (`page`, `modal` or
`drawer`) applies to the records it opens, their edit form and its **+ New**. Orders can open as pages from their
own list and in a drawer from a customer's page:

```php
Block::tabs([Block::tab('Orders', [Block::relation('orders', OrderResource::NAME, formMode: 'drawer')])]),
```

The view page may open apart from the form: with `VIEW_MODE = 'page'` and `FORM_MODE = 'drawer'` a customer's card
is a page, and its **Edit** opens the form in a drawer over it; after a save the card under it reloads. A table's
`viewMode` does the same for the records it opens: `Block::relation('orders', OrderResource::NAME, viewMode: 'page',
formMode: 'drawer')`.

### Relation managers

`Block::relation` lists a to-many relation of the page's record with another resource: its table, filters and
actions, narrowed to the related records. Name the model's relation and the resource that lists its model; the
panel reads the rest from the relation itself and checks both at boot.

```php
// Customer: public function orders(): HasMany
'view' => [Block::infolist(self::NAME), Block::relation('orders', OrderResource::NAME)],

// Product: public function suppliers(): BelongsToMany
'edit' => [Block::form(self::NAME), Block::relation('suppliers', SupplierResource::NAME)],
```

- **Has-many** (and morph-many): **+ New** makes a record of the relation, its foreign key (and morph type) set by
  the server.
- **Many-to-many**: **Attach** links an existing record and **Detach** unlinks one; the record stays. Both need
  `update` on the page's record, and offer only records the user may see in the other resource.

A many-to-many link may hold values of its own, in the pivot table's columns: give them as form fields in `pivot`.

```php
// Plan: public function complements(): BelongsToMany (table `shop4_plans_complements`)
Block::relation('complements', PlanResource::NAME, pivot: [
    Toggle::make('virtual'),
    NumberInput::make('quantity')->min(1)->max(255)->required(),
]),
```

**Attach** asks for them in a dialog, the table shows them after its columns, and each row's **Edit link** changes
them. They are checked as an action's form is, and need `update` on the page's record, as Attach does. The relation
needs no `withPivot`: the panel reads the columns the fields name. A pivot field writes one column of the link, so it
picks no records and takes no files (`RelationshipSelect`, `FileUpload` throw at boot). Doctrine has no pivot
columns on a many-to-many association, so `pivot` throws at boot there.

The list is the other resource's own: its scope, its policies. `recordFilter` still works for a filter that
isn't a relation.

Every row is the page record's, so the columns that only say so (the foreign key, a morph's type and id) are left
out. To show other columns, or the table's in another order, name them; any table block takes `columns`:

```php
Block::relation('phones', PhoneResource::NAME, columns: ['phone', 'type', 'default']),
```

A key that isn't a column of the resource's table throws at boot.

For two tables side by side, where picking a row in one filters the other, see [Pages](./pages).

## Record pages

A record may have pages besides its view and edit pages, built of the same blocks as the view page:
`/resources/clients/5/finance`.

```php
use Kabinet\RecordPage;

public function recordPages(): array
{
    return [
        RecordPage::make('finance', 'Finance', [
            Block::infolist(self::NAME),
            Block::relation('payments', PaymentResource::NAME),
        ])->authorize(fn (User $user, Client $client) => $user->can('finance', $client)),
    ];
}
```

Nothing links to a record page by itself: an action opens it, a table's rows ([`opens`](./tables#where-a-row-opens)) or
a value's [`link`](./tables#links-to-records), so you decide who sees the way there and where.

```php
Action::make('finance')->label('Finance')->showOn('view')
    ->handle(fn (Client $client) => Effect::open(ClientResource::NAME, $client, page: 'finance'));
```

Its address can still be typed, so the page checks for itself: who may view the record may open it, and
`authorize()` narrows that further (a 403 otherwise), for the page and the relations only it lists. A name is lowercase letters, digits, `_` and `-`, and not
`index`, `create`, `view` or `edit`. Other modules add tabs to its named tab blocks as on any page.

## Extending from another module

In a modular app, one module owns a resource and others add to it: a sales module adds a field to the managers
of a dealers module, without the dealers module knowing about sales. The owner adds nothing; each other module
calls `Kabinet::extend()` from its service provider:

```php
use Kabinet\Extension;
use Kabinet\Kabinet;

// in the sales module's service provider, register()
$this->app->extend(Kabinet::class, fn (Kabinet $kabinet) => $kabinet->extend(ManagerResource::class,
    fn (Extension $e) => $e
        ->fields(TextInput::make('phone_ext')->label(__('Phone extension')))
        ->columns(TextColumn::make('phone_ext')->label(__('Phone extension')))
        ->filters(SelectFilter::make('team')->options(Team::class))
        ->actions(Action::record('call', fn (Manager $manager) => Telephony::call($manager)))));
```

What a module adds goes after the resource's own fields, columns, filters and actions, in the order the
modules registered. To put it somewhere else, the resource places it itself:

```php
public function form(): Form
{
    return Form::make([TextInput::make('name'), ...$this->extensionFields(), TextInput::make('notes')]);
}

public function table(): Table
{
    return Table::make()->columns([TextColumn::make('name'), ...$this->extensionColumns()])
        ->filters([...$this->extensionFilters()]);
}
```

A module can also add blocks to the end of the resource's pages (`index`, `create`, `view`, `edit`), such as a
relation manager of its own resource on the owner's edit page:

```php
$kabinet->extend(DealerResource::class, fn (Extension $e) => $e
    ->blocks('edit', Block::relation('commissions', CommissionResource::NAME, formMode: 'drawer')));
```

Or a tab at the end of the resource's tabs, when the resource names them. `sort` orders the added tabs among
themselves; the name stays on the server:

```php
// ClientResource::pages()
'edit' => [Block::form(self::NAME), Block::tabs([Block::tab('Phones', [/* ... */])], name: 'client')],

// another module
$kabinet->extend(ClientResource::class, fn (Extension $e) => $e
    ->tab('client', 'Orders', [Block::relation('orders', OrderResource::NAME)], sort: 20));
```

Tabs of one name on several pages (`view` and `edit`) all get the tab. The name is optional: unnamed tabs take
no tabs from modules. To put the added tabs in the middle of its own, the resource places them by hand, with or
without a name on the block:

```php
Block::tabs([Block::tab('Phones', [/* ... */]), ...$this->extensionTabs('client'), Block::tab('Groups', [/* ... */])])
```

- **Any order.** A module may extend a resource before it is registered, or one that never is (its module is off).
- **Same access.** Added fields, columns and actions pass the same checks as the resource's own: `visible()`,
  the policy, `authorize()`.
- **Clashes fail the boot.** A key the resource or another module already uses is an error that names the class
  that called `extend`: so is a relation already on the page, a tab label already in its tabs, a block for a page the
  resource doesn't have, and a tab for tabs it doesn't name.
