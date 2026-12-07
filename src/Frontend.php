<?php

namespace Kabinet\Laravel;

use Illuminate\Http\Response;
use Kabinet\Backend;

/**
 * The prebuilt panel (`@kabinet/vue`'s `dist/`), for an app with no frontend build of its own: every page under
 * `kabinet.path` on `kabinet.domain` is this shell, which loads the panel from `public/vendor/kabinet`
 * (`kabinet:install` downloads it there) or, until then, from a CDN. `kabinet.frontend` = `false` leaves it to the app.
 */
final class Frontend
{
    /** The `@kabinet/vue` release this package's API speaks with. */
    public const VERSION = '0.2.1';

    /** Under `public/`: the downloaded panel, and in `.version` which release it is. */
    public const DIRECTORY = 'vendor/kabinet';

    /** `kabinet.version`: an exact release or a range (`^0.2.1`); this package's own range by default. */
    public static function version(): string
    {
        return (string) (config('kabinet.version') ?? '^'.self::VERSION);
    }

    public static function cdn(): string
    {
        return 'https://cdn.jsdelivr.net/npm/@kabinet/vue@'.self::version().'/dist/';
    }

    /** The release in `public/vendor/kabinet`; null when there is none. */
    public static function downloaded(): ?string
    {
        $version = public_path(self::DIRECTORY.'/.version');

        return is_file($version) && is_file(public_path(self::DIRECTORY.'/kabinet.js')) ? trim(file_get_contents($version)) : null;
    }

    public function __invoke(): Response
    {
        $local = config('kabinet.frontend', 'local') === 'local' ? self::downloaded() : null;
        // The local files keep their names across releases: the version in the URL makes a browser fetch the new ones.
        [$assets, $query] = $local === null ? [self::cdn(), ''] : [asset(self::DIRECTORY).'/', '?v='.rawurlencode($local)];
        $config = json_encode([
            'base' => Backend::prefix(),
            'path' => '/'.trim((string) config('kabinet.path'), '/'),
            'locale' => app()->getLocale(),
            'plugins' => config('kabinet.plugins', []),
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $e = fn (string $value) => htmlspecialchars($value, ENT_QUOTES);

        return response(<<<HTML
            <!doctype html>
            <html lang="{$e(app()->getLocale())}">
            <head>
            <meta charset="utf-8">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <title>{$e((string) config('app.name', 'kabinet'))}</title>
            <link rel="stylesheet" href="{$e($assets.'kabinet.css'.$query)}">
            <script type="application/json" id="kabinet">{$config}</script>
            <script type="module" src="{$e($assets.'kabinet.js'.$query)}"></script>
            </head>
            <body><div id="app"></div></body>
            </html>
            HTML);
    }
}
