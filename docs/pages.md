# Pages and layout

## Introduction

A page is a screen of your own in the panel's menu, built from blocks: sections, grids, tabs, tables and
metrics. You need one for a dashboard, or to put several resources' tables on one screen. Every block uses
its resource's endpoints and policy, so a page needs no API of its own, and each user gets only the blocks
they may see. See [concepts](/guide/concepts#pages).

To add a page, extend `Kabinet\Page`, give it a name and a label, and return its blocks from `layout()`.
Then register it with `->page(OverviewPage::class)` on the panel.

```php
use Kabinet\Block;
use Kabinet\Page;

class OverviewPage extends Page
{
    public const NAME = 'overview';

    public const LABEL = 'Overview';

    public const TITLE = 'Shop overview';   // the heading and browser tab; LABEL when absent

    public const GROUP = ['Sales'];         // optional: menu groups, outermost first

    public const ICON = 'chart-line';       // optional: an icon's name in the frontend's registry

    public function layout(): array
    {
        return [
            Block::section(
                [Block::table('products', filters: ['status' => 'draft'], actions: ['reprice'])],
                label: 'Drafts',
                description: 'Products waiting to be published.',
            ),
            Block::grid([
                Block::section([Block::table('categories')], label: 'Categories'),
                Block::section([Block::table('suppliers')], label: 'Suppliers'),
            ], columns: [1, 2]),
            Block::tabs([
                Block::tab('Published', [Block::table('products', filters: ['status' => 'published'])]),
                Block::tab('Archived', [Block::table('products', filters: ['status' => 'archived'])]),
            ]),
        ];
    }
}
```

| Block | What it shows |
| --- | --- |
| `Block::section($children, label:, description:)` | blocks one after another, with a heading |
| `Block::grid($children, columns:)` | blocks side by side |
| `Block::tabs([Block::tab($label, $children), …])` | one tab at a time |
| `Block::table($resource, filters:, actions:)` | a resource's list; `filters` are fixed and hidden, `actions` picks which actions it offers |
| `Block::metric($name, table:)` | a metric of a resource |

A user who may not view a resource doesn't get its blocks, and a section, grid or tab left empty disappears.

::: warning
Fixed `filters` only narrow the list for convenience; they are not a security boundary. What a user may see
is the policy's `scope`.
:::

To show the page to some users only, override `allows()`:

```php
public function allows(object $user): bool
{
    return ProductResource::setsPrices($user);
}
```

To link two tables, so that picking a row in one filters the other, give the first an `id` and the second a
`master`. The selected category's key goes into the products table's `category_id` filter:

```php
Block::grid([
    Block::table('categories', id: 'categories'),
    Block::table('products', master: Block::master('categories', 'category_id')),
]),
```

::: tip
`Kabinet::validate()` checks every page at boot: unknown resources, actions, filters and `master` links fail
the app's start, not a request.
:::

## Page actions

A page may have actions of its own, next to its heading: something to do that touches no records, such as
mailing the team or rebuilding a cache. Return them from `actions()`, made with `Action::page`. The handler
takes the user and the form's values, runs in a transaction, and may return an [effect](./actions#effects).

```php
use Kabinet\Action;
use Kabinet\Effect;
use Kabinet\Form\TextInput;

public function actions(): array
{
    return [
        Action::page('announce', function (User $user, array $values) {
            Mail::to($user->team->members)->send(new PriceNotice($values['note']));

            return Effect::message('Sent.');
        })->label('Announce prices')->icon('megaphone')
            ->field(TextInput::make('note')->required()),
    ];
}
```

Whoever may open the page may run its actions; `->authorize(fn (User $user) => …)` narrows that. A page action
is never queued: for long work, dispatch a job from the handler. Its form has no related records to pick, so a
`RelationshipSelect` there fails the boot; use a `Select` with options.

## A component of your own

When blocks are not enough (a file library, a report with its own controls), a page shows a frontend component of
yours with `Block::component('acme/Report', $props)`, registered in the frontend under that name like a custom
field's. It gets `$props`, and talks to the page's own endpoints:

```php
use Kabinet\Http\Request;
use Kabinet\Http\Response;

public function layout(): array
{
    return [Block::component('acme/Report', ['page' => self::NAME])];
}

public function endpoints(): array
{
    return [
        'GET totals' => fn (Request $request) => Response::json(['sum' => Order::where('team_id', $request->user->team_id)->sum('total')]),
        'POST recount' => function (Request $request) {
            Recount::dispatch($request->user);

            return Response::empty();
        },
    ];
}
```

`GET /kabinet/pages/report/endpoints/totals` and `POST …/endpoints/recount` call them, with the panel's session and
CSRF, only for a user who may open the page (`allows`); any other is 403. A key names its method: a `GET` reaches
only a `GET` endpoint, and must change nothing. The frontend calls them with `api.request('GET', '/pages/report/endpoints/totals')`.
They are the backend's own, so a plugin page works on every framework the panel runs on.

## Grid columns

| Code | Result |
| --- | --- |
| `Block::grid($children)` | one row, a column per child |
| `Block::grid($children, columns: 4)` | 4 equal columns, children wrap |
| `Block::grid($children, columns: [2, 10])` | one row, a weight per child: 2/12 and 10/12 |

When a user may not see a child, its weight goes with it and the row stays full. On narrow screens every
block takes the whole row.

## Metrics

Metrics are numbers over a resource's records: totals, counts by status, records per day. Declare them on
the resource with `metrics()`; each one only counts the records the user may see.

```php
use Kabinet\Metric\{PartitionMetric, ProgressMetric, TrendMetric, ValueMetric};

public function metrics(): array
{
    return [
        ValueMetric::make('new_products', fn (Builder $products) => $products->count())
            ->label('New products')->ranges([7 => '7 days', 30 => '30 days']),
        ValueMetric::make('stock_value', fn (Builder $products) => $products->sum(DB::raw('quantity * price')))
            ->label('Stock value')->refresh(30)
            ->authorize(fn (User $user) => $user->role !== Role::Viewer),
        ProgressMetric::make('stock_goal', fn (Builder $products) => $products->sum('quantity'), 100)
            ->label('Stock goal'),
        PartitionMetric::make('products_by_status', 'status', ProductStatus::class)->label('By status'),
        TrendMetric::make('products_per_day')->label('New products per day')->ranges([7 => '7 days']),
    ];
}
```

| Metric | Shows |
| --- | --- |
| `ValueMetric` | one number; with `ranges()`, also the period before |
| `ProgressMetric` | a number against a target |
| `PartitionMetric` | how many records have each option of a column |
| `TrendMetric` | records per day of the range |

`ranges()` takes days and labels and counts by `created_at`; pass another column as its second argument.
`refresh()` reloads the card every N seconds; `prefix('€')` and `suffix(' pcs')` are shown around each of its
numbers, with no space added. Metric names are global across the panel.

To put metrics on a page, refer to them by name:

```php
Block::grid([
    Block::metric('stock_value'),
    Block::metric('new_products'),
    Block::metric('products_by_status'),
], columns: 3),
```

To make a metric count what a table on the same page shows, pass the table's `id`. Filter or search the
list, and the cards follow:

```php
return [
    Block::grid([
        Block::metric('stock_value', table: 'products'),
        Block::metric('products_by_status', table: 'products'),
    ]),
    Block::table('products', id: 'products'),
];
```
