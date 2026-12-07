<?php

namespace Kabinet\Laravel;

use Illuminate\Console\GeneratorCommand;
use Illuminate\Support\Str;
use Symfony\Component\Console\Input\InputOption;

/** `php artisan kabinet:page Reports`: app/Kabinet/ReportsPage.php. */
final class MakePage extends GeneratorCommand
{
    protected $name = 'kabinet:page';

    protected $description = 'Create a kabinet page';

    protected $type = 'Page';

    protected function getStub(): string
    {
        return __DIR__.'/../stubs/page.stub';
    }

    protected function getDefaultNamespace($rootNamespace): string
    {
        return $rootNamespace.'\\Kabinet';
    }

    protected function getNameInput(): string
    {
        return Str::finish(trim($this->argument('name')), 'Page');
    }

    protected function buildClass($name): string
    {
        $base = Str::beforeLast(class_basename($name), 'Page');

        return str_replace(['{{ name }}', '{{ label }}'], [Str::snake($base, '-'), Str::headline($base)], parent::buildClass($name));
    }

    protected function getOptions(): array
    {
        return [['force', 'f', InputOption::VALUE_NONE, 'Overwrite the page if it exists']];
    }
}
