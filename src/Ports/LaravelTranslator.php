<?php

namespace Kabinet\Laravel\Ports;

use Kabinet\Ports\Translator;

/**
 * The core's text through Laravel's translator: JSON translations keyed by the English text, the core's own
 * (`kabinet/core`'s `lang/`) under the app's `lang/<locale>.json`, which wins.
 */
final class LaravelTranslator implements Translator
{
    public function locale(): string
    {
        return str_replace('_', '-', app()->getLocale());
    }

    public function translate(string $text, array $params = []): string
    {
        return __($text, $params);
    }
}
