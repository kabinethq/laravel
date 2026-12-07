<?php

namespace Kabinet\Laravel\Tests;

use Illuminate\Support\Facades\Event;
use Kabinet\Laravel\BuildingMenu;
use Kabinet\Laravel\Tests\Fixtures\NoteResource;
use Kabinet\Menu;

/** The bootstrap's `menu`, and `BuildingMenu`: the app's modules add to it with a Laravel listener. */
final class MenuTest extends TestCase
{
    public function test_the_bootstrap_carries_the_menu(): void
    {
        $this->signIn();

        $this->getJson('/kabinet/bootstrap')->assertOk()->assertJsonPath('menu', [
            ['label' => 'Posts', 'resource' => 'posts'],
            ['label' => 'Notes', 'resource' => 'notes'],
        ]);
    }

    public function test_a_listener_adds_to_the_menu_for_the_signed_in_user(): void
    {
        Event::listen(fn (BuildingMenu $event) => $event->menu->in('tools')->label('Tools')->sort(-1)->add(
            Menu::resource(NoteResource::class)->label("{$event->user->name}'s notes"),
            Menu::link('Legacy', '/legacy'),
        ));
        $this->signIn();

        $this->getJson('/kabinet/bootstrap')->assertOk()->assertJsonPath('menu.0', ['label' => 'Tools', 'items' => [
            ['label' => "ann's notes", 'resource' => 'notes'],
            ['label' => 'Legacy', 'url' => '/legacy'],
        ]]);
    }
}
