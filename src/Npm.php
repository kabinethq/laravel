<?php

namespace Kabinet\Laravel;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PharData;
use RuntimeException;

/**
 * npm packages fetched over HTTP, no Node: the panel and runtime plugins. `kabinet.registry` (url, token) is asked
 * first, then npmjs.org, so a private registry needs to hold only the packages that are not public.
 */
final class Npm
{
    private const PUBLIC = 'https://registry.npmjs.org';

    /**
     * The release of `$package` that `$range` picks (an exact release or a range; null: the `latest` tag) and its
     * `dist` (`tarball`, `integrity`) and `kabinet` meta.
     *
     * @return array{version: string, dist: array{tarball: string, integrity: string}, kabinet: array<string, mixed>}
     */
    public static function release(string $package, ?string $range = null): array
    {
        foreach (self::registries() as [$url, $token]) {
            $response = self::http($token)->accept('application/json')->get(rtrim($url, '/').'/'.$package);
            if ($response->notFound()) {
                continue;
            }
            $versions = $response->throw()->json('versions');
            $version = $range === null ? $response->json('dist-tags.latest') : Frontend::newest(array_keys($versions), $range);
            $release = $versions[$version] ?? throw new RuntimeException("no release of {$package} matches {$range}");

            return ['version' => $version, 'dist' => $release['dist'] + ['token' => $token], 'kabinet' => $release['kabinet'] ?? []];
        }
        throw new RuntimeException("{$package} is not in the registry");
    }

    /**
     * The release's `$directory` (inside the package) moved to `$target`, which it replaces. The tarball is checked
     * against the registry's hash first.
     *
     * @param  array{tarball: string, integrity: string, token?: ?string}  $dist
     */
    public static function unpack(array $dist, string $directory, string $target): void
    {
        // Next to the target, not in the system's temp dir: a rename doesn't cross disks (a Docker volume).
        $temporary = dirname($target).'/.kabinet-'.Str::random(8);
        $files = new Filesystem;
        try {
            $tarball = self::http($dist['token'] ?? null)->get($dist['tarball'])->throw()->body();
            [$algorithm, $hash] = explode('-', $dist['integrity'], 2);
            if (! hash_equals($hash, base64_encode(hash($algorithm, $tarball, true)))) {
                throw new RuntimeException('the download does not match the registry\'s hash');
            }
            $files->ensureDirectoryExists($temporary);
            file_put_contents("{$temporary}/package.tgz", $tarball);
            (new PharData("{$temporary}/package.tgz"))->extractTo($temporary);
            $source = "{$temporary}/package/".trim($directory, '/');
            if (! is_dir($source)) {
                throw new RuntimeException("the package has no {$directory}");
            }
            $files->deleteDirectory($target);
            if (! $files->moveDirectory($source, $target)) {
                throw new RuntimeException("could not move the files to {$target}");
            }
        } finally {
            $files->deleteDirectory($temporary);
        }
    }

    /** @return list<array{string, ?string}> */
    private static function registries(): array
    {
        $own = config('kabinet.registry.url');

        return array_values(array_filter([
            $own ? [$own, config('kabinet.registry.token')] : null,
            [self::PUBLIC, null],
        ]));
    }

    private static function http(?string $token): PendingRequest
    {
        return $token ? Http::withToken($token) : Http::withOptions([]);
    }
}
