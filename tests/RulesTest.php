<?php

namespace Kabinet\Laravel\Tests;

use Kabinet\Form\Form;
use Kabinet\Form\TextInput;
use Kabinet\Laravel\Rules;
use Kabinet\Validation\ValidationError;

final class RulesTest extends TestCase
{
    public function test_laravel_rules_check_a_field_with_its_label(): void
    {
        $form = Form::make([TextInput::make('slug')->rule(Rules::of('alpha_dash|min:3'))]);
        $user = (object) ['id' => 1];

        $this->assertSame(['slug' => 'my-link'], $form->accept(['slug' => 'my-link'], $user));
        try {
            $form->accept(['slug' => 'a b'], $user);
            $this->fail('a space is no dash');
        } catch (ValidationError $error) {
            $this->assertSame(['slug' => ['The Slug field must only contain letters, numbers, dashes, and underscores.']], $error->errors());
        }
    }
}
