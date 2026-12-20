<?php

namespace Kabinet\Laravel\Tests;

use Kabinet\Http\Request;
use Kabinet\Http\Response;
use Kabinet\Kabinet;

/** A plugin's own API under a resource (`Kabinet::resourceRoute`), such as a filter component's saved queries. */
final class ResourceRouteTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app->extend(Kabinet::class, fn (Kabinet $kabinet) => $kabinet
            ->resourceRoute('queries', fn (Request $request, string $resource) => Response::json(['resource' => $resource, 'q' => $request->query['q'] ?? null]))
            ->resourceRoute('queries', fn (Request $request) => Response::json(['saved' => $request->input['query']], 201), 'POST'));
    }

    public function test_a_plugin_serves_get_and_post_under_a_resource(): void
    {
        $this->signIn();

        $this->getJson('/kabinet/resources/posts/queries?q=a')->assertOk()->assertExactJson(['resource' => 'posts', 'q' => 'a']);
        $this->postJson('/kabinet/resources/posts/queries', ['query' => '{"a":1}'])->assertCreated()->assertExactJson(['saved' => '{"a":1}']);
        $this->getJson('/kabinet/resources/posts/unknown')->assertNotFound();
        $this->getJson('/kabinet/resources/posts/schema')->assertOk()->assertJsonPath('resource', 'posts');
    }

    public function test_a_guest_is_refused(): void
    {
        $this->getJson('/kabinet/resources/posts/queries')->assertUnauthorized();
    }
}
