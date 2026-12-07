<?php

namespace Kabinet\Laravel;

use Illuminate\Console\GeneratorCommand;
use Illuminate\Support\Str;
use Symfony\Component\Console\Input\InputOption;

/** `php artisan kabinet:resource Order`: app/Kabinet/OrderResource.php, and the model's policy when it has none. */
final class MakeResource extends GeneratorCommand
{
    protected $name = 'kabinet:resource';

    protected $description = 'Create a kabinet resource, and its model\'s policy when it has none';

    protected $type = 'Resource';

    protected function getStub(): string
    {
        return __DIR__.'/../stubs/resource.stub';
    }

    protected function getDefaultNamespace($rootNamespace): string
    {
        return $rootNamespace.'\\Kabinet';
    }

    /** `Order` and `OrderResource` both make `OrderResource`. */
    protected function getNameInput(): string
    {
        return Str::finish(trim($this->argument('name')), 'Resource');
    }

    protected function buildClass($name): string
    {
        $model = $this->model();
        $plural = Str::plural(class_basename($model));

        return str_replace(
            ['{{ model }}', '{{ modelClass }}', '{{ name }}', '{{ label }}'],
            [$model, class_basename($model), Str::snake($plural, '-'), Str::headline($plural)],
            parent::buildClass($name),
        );
    }

    public function handle(): ?bool
    {
        if (parent::handle() === false) {
            return false;
        }
        $this->writePolicy($this->model());

        return null;
    }

    /** The model's policy with `scope`, which the panel needs for every model; an existing one is left alone. */
    private function writePolicy(string $model): void
    {
        $class = class_basename($model).'Policy';
        $path = app_path("Policies/{$class}.php");
        if (file_exists($path)) {
            $this->components->warn("app/Policies/{$class}.php exists: give it a scope() method if it has none.");

            return;
        }
        $this->makeDirectory($path);
        $user = Install::userModel($this->rootNamespace());
        $this->files->put($path, str_replace(
            ['{{ namespace }}', '{{ model }}', '{{ modelClass }}', '{{ class }}', '{{ plural }}', '{{ variable }}', '{{ user }}', '{{ userClass }}'],
            [$this->rootNamespace().'Policies', $model, class_basename($model), $class, Str::snake(Str::plural(class_basename($model)), ' '), Str::camel(class_basename($model)), $user, class_basename($user)],
            $this->files->get(__DIR__.'/../stubs/policy.stub'),
        ));
        $this->components->info("Policy [app/Policies/{$class}.php] created: it lets panel users read; say who may write.");
    }

    /** `--model`, or the model named like the resource in app/Models. */
    private function model(): string
    {
        $model = $this->option('model') ?: Str::beforeLast($this->getNameInput(), 'Resource');

        return str_contains($model, '\\') ? ltrim($model, '\\') : $this->rootNamespace().'Models\\'.$model;
    }

    protected function getOptions(): array
    {
        return [
            ['model', 'm', InputOption::VALUE_REQUIRED, 'The model (App\\Models\\Order); by default named like the resource'],
            ['force', 'f', InputOption::VALUE_NONE, 'Overwrite the resource if it exists'],
        ];
    }
}
