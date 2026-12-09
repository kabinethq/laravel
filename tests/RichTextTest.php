<?php

namespace Kabinet\Laravel\Tests;

use Kabinet\Form\RichEditor;
use Kabinet\Kabinet;

/** `kabinet.rich_text` is the markup a RichEditor without its own keeps. */
final class RichTextTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        $app['config']->set('kabinet.rich_text', ['disallow' => ['elements' => ['img']]]);
        parent::defineEnvironment($app);
    }

    protected function tearDown(): void
    {
        RichEditor::byDefault([]);
        parent::tearDown();
    }

    public function test_the_configured_markup_is_every_editors_default(): void
    {
        $this->app->make(Kabinet::class);
        $editor = RichEditor::make('body');

        $this->assertSame('<div>x</div>', $editor->present('<div>x<img src="https://e.com/a.png" /></div>'));
        $this->assertNotContains('img', $editor->schema('posts')['props']['markup']['elements']);
    }
}
