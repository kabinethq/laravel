# Infolist

## Introduction

An infolist is a resource's view page: one record, read and not edited. It is a list of entries, each
showing one value of the record: text, a number, a badge, a yes or no, a file, an image, or a repeater's
rows.

The infolist is optional. Without one, a resource has no view page and a record opens straight in its form.
With one, opening a record shows the view page first, and the form is for editing.

An infolist shows nothing new. Every entry shows a value that a field of the resource's form or a column of
its table already shows, and it inherits who may see it from them. See
[How it relates to the form and table](#how-it-relates-to-the-form-and-table).

## Defining an infolist

Return the entries from the resource's `infolist()`:

```php
use App\Enums\ProductStatus;
use Kabinet\Infolist\{BadgeEntry, BooleanEntry, FileEntry, ImageEntry, Infolist, NumberEntry, TextEntry};

public function infolist(): Infolist
{
    return Infolist::make([
        TextEntry::make('sku')->label('SKU'),
        TextEntry::make('name')->label('Name'),
        TextEntry::make('category.name')->label('Category'),
        NumberEntry::make('price')->label('Price'),
        BadgeEntry::make('status')->options(ProductStatus::class)->label('Status'),
        BooleanEntry::make('active')->label('Active'),
        ImageEntry::make('photo')->label('Photo'),
        FileEntry::make('spec_sheet')->label('Spec sheet'),
    ]);
}
```

`Infolist::make()` takes the entries in display order. The view page lists them one after another; the
infolist has no sections or columns of its own. To put other blocks around it, see [Layout](#layout).

## Entries

Every entry is made with `make($key)`. The key is a model attribute, or a related record's attribute with a
dot (`category.name`, see [Relation entries](#relation-entries)). These methods work on every entry type
except where a section below says otherwise:

| Method | Effect |
| --- | --- |
| `label(string $label)` | the entry's label |
| `copyable()` | a button next to the value copies it as shown |
| `visible(Closure $visible)` | an extra check on who sees it, on top of the field and column it shows |
| `display(Closure $display)` | the server's text for the value; see [Display](./resources#display) |
| `computed(Closure $value)` | a value worked out per record; see [Computed entries](#computed-entries) |
| `url(Closure $url, bool $newTab = true)` | the value as a link: `fn (Model $record) => ?string`, an `http(s)`, `mailto:`, `tel:`, `viber:` or same-site (`/…`) address, `null` for none; in a new tab unless `newTab: false` |
| `links(Closure $links)` | links after the value, each with its label: `fn (Model $record) => [['label' => 'Viber', 'url' => 'viber://chat?number=…'], …]`, addresses as `url` takes, `[]` for none; opened as `url`'s `newTab` says |
| `link(string\|false\|null $resource, ?Closure $record, ?string $opens)` | which record the value links to, or `false` for none; a related record's text links to it by itself; see [Links to records](./tables#links-to-records) |
| `component(string $name, array $props = [])` | renders the entry with your own frontend component; see [Your own component](./resources#your-own-component) |

::: tip
Without `label()` an entry is labelled from its key: `category.name` becomes "Category name".
:::

### TextEntry

Text. It has no methods of its own. A related record's (`client.email`) links to that record, as a
[column's](./tables#links-to-records) does.

```php
TextEntry::make('description')->label('Description'),
```

### HtmlEntry

Formatted text from HTML, such as a [`RichEditor`](fields.md#richeditor)'s. The server sends only that
editor's markup, whatever is in the column, and the panel shows it in its own shadow root: the page's styles
don't change it and it can't change the page. It takes the theme's colours through its custom properties.

```php
HtmlEntry::make('about')->label('About'),
```

### NumberEntry

A number. It has no methods of its own; format it with `display` or a component.

```php
NumberEntry::make('price')->label('Price')->component('acme/Money', ['currency' => 'EUR']),
NumberEntry::make('quantity')->label('Quantity')
    ->display(fn (int $quantity) => $quantity === 0 ? 'Out of stock' : "{$quantity} in stock"),
```

### DateEntry

A day, or with `time()` a moment shown in the user's time zone, as [`DateColumn`](./tables#datecolumn);
`timezone(string $zone)` shows it in that zone.

```php
DateEntry::make('placed_on')->label('Placed on'),
DateEntry::make('shipped_at')->label('Shipped at')->time(),
```

### BadgeEntry

One of fixed options, shown by its label.

```php
BadgeEntry::make('status')->options(ProductStatus::class)->label('Status'),
```

| Method | Effect |
| --- | --- |
| `options(array\|string $options)` | `value => label` pairs, a list of option arrays, or a backed enum class that implements `Kabinet\HasLabel` |

The record carries the stored value; the frontend shows its label.

### BooleanEntry

Yes or no. It has no methods of its own.

```php
BooleanEntry::make('active')->label('Active'),
```

### FileEntry

A link to the record's file, shown by the file's name.

```php
FileEntry::make('spec_sheet')->label('Spec sheet'),
```

The column stores a path; the record's value is the file's base name. The frontend downloads the file from
`GET {prefix}/resources/{resource}/records/{id}/files/{key}`. Use it with a `FileUpload` field of the same
key.

A file entry can't take `display`, `computed` or `component`: each throws. The frontend needs the built-in
component to build the file's link.

### ImageEntry

The record's image, shown from the same file endpoint as `FileEntry`. It has the same limits.

```php
ImageEntry::make('photo')->label('Photo'),
```

Use it with an `ImageUpload` field of the same key.

### TableEntry

A [Repeater](./resources#repeater)'s rows as a small table, one column per row entry.

```php
use Kabinet\Infolist\TableEntry;

TableEntry::make('lines')->label('Lines')->entries([
    TextEntry::make('product')->label('Product'),
    NumberEntry::make('quantity')->label('Quantity'),
    NumberEntry::make('price')->label('Price'),
]),
```

| Method | Effect |
| --- | --- |
| `entries(array $entries)` | the row's columns, by the row's keys |

A row entry is a `TextEntry`, `NumberEntry`, `DateEntry`, `BadgeEntry` or `BooleanEntry`; any other type throws when the
entry is built. A `TableEntry` without `entries` fails the panel's boot.

Its value is the rows, each with the row entries' keys only, and `[]` when the column is empty. A row
entry shows the row's plain value: give it a `label` and, for a badge, `options`.

### Relation entries

A dotted key shows an attribute of a belongs-to related record, as a [relation column](./tables#relation-columns)
does: `category.name` shows the related category's `name`.

```php
TextEntry::make('supplier.name')->label('Supplier'),
```

The related record is read through the related model's policy `scope`. When the user may not see it, or
there is none, the value is `null`.

### Computed entries

A computed entry has no database column: its value is worked out per record.

```php
NumberEntry::make('orders')->label('Orders')
    ->computed(fn (Customer $customer) => $customer->orders()->count()),
```

Like any entry, it needs a column or field of the same key. For a computed value that is a
[computed column](./resources#computed-columns) of the same key, and that column decides who sees the entry.

## Layout

A resource's view page is a page of blocks, like any page; see [Pages and layout](./pages). By default it
holds only the infolist:

```php
['view' => [Block::infolist(self::NAME)]]
```

To add more, override `pages()` and replace `view`. A common case is the record's related records below its
entries, and record actions above them:

```php
use Kabinet\Block;

public function pages(): array
{
    $orders = Block::tabs([
        Block::tab('Orders', [Block::relation('orders', OrderResource::NAME, formMode: 'drawer')]),
    ]);

    return [
        ...parent::pages(),
        'view' => [Block::actions(self::NAME, ['send_invoice']), Block::infolist(self::NAME), $orders],
        'edit' => [Block::form(self::NAME), $orders],
    ];
}
```

| Block | On the view page |
| --- | --- |
| `Block::infolist($resource)` | the record's entries |
| `Block::actions($resource, $names)` | record actions of this record; a header or a footer by where it sits |
| `Block::table($resource, recordFilter: …)` | another resource's records narrowed to this one |
| `Block::relation($relation, $resource)` | the record's to-many relation; many-to-many with Attach and Detach |
| `Block::section`, `Block::grid`, `Block::tabs` | layout around them |

An `infolist` block belongs only on a resource's own view page, and only for a resource that has an
infolist. Anywhere else, the panel fails at boot. The same goes for `recordFilter`, which belongs only on
view and edit pages.

A related table is titled with its resource's label, unless a section around it says what it is. Give it your own
title with `heading: 'Sign-ins'`, or none with `heading: false` (in a tab, say).

## How it relates to the form and table

| | Form | Table | Infolist |
| --- | --- | --- | --- |
| Shows | one record, for editing | many records | one record, read only |
| Built from | fields | columns | entries |
| Values read from | `GET …/records/{id}` | `GET …/records` | `GET …/records/{id}/view` |
| Computed values | no | yes | yes |
| `display` text | no | yes | yes |

Each entry must show what the resource already shows. An entry's sources are:

- a form field with the same key;
- a table column with the same key;
- for a dotted key such as `customer.name`, a `RelationshipSelect` field on the `customer` relationship
  (such as `customer_id`).

An entry with no source fails the panel's boot. This keeps one place for each visibility rule.

An entry is visible to a user only when they see every one of its sources and pass the entry's own
`visible`. A field or column hidden with `visible()` hides the entry too, so the view page can't show what the
form or the table hides. You rarely need `visible()` on an entry itself.

A row entry of a `TableEntry` follows the repeater field: when that field is hidden, the whole table entry is.

## The view request

The frontend reads the view page with `GET {prefix}/resources/{resource}/records/{id}/view`:

```json
{
  "id": "7",
  "title": "Desk",
  "values": { "sku": "DSK-1", "name": "Desk", "category.name": "Furniture", "photo": "desk.jpg" },
  "display": { "quantity": "Out of stock" },
  "can": { "update": true, "delete": true },
  "version": "…"
}
```

`values` hold the entries the user sees, keyed by entry key. `display` is there when an entry has display
text. `title` is the record's [`SEARCH_TITLE`](./tables#global-search) column, when the user sees it.

| Case | Response |
| --- | --- |
| The resource has no infolist | `404` |
| The record is outside the user's `scope`, or doesn't exist | `404` |
| The record is in the trash | the record, with `trashed: true` and `can` for `restore` and `force_delete` |

The resource schema carries the entries the user may see as `infolist`, and has no `infolist` key for a
resource without one.
