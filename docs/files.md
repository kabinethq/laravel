# Files

## Introduction

A record can keep files: a product photo, a spec sheet. Add a `FileUpload` or `ImageUpload` field to the
resource form. The record's column keeps the file's path on the field's disk (the panel's by default); the client only ever sees the
file's name.

An action can take a file too (`FileInput`) and hand one back (`Effect::download`). Both are covered below.

## File fields

`FileUpload` takes any file whose extension you list. `ImageUpload` takes images only.

```php
use Kabinet\Form\{FileUpload, Form, ImageUpload};

public function form(): Form
{
    return Form::make([
        ImageUpload::make('photo')->label('Photo')->maxSize(1048576),
        FileUpload::make('spec_sheet')->label('Spec sheet')->accept(['.pdf', '.txt'])->maxSize(524288),
    ]);
}
```

The column is a nullable string. It holds the path, so make it long enough for your file names:

```php
Schema::table('products', function (Blueprint $table) {
    $table->string('photo')->nullable();
    $table->string('spec_sheet')->nullable();
});
```

| Method | What it does |
| --- | --- |
| `accept(['.pdf', '.txt'])` | the extensions it takes, compared without case |
| `maxSize(524288)` | the largest file, in bytes; `FileUpload::MAX_SIZE` (10 MB) by default |
| `disk('s3')` | the disk its files are kept on; the panel's (`local`) by default. See [Storage](#a-field-s-own-disk) |
| `directory('dealers/avatars')` | the folder new files go to on that disk. See [Storage](#a-field-s-own-folder) |
| `hashedName()` | keeps new files under a generated name. See [File names](#file-names) |
| `storeUrl()` | the column keeps the file's URL on its disk (`Storage::disk()->url($path)`), not its path, as older tables do. A stored URL, or a path from the site's root, under the disk's URL opens as that file; any other shows by name only, with no preview, and is never deleted |
| `keepFiles()` | its files stay on the disk when a new one replaces them or the record is deleted for good: for a file other rows name too, such as a copied record's |
| `fromMedia()` | also takes a file already on its disk, picked in the panel's file picker. See [Picking a file already on the disk](#picking-a-file-already-on-the-disk) |
| `dimensions(maxWidth: 200, maxHeight: 200, ratio: 1)` | `ImageUpload` only: the image's largest size (`minWidth`, `minHeight`: its smallest) and its width over height, or with `width` and `height` its exact size. See [Images](#images) |

The field takes the same per-user `visible()` and `readonly()` as any other field. A user who can't see the
field can't upload to it or fetch its file (404). A user who sees it read-only can't upload to it (403).

::: warning `accept()` is required
`FileUpload` takes nothing until you call `accept()`: without it every upload is refused. `ImageUpload` comes
with `.png`, `.jpg`, `.jpeg`, `.gif`, `.webp` and `.avif` already accepted.
:::

### Images

`ImageUpload` checks the file's first bytes, not just its name. It takes PNG, JPEG, GIF, WebP and AVIF; any
other file is refused with "The file must be an image.", whatever its extension says. It serves the image inline,
with the type its bytes are.

With your own `accept()` the bytes must also be of a type it names, so a field can take one type only:
`ImageUpload::make('photo')->accept(['.jpg', '.jpeg'])` refuses a WebP renamed to `.jpg`.

`dimensions()` limits the image's size, read from its header on upload:

```php
ImageUpload::make('avatar')->dimensions(maxWidth: 200, maxHeight: 200, ratio: 1),
```

Each argument is optional. `ratio` is the width over the height (`1` for a square, `16 / 9`); a pixel off
either way still fits, so 201 × 200 is square. A wider or taller image is refused with "The image must be at
most 200 pixels wide." (or high), a wrong shape with "The image must have a width to height ratio of 1.".

`minWidth` and `minHeight` set the smallest size, such as a share image's 600 × 315 at least:

```php
ImageUpload::make('og_image')->dimensions(minWidth: 600, minHeight: 315, maxWidth: 1200, maxHeight: 630),
```

A smaller image is refused with "The image must be at least 600 pixels wide." (or high).

For one size only, name it: `dimensions(width: 1890, height: 800)`. Any other is refused with "The image must be
1890 × 800 pixels.".

### Showing files on the view page

The infolist has `FileEntry`, a link to the file by its name, and `ImageEntry`, which shows the image:

```php
use Kabinet\Infolist\{FileEntry, ImageEntry, Infolist};

public function infolist(): Infolist
{
    return Infolist::make([
        ImageEntry::make('photo')->label('Photo'),
        FileEntry::make('spec_sheet')->label('Spec sheet'),
    ]);
}
```

The entry loads the file from the form's file field with the same key, so the form needs that field.
`display()`, `computed()` and `component()` throw on a file entry.

### Picking a file already on the disk

With `fromMedia()` the field gets a "From the library" button next to "Choose file", shown when a plugin brings
the panel a file picker (such as a media library). The column then keeps the picked file's path, and the file is
shared: the field never deletes it, as with `keepFiles()`.

```php
ImageUpload::make('picture')->disk('public')->directory('news')->fromMedia(),
```

The save sends the picked file's URL (`{ "url": "…" }`). The server takes it only if the URL is under the field's
disk URL (so the field's disk must serve files, such as `public`), the file is there, no part of its path is `..`,
and its extension is one `accept()` names. Anything else is the same 422 as an upload that isn't there.

## How an upload works

A file goes up on its own, before the save. The form then names it in the save.

1. The client posts the file to `POST {prefix}/uploads` as multipart form data: the file in a field named `file`,
   and what it is for in `resource`, `field` and, for an existing record, `record`.
2. The panel checks the file and keeps it. It answers `201` with the upload's id and the file's name:
   `{ "upload": "<id>", "name": "photo.png" }`.
3. The save names the upload: `{ "photo": { "upload": "<id>" } }`. `null` removes the file.

The built-in form does all this. You only need it for your own client.

An upload is bound to the user who made it and to its intent: the record (or "a new record"), the field and
the field's settings (its `accept()`, size limit and so on). A save by anyone else, into another record or field, or
into a field whose settings changed since, gets a `422` "The upload is not valid.". A save
takes the upload once; a second save can't take it again. A save that fails leaves the upload untaken, so the
form can retry.

An update is partial: leave a file field out of it and the file stays as it is.

### Who may upload

- Into a new record: whoever may `create` the model.
- Into an existing record: whoever may `update` it. A record in the trash takes no upload.

### Checks on the file

A refused file is a `422` for `file`, with the first reason only:

- no file arrived;
- its extension isn't in `accept()`;
- it is larger than `maxSize()`;
- for `ImageUpload`, its bytes are not an image or not of a type `accept()` names, or its size is not what `dimensions()` allows.

The file keeps the name the client sent, cut to its last part, without quotes or control characters,
unless the field has [`hashedName()`](#file-names).

Uploads are throttled to 30 a minute per user. Each one stays on disk until a save takes it or it is pruned.

## Replacing and deleting files

When a save puts a new file in the field, or `null`, the old file is deleted once the save commits. A save
that rolls back keeps it.

When a record is deleted for good, its files are deleted once the deletion commits. This holds however it is
deleted: the delete button, a bulk delete, your own action handler. A record in the trash keeps its files.
Only the files of the form's fields are known: one whose field the form no longer has stays on the disk.

## Downloading a record's file

`GET {prefix}/resources/{resource}/records/{id}/files/{field}` serves the file to a user who can find the
record (the policy's `scope()`) and see the field, or the list's [`ImageColumn`](./tables#imagecolumn) with that key.

- An image (`ImageUpload`) is served inline, as the type its bytes are.
- Any other file is served as an attachment. Its type comes from the extension: `.txt` as `text/plain`, `.pdf`
  as `application/pdf`, anything else as `application/octet-stream`.
- Every file goes out with `X-Content-Type-Options: nosniff` and `Cache-Control: private`, so a browser
  doesn't guess its type and a shared cache doesn't keep it.

## Storage

The panel keeps its files on Laravel's `local` disk: record files, uploads waiting for a save, files that
actions produce. The disk name is fixed (`Kabinet\Laravel\Run::DISK`); there is no setting for it. To keep the
files elsewhere, change the `local` disk itself in `config/filesystems.php`. That moves everything else your
app keeps on `local` too.

| Path on the disk | What |
| --- | --- |
| `uploads/{id}/{name}` | an upload, and the record file a save made of it (without a `directory()`) |
| `downloads/{user}/{id}/{name}` | a file from `Effect::download` |

Uploads that wait for a save are rows in the `kabinet_uploads` table, which the package's migrations create.

### A field's own disk

A file field can keep its files on any disk of `config/filesystems.php`, such as S3 or FTP, with `disk()`:

```php
FileUpload::make('contract')->accept(['.pdf'])->disk('s3'),
ImageUpload::make('logo')->disk(fn (Company $company) => "tenant-{$company->tenant_id}"),
```

A closure picks the disk per record, such as a tenant's. It must pick the same disk for a record every time:
the column keeps only the path, so the disk is chosen again whenever the file is served, replaced or deleted.

An upload still waits on the panel's disk. The save copies it onto the field's disk at the same path, and the
waiting copy goes once the save commits.

### A field's own folder

`directory()` puts the field's new files in a folder of their own, on its disk:

```php
ImageUpload::make('avatar')->disk('storage')->directory('dealers/avatars'),
```

A save keeps each file as `dealers/avatars/{upload id}/{name}`; the id keeps two files of one name apart.
The column keeps the whole path, so files saved before, wherever they are (an older folder, paths from another
admin), still open, and are deleted as usual when replaced.

### File names

A file keeps the name the client sent. For a file your site serves by its path that name can break the URL:
`%`, `#` and `?` mean something there. `hashedName()` keeps the field's new files under a generated name instead,
with the same extension in lower case:

```php
ImageUpload::make('slide')->disk('public')->directory('slides')->hashedName(),
```

The file becomes `slides/{upload id}/{32 hex digits}.jpg`, and the panel shows that name. Files saved before keep theirs.

### Pruning uploads

A form abandoned after an upload leaves the file behind. The `kabinet:prune-uploads` command deletes uploads
that no save took within a day, files and rows. It also deletes finished runs of queued actions started more than
a day ago, with their files (an export's). The service provider schedules it daily, so it runs as long as
Laravel's scheduler runs:

```sh
php artisan schedule:work
```

In production, run the scheduler from cron instead:

```sh
* * * * * cd /path-to-your-app && php artisan schedule:run >> /dev/null 2>&1
```

You can also run `php artisan kabinet:prune-uploads` by hand.

## Files in action forms

To let a user send a file with an action, add a `FileInput` to the action's form. The file goes up first, as a
record's does, to `POST {prefix}/uploads` with `resource` (or `page`), `action` and `field`; the panel checks
who may run the action and the file's `accept()` and size there. The action's command then names it:
`{ "values": { "file": { "upload": "<id>" } } }`. An upload made for another action or field isn't taken.

```php
use Kabinet\Form\FileInput;
use Illuminate\Support\Facades\Storage;

Action::standalone('import_prices', function ($user, Builder $products, array $values) {
    $lines = explode("\n", trim(Storage::disk('local')->get($values['file'])));
    $rows = array_map(str_getcsv(...), $lines);

    // …

    return Effect::message('Read '.count($rows).' rows.');
})->field(FileInput::make('file')->label('CSV file')->required()->accept(['.csv'])),
```

The handler, run at once or queued, gets the file's path on the `local` disk as a string; its extension is the
one the client sent.

| Method | What it does |
| --- | --- |
| `accept(['.csv', '.xlsx'])` | the browser's picker offers only these; the server refuses any other extension |
| `maxSize(2097152)` | the largest file, in bytes; 10 MB by default. Only the server checks it |

The file stays until `kabinet:prune-uploads` removes it, a day later at most.

## Downloads from actions

An action hands the user a file by returning `Effect::download`. The browser saves it.

```php
Action::record('label', fn ($user, Product $product) => Effect::download(
    "label-{$product->sku}.txt",
    "{$product->sku}\n{$product->name}\n",
))->label('Download label')->ability('view'),
```

The panel stores the file for the user who ran the action, under `downloads/{user}/{id}/{name}`, and the
effect carries its URL, `{prefix}/downloads/{id}`. Only that user may fetch it; for anyone else it is "not
found". The file is served as an attachment, with its type taken from the extension. The name loses any `"`,
`\` and `/`.

::: warning
Download files are kept for good; nothing prunes them yet. Delete old `downloads/` folders yourself if they pile
up.
:::

A queued standalone action that leaves a file on its run, such as an export, serves it at
`GET {prefix}/runs/{run}/file`: to the run's owner, once the run is completed.

See [Actions](./actions#effects) for the other effects.
