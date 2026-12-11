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
    public const VERSION = '0.2.6';

    /** Under `public/`: the downloaded panel, and in `.version` which release it is. */
    public const DIRECTORY = 'vendor/kabinet';

    /** `kabinet.version`: an exact release or a range (`^0.2.1`); this package's own range by default. */
    public static function version(): string
    {
        return (string) (config('kabinet.version') ?? '^'.self::VERSION);
    }

    /**
     * The newest of `$versions` that `$range` allows: an exact release, `^1.2.3`, `~1.2.3`, `1` or `1.2`. Releases
     * with a pre-release tag (`1.0.0-rc.1`) only when named exactly.
     *
     * @param  list<string>  $versions
     */
    public static function newest(array $versions, string $range): ?string
    {
        $range = trim($range);
        $operator = in_array($range[0] ?? '', ['^', '~'], true) ? $range[0] : '';
        $base = ltrim($range, '^~');
        $parts = array_map(intval(...), explode('.', $base));
        $matching = array_filter($versions, function (string $version) use ($range, $operator, $base, $parts) {
            if ($version === $range || str_contains($version, '-')) {
                return $version === $range;
            }
            $v = array_map(intval(...), explode('.', $version));
            $same = match (true) {
                // ^0.0.3 is 0.0.3 only, ^0.2.1 stays on 0.2, ^1.2 on 1.
                $operator === '^' => $parts[0] > 0 ? 1 : ((($parts[1] ?? 0) > 0) ? 2 : 3),
                $operator === '~' => min(2, count($parts)),
                default => count($parts),
            };

            return array_slice($v, 0, $same) === array_slice($parts, 0, $same)
                && ($operator === '' || version_compare($version, $base, '>='));
        });
        usort($matching, version_compare(...));

        return end($matching) ?: null;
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

    /** A local plugin folder gets its plugin.json's hash in the URL: an edited manifest busts the browser's and CDN's copy. */
    private static function versioned(string $folder): string
    {
        $manifest = public_path(trim($folder, '/').'/plugin.json');

        return str_starts_with($folder, '/') && ! str_contains($folder, '?') && is_file($manifest)
            ? $folder.'?v='.substr(md5_file($manifest), 0, 12)
            : $folder;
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
            'plugins' => [...Plugin::urls(), ...array_map(self::versioned(...), config('kabinet.plugins', []))],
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
