# Menu

The panel builds the menu on the server, for each signed-in user, and sends it in the bootstrap. The menu is
already filtered: it never has a link the user can't open, and it never has an empty group.

There are three ways to build it, and you can combine them:

- **From your resources and pages.** This is the default, with nothing to write.
- **By hand.** `Kabinet::menu()` replaces the whole menu.
- **From modules.** Each module adds its own links with a `BuildingMenu` listener.

## From resources and pages

Without a menu of your own, the panel lists your pages first, then your resources, in the order you registered
them. Each one goes into the group path in its `GROUP` constant. `SORT` changes the order within a group: lower
numbers come first, and entries with the same number keep their registration order.

```php
final class OrderResource extends Resource
{
    public const LABEL = 'Orders';
    public const GROUP = ['Sales'];        // the groups it sits in, outermost first
    public const ICON = 'shopping-cart';   // an icon's name in the frontend's registry
    public const SORT = 10;                // its place among its siblings; 0 by default
}
```

A group has no sort of its own here. It takes the lowest sort among its entries. To give a group an icon or a
place, register it on the panel by its label:

```php
Kabinet::group('Sales', icon: 'shopping-cart', sort: 10);
```

It styles the group wherever a menu uses it, the menu built from resources or your own; a group's own `icon()` or
`sort()` wins. A group no menu uses shows nothing.

`public const MENU = false;` keeps a resource out of the menu built from resources. It still works: its links,
relation managers and pickers still reach it. A menu of your own, or a `BuildingMenu` listener, can still list it with
`Menu::resource()`.

## By hand

Call `menu()` when the menu shouldn't follow your resources. It runs on every bootstrap request, with the
signed-in user, and adds entries to the menu's root:

```php
use Kabinet\Menu;

$kabinet->menu(fn (Menu $menu, User $user) => $menu->add(
    Menu::page(DashboardPage::class),
    Menu::group('Catalog', [
        Menu::resource(ProductResource::class),
        Menu::resource(CategoryResource::class),
    ])->icon('package'),
    Menu::group('Reports', [Menu::page(SalesPage::class)])->can(fn (User $user) => $user->is_manager),
));
```

A resource or page you leave out of the menu is still reachable at its URL, if the user may open it. To keep
users out, use its policy, not the menu.

## From modules

A large app has modules that each bring their own screens. Each module adds its links in a listener. The panel
dispatches `Kabinet\Laravel\BuildingMenu` after it builds the menu, whichever way that was:

```php
use Illuminate\Support\Facades\Event;
use Kabinet\Laravel\BuildingMenu;
use Kabinet\Menu;

// in the module's service provider, boot()
Event::listen(fn (BuildingMenu $event) => $event->menu->in('shop')->add(
    Menu::resource(OrderResource::class)->sort(10),
    Menu::resource(SubscriptionResource::class)->sort(20),
));

// the module that owns the group gives it a label and an icon
Event::listen(fn (BuildingMenu $event) => $event->menu->in('shop')->label(__('Shop'))->icon('store')->sort(0));
```

`in('shop')` finds the group with the key `shop`, or creates it, so the order of the listeners doesn't matter. A
group's key is its label unless you give it one: `Menu::group(__('Shop'), key: 'shop')`. Give a key whenever the
label is translated or two groups share a label. `in('stats', 'shop')` goes several levels deep.

`$event->user` is the signed-in user. Without Laravel's events, `Kabinet::extendMenu(fn (Menu $menu, $user) => …)`
does the same.

## Entries

| Entry | Opens | Shown when |
| --- | --- | --- |
| `Menu::resource(OrderResource::class)` | the resource's list | the user may `viewAny` |
| `->filters(['status' => 'paid'])` | the list with these filters set; the user may change them | the user may `viewAny` |
| `->record($id)` | one record: its view page, or its form when the resource has none | the user may `viewAny`; the record checks its own access when it opens |
| `->create()` | the create form | the user may `viewAny` and `create` |
| `Menu::page(SalesPage::class)` | the page | the page's `allows()` |
| `Menu::link('Bank', '/legacy/bank')` | an address outside the panel's screens: a path on your site, or an `https://` URL in a new tab | always |
| `Menu::group('Shop', [...])` | — | at least one of its entries is shown |

A resource link takes at most one of `filters`, `record` and `create`. Filter values have the same shape as the
list's `filter[…]` query: `['price' => ['min' => 5]]`.

Every entry also takes these:

- `->label('…')`: replaces the resource's or page's `LABEL`.
- `->icon('…')`: an icon's name in the frontend's registry. Register the icon in the frontend, see
  [menu icons](/guide/frontend#menu-icons).
- `->sort(10)`: its place among its siblings. Lower comes first, and equal ones keep the order they were added
  in. Without one, a link sorts as its resource's or page's `SORT`, and a group as its lowest entry.
- `->can(fn (User $user) => $user->can('reports.view'))`: an extra rule on top of the entry's own access. Only
  `true` shows the entry. Use `$user->canAny([...])` when any of several permissions will do.

`Menu::link()` takes only a path (`/…`) or an `http(s)://` URL, and fails at once on anything else, such as
`javascript:`. The frontend drops such a link too, whichever backend sent it.

A link to a resource or page that isn't registered on the panel throws a `LogicException` when the menu is
built.
