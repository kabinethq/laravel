<?php

namespace Kabinet\Laravel\Tests;

/** The panel on a host of its own (`kabinet.domain`): its routes answer there only. */
final class DomainTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        $app['config']->set('kabinet.domain', 'admin.example.test');
        parent::defineEnvironment($app);
    }

    public function test_the_routes_answer_on_the_panels_host_only(): void
    {
        $this->getJson('http://admin.example.test/kabinet/me')->assertUnauthorized();
        $this->get('http://admin.example.test/kabinet/nowhere')->assertNotFound()->assertExactJson(['message' => 'Not Found']);
        $this->getJson('http://shop.example.test/kabinet/me')->assertNotFound();
        // Another host's unknown route is the app's own 404, not the panel's JSON.
        $other = $this->get('http://shop.example.test/kabinet/nowhere')->assertNotFound();
        $this->assertStringNotContainsString('json', (string) $other->headers->get('content-type'));
    }
}
