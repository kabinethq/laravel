<?php

namespace Kabinet\Laravel\Ports;

use Illuminate\Support\Facades\Gate;
use Kabinet\Http\HttpError;
use Kabinet\Ports\Access;
use LogicException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Laravel's policies. A query condition is the policy's `scope(User $user, Builder $query): Builder`
 * by convention (concept §16.2), which must select exactly the records `view` allows: Laravel
 * policies have no such method of their own; Rust's `Scoped` trait is the same contract.
 */
final class GateAccess implements Access
{
    public function allows(object $user, string $ability, string|object $subject): bool
    {
        return Gate::forUser($user)->allows($ability, $subject);
    }

    public function denial(object $user, string $ability, object $record): ?string
    {
        $response = Gate::forUser($user)->inspect($ability, $record);

        return $response->allowed() ? null : $response->message() ?? 'Forbidden';
    }

    public function scope(object $user, object $query): object
    {
        $policy = Gate::getPolicyFor($query->getModel());
        if (! method_exists($policy ?? '', 'scope')) {
            // Fail closed: without a scope the panel can't tell which records the user may see.
            throw new LogicException('No policy with a `scope` method for '.$query->getModel()::class.'.');
        }

        // Grouped: an `orWhere` in the scope must not swallow the filters and keys added after it.
        return $query->where(fn (object $scoped) => $policy->scope($user, $scoped));
    }

    public function id(object $user): string
    {
        return (string) $user->getAuthIdentifier();
    }

    /** `abort(409, 'Out of stock')` in an app's handler. */
    public function refusal(Throwable $failure): ?HttpError
    {
        return $failure instanceof HttpExceptionInterface ? new HttpError($failure->getStatusCode(), $failure->getMessage()) : null;
    }
}
