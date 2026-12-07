<?php

namespace Kabinet\Laravel;

use Kabinet\Menu;

/**
 * Dispatched while the panel builds a user's menu, after the app's own: listeners add their links, as the
 * modules of a large app each bring theirs.
 *
 *     Event::listen(fn (BuildingMenu $event) => $event->menu->in('Billing')->add(Menu::resource(InvoiceResource::class)));
 */
final class BuildingMenu
{
    public function __construct(public readonly Menu $menu, public readonly object $user) {}
}
