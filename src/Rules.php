<?php

namespace Kabinet\Laravel;

use Illuminate\Support\Facades\Validator;
use Kabinet\Validation\Rule;

/** Laravel's validation rules as a field's `rule()`: `->rule(Rules::of('alpha_dash|min:3'))`. */
final class Rules
{
    /** @param  string|array<mixed>  $rules  as `Validator::make` takes them for one attribute */
    public static function of(string|array $rules): Rule
    {
        return Rule::of(function (mixed $value) use ($rules) {
            // `:attribute` stays a placeholder: the field's label goes in where kabinet's own messages get it.
            $validator = Validator::make(['value' => $value], ['value' => $rules], [], ['value' => ':attribute']);

            return $validator->fails() ? $validator->errors()->first('value') : null;
        });
    }
}
