# Fields

## Introduction

A field is one input of a form. It reads a model column, sends the frontend what to render, and checks what
comes back. Fields live in two places:

- a resource's `form()`, where each field edits a column of the model (see [Resources](./resources#form));
- an action's form, where you add them one by one with `field()` and get their values in the handler (see
  [Actions](./actions#action-forms)).

Every field is built with `make()` and the key it edits, then configured with chained methods:

```php
use Kabinet\Form\{DatePicker, Form, NumberInput, Select, TextInput, Toggle};

public function form(): Form
{
    return Form::make([
        TextInput::make('name')->label('Name')->required()->maxLength(255),
        NumberInput::make('price')->label('Price')->required()->min(0)->default(0),
        Select::make('status')->label('Status')->options(ProductStatus::class)->required(),
        Toggle::make('active')->label('Active'),
        DatePicker::make('available_on')->label('Available on'),
    ]);
}
```

All field classes are in the `Kabinet\Form` namespace. The order of the list is the order on screen.

### A key inside a JSON column

A field or column may edit one key of a JSON column: `TextInput::make('options->sip')`. The model casts the
column (`'options' => 'array'`); Eloquent writes only that key and keeps the rest. Columns sort and search by it
as by any column. Deeper keys chain: `options->phone->ext`. A key may hold a `/` (`images->47->image/jpeg`), not a dot.

A file field works there too: the key holds the file's path, and a replaced or removed file is deleted as usual.

A key in JSON may hold null, so an empty field stores null there. `NumberInput` shows a number stored as text
(`"1"`) as the number, and saves it back as one.

### A column of a related record

A field may edit a column of the record's has-one or morph-one related record: `TextInput::make('info.surname')`.
The form reads it from the related record and writes it there after saving the record; a record without one
gets it made, tied to the record (`withDefault()` works too). Fields of one relation go in one save.

```php
public function info(): MorphOne
{
    return $this->morphOne(ClientInfo::class, 'client')->withDefault();
}

Form::make([
    TextInput::make('info.surname')->label('Surname')->required(),
    TextInput::make('info.name')->label('Name'),
    TextInput::make('email')->label('Email'),
])
```

The relation must be a has-one or morph-one of the model, one level deep, or the panel fails to boot. The field's
rules are the form's; `unique()` doesn't look into the related table.

## Shared options

Every field has these methods.

| Method | What it does |
| --- | --- |
| `make(string $key)` | Creates the field for the column (or the action value) `$key`. |
| `label(string $label)` | The text shown next to the field and used in its error messages. |
| `helperText(string $text)` | A hint shown under the field, such as a file's format. Keep it out of the label. |
| `hint(string $title, Closure $html)` | A "?" by the field that opens `title` with the HTML `fn () => string` gives, such as a template your managers edit. Worked out each time the form is sent; shown as a document of its own that runs no script. |
| `fullWidth()` | Takes the form's whole width, not the column the other fields share: a rich text editor. |
| `tab(string $label)` | Shows the field on the form's tab `$label`. See [Tabs](#tabs). |
| `virtual()` | Never saved: a field that only steers others through `dependsOn` or `visibleWhen`. See [Fields that aren't saved](#fields-that-aren-t-saved). |
| `required()` | The value must be present and not blank. See [Validation](#validation). |
| `rule(Closure\|Rule $rule)` | A check of your own, after the built-in ones. Checked on the server only. See [Your own rules](#your-own-rules). |
| `unique(?string $model = null, array $where = [])` | No other row may hold this value; with `$where`, among rows sharing those fields' values. Checked on the server only. See [Unique](#unique). |
| `readonly(Closure $readonly)` | Users for whom the closure returns `true` see the field but can't change it. See [Read-only fields](#read-only-fields). |
| `createOnly()` | Writable on create, read-only once the record is saved. See [Read-only fields](#read-only-fields). |
| `visible(Closure $visible)` | Users for whom the closure returns `false` don't get the field at all. See [Showing fields conditionally](#showing-fields-conditionally). |
| `visibleWhen(array $expr)` | Shows the field only while an expression over the form's values holds. See [Showing fields conditionally](#showing-fields-conditionally). |
| `whenHidden(Closure $value)` | What a save writes while `visibleWhen` hides the field; without it, what it holds stays. |
| `default(mixed $value)` | The create form's starting value. See [Defaults](#defaults). |
| `dependsOn(array $keys)` | The fields whose values narrow this field's options, by key or as key => related column. See [RelationshipSelect](#relationshipselect). |
| `sync(array $on, Closure $rule)` | A state only the server can work out: `readonly`, `required`, `value`. Record forms only. See [Resources](./resources#form). |
| `component(string $name, array $props = [])` | Renders the field with your own frontend component. File fields throw. See [Resources](./resources#your-own-component). |

Without `label()` a field is labelled from its key: `unit_price` becomes "Unit price". Set a label for anything
people should read differently, such as "SKU".

### Tabs

A long form splits into tabs with one Save. `Tab::make` puts its fields on one tab; fields outside any tab show
above the tabs. Tabs come in the order their first field does.

```php
use Kabinet\Form\Tab;

Form::make([
    TextInput::make('title')->required(),
    ...Tab::make('Main', [RelationshipSelect::make('category_id')->relationship('category', 'name'), DatePicker::make('published_on')]),
    ...Tab::make('Text', [RichEditor::make('body')->fullWidth()]),
]),
```

A save that fails opens the first tab with an error, unless the open one has one too, and marks every tab that has
one. `->tab('Main')` on a field does the same as `Tab::make` for one field. Action forms take tabs too.

### Fields that aren't saved

`virtual()` keeps a field out of every save: it steers other fields and nothing more. Its value comes from
`value()`; what the user picks still goes through the field's own rules, and `dependsOn` and `visibleWhen` read it.

```php
Select::make('info_block_type')->options(InfoBlockType::class)
    ->virtual()->value(fn (Content $content) => $content->infoBlock?->type_id),
RelationshipSelect::make('info_block_id')->relationship('infoBlock', 'name')->dependsOn(['info_block_type' => 'type_id']),
```

## TextInput

Text: one line, or several with `multiline()`. The value must be a JSON string.

```php
TextInput::make('sku')->label('SKU')->required()->maxLength(32)->unique(),
TextInput::make('notes')->label('Notes')->multiline(),
```

| Method | What it does |
| --- | --- |
| `minLength(int $min)` | At least `$min` characters, counted as multibyte characters. Also requires a string. |
| `maxLength(int $max)` | At most `$max` characters, counted as multibyte characters. Also requires a string. |
| `multiline(int $rows = 4)` | A textarea of `$rows` lines; the text keeps its line breaks. |
| `showCount()` | Shows how many characters the value has, of how many with `maxLength()`. `MarkdownEditor` and `RichEditor` have it too; a rich editor counts its text, markup left out. |

## MarkdownEditor

Text written in Markdown. The value is the Markdown source; nothing is converted on the server.
`MarkdownEditor` extends `TextInput`, so it has `maxLength()` too.

```php
MarkdownEditor::make('description')->label('Description')->maxLength(5000),
```

## RichEditor

Formatted text, edited in a toolbar editor: bold, italic, underline, strikethrough, two heading levels, lists,
quotes, code, links and tables. The value is HTML. The server keeps only that markup, BASIC: `p`, `br`, `strong`,
`em`, `u`, `s`, `code`, `pre`, `blockquote`, `h2`, `h3`, `ul`, `ol`, `li`, `hr`, `a` with `href`, and `table`,
`caption`, `colgroup`, `col`, `thead`, `tbody`, `tfoot`, `tr`, `th`, `td` (`colspan` and `rowspan` on cells, `span`
on columns). It removes the rest, both when a record is saved and when it is sent. So a script, an event handler or
a `javascript:` link never reaches the browser, whatever path wrote the column. A URL (`href`, `src`, `cite`) keeps
`http`, `https`, `mailto` or a relative one. A removed element's content stays, except for what runs (`script`,
`style`) and unknown elements. `RichEditor` extends `TextInput`, so it has `maxLength()` too.

```php
RichEditor::make('about')->label('About'),
```

A field takes one of three ways to change that:

| Method | Keeps |
| --- | --- |
| `allow(['div', 'span'], ['class', 'style'])` | BASIC, these elements too, and these attributes on every element kept |
| `disallow(['img'], ['style'])` | WIDE, the safe HTML of pasted documents (`div`, `span`, `img`, `font`, `h1`–`h6`, …, with `class`, `style`, `src`, …), less these |
| `raw()` | everything: no cleaning |

Combining two of them on one field fails the boot. Nothing that runs or loads something can be allowed: `script`,
`style`, `iframe`, `object`, `embed`, `form`, `input`, `textarea`, `button`, `link`, `meta`, `base`, an `on…`
attribute, `srcdoc`, `formaction` or `xlink:href` fail the boot, naming the field. Names are case-insensitive.

A field with none of them keeps the panel's default: BASIC, or what [`kabinet.rich_text`](./#rich-text) sets.

The schema tells the editor what the server keeps: `props.markup` (the elements and attributes) when it isn't BASIC,
or `props.raw`. An `HtmlEntry` with the field's key cleans and describes its HTML as the field does, so the view page
shows what the form keeps; without such a field it takes the panel's default. It cleans a `computed()` value or a
related title as well.

### Pictures

`attachments()` lets the editor take pictures: pasted, dropped or picked, each is uploaded at once to a disk and the
text holds its URL. The disk must serve its files (Laravel: a disk with a `url`, such as `public`).

```php
RichEditor::make('text')
    ->component('kabinet/TinyMce', ['license_key' => 'gpl'])
    ->attachments('public', 'articles', maxSize: 5 * 1024 * 1024),
```

- A picture is checked as an [ImageUpload](./files)'s: PNG, JPEG, GIF, WebP or AVIF by its bytes, 10 MB by default.
- It is kept as `<directory>/<generated name>.<ext>`, so its URL is safe as it is.
- The markup keeps `img` with `src`, `alt`, `width` and `height`, whatever else the field allows.
- A picture taken out of the text, or put into a form that is never saved, stays on the disk.
- Who may create may put pictures into a new record's text; who may update, into a record's.

The TinyMCE editor (`@kabinet/tinymce` 0.1.3) shows the picture button then; the built-in editor doesn't take pictures yet.

`raw()` turns the sanitizer off: the HTML is stored and sent exactly as given. Use it only for content written by
people you trust. The panel's own display still drops what can run, but anything else that reads the column (your
site, an export, an email) gets the HTML as stored.

## CodeEditor

Source code or other plain text, kept exactly as typed and shown in a monospace font. `language()` names
what the code is written in, as a hint for highlighting.

```php
CodeEditor::make('integration')->label('Integration settings')->language('json'),
```

`json()` edits a whole JSON column (cast to `array`) as JSON text: the editor shows the value formatted, what is
typed must be valid JSON, and it is stored decoded. An empty editor stores null.

```php
CodeEditor::make('options')->label('Options')->json(),
```

## NumberInput

A number. Which numbers it takes depends on the model's cast for the column: an integer column takes only
JSON integers (`10`, not `10.0` or `"10"`); any other column takes integers and decimals. In an action form
there is no column, so the field takes integers only.

```php
NumberInput::make('quantity')->label('Quantity')->required()->min(0),
```

| Method | What it does |
| --- | --- |
| `min(int\|float $min)` | The value must be at least `$min`. Also requires a number. |
| `max(int\|float $max)` | The value must be at most `$max`. Also requires a number. |

There is no `max()`.

## DatePicker

A day without a time, such as a due date or a birthday. The value is `YYYY-MM-DD` on the wire and in the
column, and no time zone ever shifts it. Any column the database reads as a date works: a `date` cast, a
`datetime` cast, a plain string.

```php
DatePicker::make('placed_on')->label('Placed on'),
```

The value must be a real calendar date written exactly as `YYYY-MM-DD`: `2026-02-30` and `07.12.2026` are
refused. In an [import](./actions), a cell may also be a spreadsheet date or text such as `07.12.2026`.

### Limits

The picker offers only the days a field takes, and a save refuses any other:

```php
DatePicker::make('call_back_on')
    ->minDate('today')         // not in the past
    ->maxDate('deadline')      // not after the task's deadline, another field of this form
    ->disabledWeekdays([0]),   // never on a Sunday
```

| Method | What it does |
| --- | --- |
| `minDate(string $date)` | The first day it takes. |
| `maxDate(string $date)` | The last day it takes. |
| `disabledWeekdays(array $days)` | Days of the week it never takes: `0` is Sunday to `6` Saturday, as JavaScript's `getDay`. |

`$date` is a day (`'2026-12-31'`), `'today'`, or the key of another field of the same form: its value is the
limit, and while it is empty there is none. That field may be a `DatePicker` or a `DateTimePicker`; a field the
form doesn't have fails at boot. "Today" and a moment's day are the user's, as the picker shows them: in the
panel's [`kabinet.timezone`](./#time-zone), or the field's own `timezone()` on a `DateTimePicker`. Without one each
user sees their own zone, which the server doesn't know, so it lets through any day that is today somewhere on
Earth: set a zone for an exact check.

The messages are `The :attribute field must be a date after or equal to :date.`, `…before or equal to :date.` and
`The :attribute field must be on another day of the week.`, translated as every other.

## DateTimePicker

A moment, such as when an order shipped. The frontend shows and takes it in the user's time zone; on the wire
it is ISO 8601 in UTC (`2026-12-07T08:15:30Z`), and in the column it is the wall time in the app's time zone
(`app.timezone`), as Eloquent writes any date.

```php
DateTimePicker::make('shipped_at')->label('Shipped at'),
```

The value must end in `Z`; any fraction of a second is accepted and dropped when the value is shown again.

`timezone('Europe/Kyiv')` shows and takes the moment in that zone for every user, such as a store's opening
hours. It wins over the panel's [`kabinet.timezone`](./#time-zone); the value on the wire stays in UTC.

`minDate`, `maxDate` and `disabledWeekdays` work as on a [`DatePicker`](#limits): they bound the moment's day in
the field's zone, not its time.

## Toggle

An on/off switch. The value must be a JSON boolean: `1`, `"1"` and `"true"` are refused.

```php
Toggle::make('active')->label('Active'),
```

`required()` on a toggle only means the value must be sent: `false` passes.

## Select

One of a fixed list of options.

```php
Select::make('status')->label('Status')->options(ProductStatus::class)->required(),
Select::make('size')->label('Size')->options(['s' => 'Small', 'm' => 'Medium', 'l' => 'Large']),
```

| Method | What it does |
| --- | --- |
| `options(array\|string\|Closure $options)` | The choices: a backed enum class, a `value => label` array, or a list of `['value' => …, 'label' => …]` options. A closure returns any of these and is called on each request that needs the options, for options from the database: `fn () => Gift::query()->pluck('name', 'id')->all()`. |
| `keepCurrent()` | A saved record's value stays valid though it is no longer an option, such as a gift since deleted: the record saves with it unchanged, and the form shows the value as it is. |

An enum must be a backed enum that implements `Kabinet\HasLabel`. Its `label()` is what people read; its
value is what the client sends and the column stores:

```php
use Kabinet\HasLabel;

enum ProductStatus: string implements HasLabel
{
    case Draft = 'draft';
    case Published = 'published';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Published => 'Published',
        };
    }
}
```

The server accepts only a listed value. Values are compared as text, so `7` matches the option `"7"`, but the
value must still be a JSON string or integer.

An option in the list form may carry `depends`: it applies only while the named parent fields hold one of the
given values. Every parent it names must be in the field's `dependsOn()`, or the panel throws at boot. A
blank parent allows none of these options. See [Resources](./resources#form) for an example.

## CheckboxList

Several of a fixed list of options, each with its own checkbox. The value is a JSON list of the ticked values,
such as `["orders.view", "pages.reports"]`, so store it in a JSON column with an `array` cast.

```php
CheckboxList::make('channels')->label('Channels')->options(['email' => 'Email', 'sms' => 'SMS']),
CheckboxList::make('permissions')->options([
    ['value' => 'orders.view', 'label' => 'View', 'group' => 'Orders'],
    ['value' => 'orders.update', 'label' => 'Update', 'group' => 'Orders'],
]),
CheckboxList::make('tags')->options(fn () => Tag::query()->orderBy('name')->pluck('name', 'id')->all()),
```

| Method | What it does |
| --- | --- |
| `options(array\|string\|Closure $options)` | The choices, as for `Select`. An option may carry a `group`, the heading it sits under; a group's own checkbox ticks or clears all of it. A closure is called on each request, for options from the database. |

The server accepts only a list of listed values, each once. A stored `null` shows as none ticked.

The value needn't be a column: a model mutator works too, and a create doesn't require it. The field reads such a
value with `value()`, which takes the record:

```php
CheckboxList::make('tag_ids')->value(fn (Client $client) => $client->tags()->pluck('id')->map(fn ($id) => (string) $id)->all()),
```

`value()` works on any field and only reads: a save still hands the value to the model under the field's key. The
model's `kabinetValues()` method, which returns such values by key, works too; they stay out of the model's own JSON.

```php
public function kabinetValues(): array
{
    return ['tag_ids' => $this->tags()->pluck('id')->map(fn ($id) => (string) $id)->all()];
}
```

## KeyValueInput

Pairs of a key and its text, such as replacements. The value is a JSON object of strings, such as
`{"{name}": "Ann"}`, so store it in a JSON column with an `array` cast, or under a key inside one.

```php
KeyValueInput::make('options->replacements')->label('Replacements')->labels('Find', 'Replace with'),
```

| Method | What it does |
| --- | --- |
| `labels(string $key, string $value)` | The columns' headings, when not "Key" and "Value". |

The server accepts only an object whose keys aren't blank and whose values are text or numbers; a number is stored
as text and `null` as an empty string. A stored `null` shows as no pairs. A row with a blank key isn't sent, and of
two rows with one key the last one wins.

## ColorInput

A colour, picked with the browser's own picker. The value is `#rrggbb` in lower case, such as `#1a2b3c`.

```php
ColorInput::make('color')->label('Colour')->default('#3366cc'),
```

The server accepts only `#` and six hex digits; a stored upper-case colour shows in lower case. The picker can't
show "no colour": an empty field shows black until one is picked.

## Password

A new password. The server never sends the stored one: the field's value is always `null`, and the input starts
blank.

```php
Password::make('password')->label('Password'),
```

A password must be at least 8 characters. `null` or a blank one keeps the current password, so the model has to
ignore them and hash what it gets:

```php
public function setPasswordAttribute(?string $password): void
{
    if ($password !== null && $password !== '') {
        $this->attributes['password'] = Hash::make($password);
    }
}
```

A create still requires it when the column is `NOT NULL`.

It suits any secret the app stores but never shows, such as another service's token, kept encrypted by a cast.
`minLength()` changes the 8 (`0` takes any length), and `multiline()` edits it in a textarea that keeps line
breaks, for a PEM key. A textarea can't mask what is typed.

```php
Password::make('options->token')->minLength(0),
Password::make('options->signing_key')->multiline(),
```

## RelationshipSelect

A foreign key, picked from the related records. Options are searched on the server, at most 50 per
search, ordered by the title column.

```php
RelationshipSelect::make('category_id')->relationship('category', 'name')->label('Category')->required(),
RelationshipSelect::make('supplier_id')->relationship('supplier', 'name')->label('Supplier')
    ->dependsOn(['category_id']),
```

| Method | What it does |
| --- | --- |
| `relationship(string $relationship, string $title)` | The model's belongs-to relation, and the related column people know a record by. |
| `multiple()` | Picks several records of a many-to-many relation instead (see below). |

| `scope(Closure $scope)` | Narrows the options, and what a save accepts, further: `fn (User $user, Builder $query) => …`. Call it after `relationship()`. |

When a resource shows the related model, the user can only pick, and only save, a record that the related
model's policy `scope` lets them see. A model no resource shows (a post's author, a comment's file) has no list
of its own to keep to: its records are seen through the record they hang off, with no policy scope, so it needs
no policy. `scope()` narrows them, either way:

```php
RelationshipSelect::make('client_id')->relationship('client', 'email')->label('Client')
    ->scope(fn (User $user, Builder $query) => $query->where('active', true)),
```

With `dependsOn()`, each parent narrows the options by a column of the related table with the parent's
name: `dependsOn(['category_id'])` keeps suppliers whose `category_id` equals the chosen category. When the
column has another name, map the form key to it: `dependsOn(['to_type_id' => 'type_id'])` keeps items whose
`type_id` equals the form's `to_type_id`. Lists and maps mix (`['region_id', 'to_type_id' => 'type_id']`). A
parent with no value narrows nothing.

```php
RelationshipSelect::make('to_item_id')->relationship('toItem', 'code')->label('To')
    ->dependsOn(['to_type_id' => 'type_id']),
```

The value travels as a string, whatever the column type (see the protocol's rule on keys).

### Several records: `multiple()`

With `multiple()` the field edits a many-to-many relation (`BelongsToMany`, or a `MorphToMany`): its value is the keys of the linked
records, as a list of strings. It is no column: saving links the records picked and unlinks the rest, after the
record itself is saved, so it works in a create form too.

```php
RelationshipSelect::make('products')->relationship('products', 'name')->label('Products')->multiple(),
```

The form shows, and a save unlinks, only records the related model's policy `scope` lets the user see: a link to
a record they can't see stays. A save without the field leaves the links as they are. The panel checks at boot
that the relation is many-to-many.

::: warning
`RelationshipSelect` needs a resource form. It doesn't work in an action form: submitting such a form
throws.
:::

## MorphToSelect

A morph-to relation (`morphTo`): a record of one of several resources. The user picks the type, then a record of
it, searched on the server as in a `RelationshipSelect`.

```php
MorphToSelect::make('referrer')->label('Referred by')
    ->types([CustomerResource::class => 'name', SupplierResource::class => 'name']),
```

| Method | What it does |
| --- | --- |
| `types(array $types)` | The resources whose records it may name, each with the column people know a record by. |

The value is `{ type, key }`: the resource's name and the record's key, or `null`. It is stored in the model's
`{key}_type` and `{key}_id` columns, as `$table->nullableMorphs('referrer')` makes them; the type column holds the
model's morph class, so a morph map works. When the types' keys differ (integers and UUIDs), make the id column a
string. Each type's records are the ones its resource lists for the user: a record they can't see is invalid.

To show the record in the table or on the view page, give a column or an entry the same types: it shows the
record's title, or nothing when the user can't see it. It can't be sorted or searched.

```php
TextColumn::make('referrer')->label('Referred by')->morph(self::REFERRERS),
TextEntry::make('referrer')->label('Referred by')->morph(self::REFERRERS),
```

## Repeater

A list of rows stored in one JSON column. Each row is edited by the repeater's own fields.

```php
Repeater::make('contacts')->label('Contacts')->fields([
    TextInput::make('name')->label('Name')->required()->maxLength(100),
    TextInput::make('phone')->label('Phone'),
    Toggle::make('primary')->label('Primary'),
])->minItems(1)->maxItems(5),
```

| Method | What it does |
| --- | --- |
| `fields(array $fields)` | The fields of one row. Required. |
| `minItems(int $min)` | At least `$min` rows. |
| `maxItems(int $max)` | At most `$max` rows. |
| `inline()` | A row's fields on one line, their labels once above the rows; stacked again on a phone. |

A row field must be a `TextInput`, `MarkdownEditor`, `RichEditor` (without `attachments()`; its markup is cleaned
as anywhere else), `NumberInput`, `DatePicker`, `DateTimePicker`, `Select`
or `Toggle`, with none of `visible`, `readonly`, `unique`, `sync`, `default`, `dependsOn` or `visibleWhen`.
Anything else throws at boot. A date in a row keeps the protocol's format in the JSON: a day as `YYYY-MM-DD`,
a moment in UTC.
The column, the stored shape and the error keys (`contacts.1.name`) are described in
[Resources](./resources#repeater).

## FileUpload

A record's file. The browser uploads the file first, on its own request, then the save names that upload.
The column keeps the file's path on the panel's disk; the client sees only the file name. Saving `null`
removes the file, and a replaced file is deleted once the save commits.

```php
FileUpload::make('spec_sheet')->label('Spec sheet')->accept(['.pdf', '.txt'])->maxSize(512 * 1024),
```

| Method | What it does |
| --- | --- |
| `accept(array $extensions)` | The extensions it takes, such as `['.pdf']`, compared without case. |
| `maxSize(int $bytes)` | The largest file, in bytes. `FileUpload::MAX_SIZE` (10 MB) by default. |
| `disk(string\|Closure $disk)`, `directory(string $directory)` | Where its files are kept: the disk (the panel's by default) and the folder on it. See [Files](./files#storage). |
| `fromMedia()` | Also takes a file already on its disk, picked in the panel's file picker (a plugin's media library). See [Files](./files#picking-a-file-already-on-the-disk). |

`accept()` is required: a `FileUpload` without it fails `validate()` when the app boots.

Files are served as downloads. Only `.txt` and `.pdf` get their own content type; everything else is
`application/octet-stream`. See [Files](./files) for storage, the upload flow and serving.

## ImageUpload

A `FileUpload` for an image: PNG, JPEG, GIF, WebP or AVIF. It accepts `.png`, `.jpg`, `.jpeg`, `.gif`, `.webp`
and `.avif` out of the box, and also checks the file's first bytes, so a renamed file that isn't one of these images
is refused. Images are served inline, with the type their bytes show.

```php
ImageUpload::make('photo')->label('Photo')->maxSize(1024 * 1024),
```

It has the same `accept()`, `maxSize()`, `disk()` and `directory()` as `FileUpload`, with the same 10 MB default.
Calling `accept()` replaces the extension list, and the bytes must then be of a type it names: `accept(['.jpg'])`
refuses a WebP renamed to `.jpg`. `dimensions(maxWidth: 200, maxHeight: 200, ratio: 1)` limits its size and shape,
`dimensions(width: 1890, height: 800)` asks for exactly one size. See [Files](./files).

## FileInput

A file for an action's form. The file is uploaded on its own first, and the handler, run at once or queued,
gets its path on the panel's disk. Any action may have one. Don't use it in a resource form; use `FileUpload`
there.

```php
Action::standalone('import', function ($user, Builder $products, array $values) {
    // $values['file'] is the file's path on the panel's disk
})->field(FileInput::make('file')->label('File')->required()->accept(['.csv', '.xlsx'])),
```

| Method | What it does |
| --- | --- |
| `accept(array $extensions)` | The extensions it takes. The file picker offers only those, and the server refuses others. |
| `maxSize(int $bytes)` | The largest file, in bytes. `FileUpload::MAX_SIZE` (10 MB) by default. |

The size limit isn't sent to the frontend: only the server checks it, after the file has arrived. Without
`accept()`, any file type passes.

## Validation

Each method that the frontend sees in the schema, such as `required()`, `maxLength()` or `min()`, also adds
the same check on the server. The frontend can't skip a rule, and the server never checks less than the
schema says.

The built-in rules:

| Method | Rule | Message |
| --- | --- | --- |
| `required()` | present and not blank | The :attribute field is required. |
| `minLength($min)` | a string of at least `$min` characters | The :attribute field must be at least `$min` characters. |
| `maxLength($max)` | a string of at most `$max` characters | The :attribute field must not be greater than `$max` characters. |
| `min($min)` | a number of at least `$min` | The :attribute field must be at least `$min`. |
| `max($max)` | a number of at most `$max` | The :attribute field must not be greater than `$max`. |
| `options(…)` | one of the options | The selected :attribute is invalid. |
| `minItems($min)`, `maxItems($max)` | the number of rows | The :attribute field must have at least / not more than … items. |
| `accept(…)`, `maxSize(…)` | the file's extension and size | see [Files](./files) |
| `unique()` | no other row holds the value | The :attribute has already been taken. |
| `Form::rule(…)` | your check over several fields | your message |

`:attribute` is the field's label. A failed check is a `422` response with the message under the field's
key. Each field gets at most one message: its rules run in the order you called the methods, and the first
failure wins. The value's type (text, number, boolean) is checked after the rules.

On an update, the server checks only the fields the request sends, plus the fields that read one of them
through `dependsOn()` or `visibleWhen()`. An absent or blank value skips every rule except `required()`.

### Required

Blank means `null`, a string of only whitespace, an empty list, or a file that didn't arrive. On create a
required field must be sent. On update it is checked only when the request sends it.

A field can be required without `required()`. On create, a column that is `NOT NULL` with no database
default and no preset must come from the user, so the server requires it rather than fail the insert. A
`sync()` rule may also make a field required.

### Your own rules

`rule()` adds a check the built-in ones don't cover. The closure gets the value and returns the error message,
or `null` when the value passes:

```php
TextInput::make('slug')->label('Slug')->required()->rule(
    fn (string $slug) => preg_match('/^[a-z0-9-]+$/', $slug) ? null : 'The :attribute may hold only a-z, 0-9 and -.',
),
```

`Rules::of()` takes Laravel's own rules, as a string or an array, with Laravel's messages in the app's locale:

```php
use Kabinet\Laravel\Rules;

TextInput::make('slug')->label('Slug')->rule(Rules::of('alpha_dash|min:3')),
TextInput::make('url')->label('URL')->rule(Rules::of(['url', 'starts_with:https://'])),
```

These rules are not in the schema: the user sees them fail only on save. A blank value skips them, as it skips
every rule except `required()`.

### Checks over several fields

A field's `rule()` sees only its own value. `rule()` on the form sees them all: it gets the values the record
will hold after the save (the record's, with the checked input on top; on create, the input and the defaults)
and the record (`null` on create). It returns messages by field key, one or a list each; none means valid.

A record made under another (**+ New** in a relation list) also has that relation's keys in `values`: a
morph-many's type and id (`entity_type`, `entity_id`), a has-many's foreign key. So a rule can tell whose it is:

```php
->rule(fn (array $values, ?Slide $slide) => blank($values['url'] ?? null) && ($values['entity_type'] ?? $slide?->entity_type) === null
    ? ['url' => 'A slide of its own needs a :attribute.']
    : [])
```

```php
public function form(): Form
{
    return Form::make([
        Select::make('kind')->label('Kind')->options(Kind::class)->required(),
        TextInput::make('right_code')->label('Right code'),
    ])->rule(fn (array $values, ?Mapping $mapping) => ($values['kind'] === 'new') === (($values['right_code'] ?? null) === null)
        ? []
        : ['right_code' => 'A new code has no :attribute; any other kind needs one.']);
}
```

It runs only once every field passed its own rules and type check, so it never sees an invalid value. Several
`rule()` calls all run, in order, and their messages make one `422`, as a field's do. `:attribute` reads the
field's label. An action's form takes the same (`Action::rule()`, see [Actions](./actions)); its record is the
one a record action runs on, `null` otherwise.

### Unique

`unique()` refuses a value that another row of the model's table already holds. On update, the record being
edited doesn't count. It isn't in the schema: the user learns about it only when saving.

In an action form there is no record, so name the model whose column it is:

```php
Action::record('duplicate', function ($user, Product $product, array $values) {
    $product->replicate()->fill(['sku' => $values['sku']])->save();
})
    ->field(TextInput::make('sku')->label('SKU')->required()->maxLength(32)->unique(Product::class)),
```

In an action form, `unique()` with no model checks nothing.

`where` makes the value unique among the rows that share other fields' values, such as a code unique within its
classifier. The values are the record's as it will be after the save, so moving a record to another classifier
checks its code there:

```php
TextInput::make('code')->label('Code')->required()->unique(where: ['type_id']),
```

A field `where` names must be in the form, or the panel fails at boot. A null value matches rows where the column
is null.

::: warning Unique checks the whole table
The check reads the table directly. It ignores the policy `scope`, so it looks at every tenant's rows, and
soft-deleted rows count too. In a multi-tenant app, a user who types a value learns whether it exists in
another tenant. When values only need to be unique per tenant, enforce that with a unique index over the
tenant column and the value, and leave `unique()` off.
:::

## Showing fields conditionally

There are two kinds of conditions.

`visible()` decides per user. The closure gets the signed-in user; when it returns `false`, the field is gone
for them: not in the schema, not in the record they get, and any input for it is ignored.

```php
NumberInput::make('cost')->label('Cost')->visible(fn (User $user) => $user->role === Role::Admin),
```

`visibleWhen()` decides per form values. It takes an expression, written as nested arrays, that the browser
evaluates as the user types. It is not JavaScript: it is a small tree that the server evaluates the same way
on save.

```php
Select::make('status_reason')->label('Reason')->dependsOn(['status'])
    ->visibleWhen(['op' => 'in', 'args' => [['field' => 'status'], ['value' => ['draft', 'archived']]]]),
```

A node is one of:

| Node | Value |
| --- | --- |
| `['field' => 'status']` | the form's current value of `status`, `null` when absent |
| `['value' => …]` | a literal |
| `['op' => 'eq', 'args' => [$a, $b]]` | `true` when `$a` and `$b` are identical (no type juggling) |
| `['op' => 'in', 'args' => [$a, $list]]` | `true` when `$a` is in `$list`, compared strictly |
| `['op' => 'filled', 'args' => [$a]]` | `true` when `$a` is neither `null` nor `''` |
| `['op' => 'not', 'args' => [$a]]` | `true` when `$a` is anything but `true` |
| `['op' => 'and', 'args' => [$a, $b, …]]` | `true` when every argument is `true` |
| `['op' => 'or', 'args' => [$a, $b, …]]` | `true` when any argument is `true` |

The field shows only when the expression is exactly `true`. The panel checks the tree at boot: an unknown
`op`, a wrong number of arguments, a field that isn't in the form, or a cycle between fields throws.

While a field is hidden by its condition it takes no part in a save: it isn't validated, so a hidden `required()`
field can't block one, a value sent for it is ignored, and what it holds stays as stored. A JSON key
(`options->client_id`) gets no empty key either. `whenHidden()` says what to write instead, on every save while
it is hidden: `null` to clear a value that no longer applies. It gets the record saved, `null` on a create.

```php
Select::make('status_reason')
    ->visibleWhen(['op' => 'in', 'args' => [['field' => 'status'], ['value' => ['draft', 'archived']]]])
    ->whenHidden(fn () => null),
```

`visibleWhen()` hides a field; it is not access control. To keep a value from a user, use `visible()`.

## Read-only fields

`readonly()` takes a closure, not a boolean. The closure gets the signed-in user; when it returns `true`, the
user sees the field and its value but can't change it.

```php
NumberInput::make('price')->label('Price')->readonly(fn (User $user) => $user->role !== Role::Editor),
```

The schema marks the field `editable: false`, and the server ignores any input for it from that user, without
validating it. To make a field read-only depending on the form's values, use a `sync()` rule that returns
`['readonly' => true]` (see [Resources](./resources#form)).

`createOnly()` makes a field writable on create and read-only after, for a value chosen once, such as a short
link's slug that links already handed out depend on:

```php
TextInput::make('slug')->label('Slug')->required()->createOnly(),
```

The schema marks the field `editable: "create"`, the edit form shows it read-only, and an update ignores its input
without validating it. A table cell can't edit it: a column's `edit()` naming it fails at startup.

## Defaults

`default()` sets the field's starting value in the create form:

```php
NumberInput::make('price')->label('Price')->min(0)->default(0),
Select::make('status')->label('Status')->options(OrderStatus::class)->default(OrderStatus::Draft->value),
```

Pass the value as the client sends it: an enum's `->value`, not the case.

A closure takes the user and gives the default for them, such as what they entered last time or their email.
It is read each time the form is built for that user; `null` is no default.

```php
TextInput::make('emails')->multiline()->default(fn (User $user) => $user->last_test_emails ?? $user->email),
```

This works for an action's fields too.

The default is also what a create stores for a user who can't write the field, because `visible()` hides it
from them or `readonly()` holds for them. Their input is ignored, so without a default the column would be left
to the database. For a user who can write the field, the default is only a starting value: `required()` still
applies.
