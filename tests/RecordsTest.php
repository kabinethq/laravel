<?php

namespace Kabinet\Laravel\Tests;

use Illuminate\Bus\PendingBatch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Kabinet\Laravel\Ports\EloquentQueries;
use Kabinet\Laravel\Ports\EloquentRecords;
use Kabinet\Laravel\Run;
use Kabinet\Laravel\RunAction;
use Kabinet\Laravel\Tests\Fixtures\Post;
use Kabinet\Laravel\Tests\Fixtures\User;
use Kabinet\Kabinet;
use Kabinet\Version;
use LogicException;
use PDOException;

/** The Eloquent ports and `GateAccess` through the API: scope, lists, writes, bulk and queued actions, runs. */
final class RecordsTest extends TestCase
{
    private User $ann;

    private User $bob;

    /** @var array<string, string> post ids by title */
    private array $posts = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->ann = $this->user('ann@example.test');
        $this->bob = $this->user('bob@example.test');
        foreach ([['Alpha', 'draft', $this->ann], ['Beta', 'published', $this->ann], ['Gamma', 'draft', $this->ann], ['Delta', 'draft', $this->bob], ['Epsilon', 'published', $this->bob]] as [$title, $status, $author]) {
            $this->posts[$title] = (string) Post::create(['title' => $title, 'status' => $status, 'user_id' => $author->id])->id;
        }
        $this->signIn($this->ann);
    }

    public function test_a_filter_still_applies_after_a_scope_with_or_where(): void
    {
        // Ungrouped, `user_id = ann OR status = published AND status = draft` would list Beta too.
        $this->assertSame(['Alpha', 'Gamma'], $this->titles('?filter[status]=draft&sort=title'));
    }

    public function test_a_policy_without_scope_refuses_to_list(): void
    {
        $this->getJson('/kabinet/resources/notes/records')->assertStatus(500);

        $this->withoutExceptionHandling();
        $this->expectException(LogicException::class);
        $this->getJson('/kabinet/resources/notes/records');
    }

    public function test_a_list_pages_sorts_and_searches_within_the_scope(): void
    {
        $page = $this->getJson('/kabinet/resources/posts/records?sort=-title&per_page=2&page=1')->assertOk();
        $this->assertSame(['Gamma', 'Epsilon'], $page->json('data.*.values.title'));
        $this->assertSame(['page' => 1, 'per_page' => 2, 'filtered' => 4, 'last_page' => 2], $page->json('meta'));
        $this->assertSame($this->posts['Gamma'], $page->json('data.0.id'));

        $this->assertSame(['Beta'], $this->titles('?search=eta'));
        // Narrowed, the list also counts every record in the scope.
        $meta = $this->getJson('/kabinet/resources/posts/records?search=eta')->json('meta');
        $this->assertSame([1, 4], [$meta['filtered'], $meta['total']]);
    }

    public function test_search_takes_wildcards_and_the_escape_literally(): void
    {
        foreach (['snake_case', '50% off', 'C:\\temp', 'Wild!card'] as $title) {
            Post::create(['title' => $title, 'status' => 'draft', 'user_id' => $this->ann->id]);
        }

        $this->assertSame(['snake_case'], $this->titles('?search=_'));
        $this->assertSame(['50% off'], $this->titles('?search=%25'));
        $this->assertSame(['C:\\temp'], $this->titles('?search='.urlencode('\\')));
        $this->assertSame(['Wild!card'], $this->titles('?search=!'));
    }

    public function test_show_and_update_check_the_scope_and_the_version(): void
    {
        $alpha = '/kabinet/resources/posts/records/'.$this->posts['Alpha'];
        $this->getJson('/kabinet/resources/posts/records/'.$this->posts['Delta'])->assertNotFound();
        $version = $this->getJson($alpha)->assertOk()->assertJsonPath('values.title', 'Alpha')->json('version');

        $updated = $this->patchJson($alpha, ['values' => ['title' => 'Alpha 2'], 'version' => $version])->assertOk()->assertJsonPath('values.title', 'Alpha 2');
        $this->assertNotSame($version, $updated->json('version'));

        $this->patchJson($alpha, ['values' => ['title' => 'Stale'], 'version' => $version])->assertStatus(409)->assertExactJson(['message' => Version::CONFLICT, 'code' => 'stale']);
        $this->assertSame('Alpha 2', Post::find($this->posts['Alpha'])->title);
        // Seen, but not Ann's to change.
        $this->patchJson('/kabinet/resources/posts/records/'.$this->posts['Epsilon'], ['values' => ['title' => 'Mine']])
            ->assertForbidden()->assertExactJson(['message' => 'Forbidden']);
    }

    public function test_a_record_in_the_scope_that_view_refuses_is_not_found(): void
    {
        Gate::before(fn (User $user, string $ability) => $ability === 'view' ? false : null);

        $this->getJson('/kabinet/resources/posts/records/'.$this->posts['Alpha'])->assertNotFound();
        $this->getJson('/kabinet/resources/posts/records?per_page=10')->assertOk()->assertJsonCount(4, 'data');
    }

    public function test_a_save_or_delete_a_model_event_cancels_fails(): void
    {
        $post = Post::find($this->posts['Alpha']);
        Post::saving(fn () => false);
        Post::deleting(fn () => false);

        $records = new EloquentRecords;
        foreach ([fn () => $records->save($post->forceFill(['title' => 'Alpha 2'])), fn () => $records->delete($post, force: false)] as $write) {
            try {
                $write();
                $this->fail('A cancelled write passed as done.');
            } catch (\RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_a_bulk_action_runs_on_each_record_the_user_may_change(): void
    {
        $this->postJson('/kabinet/resources/posts/actions/publish', ['ids' => array_fill(0, 1001, '1')])
            ->assertUnprocessable()->assertJsonPath('errors.ids', ['The ids field must not have more than 1000 items.']);

        $result = $this->postJson('/kabinet/resources/posts/actions/publish', ['ids' => [$this->posts['Alpha'], $this->posts['Delta'], $this->posts['Epsilon']]])->assertOk();
        $result->assertJsonPath('total', 3)->assertJsonPath('succeeded', 1)->assertJsonPath('failed', 2);
        $this->assertSame('published', Post::find($this->posts['Alpha'])->status);
        $this->assertSame('draft', Post::find($this->posts['Delta'])->status);
    }

    public function test_a_together_action_runs_once_on_the_records_the_user_may_change(): void
    {
        $ids = [$this->posts['Alpha'], $this->posts['Beta'], $this->posts['Delta'], $this->posts['Epsilon']];
        DB::enableQueryLog();
        $result = $this->postJson('/kabinet/resources/posts/actions/review', ['ids' => $ids])->assertOk();
        $result->assertJsonPath('total', 4)->assertJsonPath('succeeded', 2)->assertJsonPath('failed', 2)
            ->assertJsonPath('failures', [['id' => $this->posts['Delta'], 'reason' => 'not_found'], ['id' => $this->posts['Epsilon'], 'reason' => 'forbidden']]);
        $this->assertSame(1, collect(DB::getQueryLog())->filter(fn (array $query) => str_starts_with($query['query'], 'update'))->count());
        $this->assertSame(['reviewed', 'reviewed', 'draft'], [Post::find($this->posts['Alpha'])->status, Post::find($this->posts['Beta'])->status, Post::find($this->posts['Delta'])->status]);
    }

    public function test_a_queued_action_dispatches_a_batch_and_only_its_owner_sees_the_run(): void
    {
        Bus::fake();
        $ids = [$this->posts['Alpha'], $this->posts['Gamma']];

        $run = $this->postJson('/kabinet/resources/posts/actions/archive', ['ids' => $ids])
            ->assertStatus(202)->assertJsonPath('status', 'queued')->json('run');

        Bus::assertBatched(fn (PendingBatch $batch) => $batch->jobs->map(fn (RunAction $job) => [$job->run, $job->id])->all() === [[$run, $ids[0]], [$run, $ids[1]]]);
        $this->assertSame((string) $this->ann->id, DB::table('kabinet_runs')->where('id', $run)->value('user_id'));
        $this->getJson("/kabinet/runs/{$run}")->assertOk()->assertExactJson([
            'id' => $run, 'action' => 'archive', 'status' => 'queued', 'total' => 2, 'succeeded' => 0, 'failed' => 0, 'failures' => [],
        ]);

        $this->signIn($this->bob);
        $this->getJson("/kabinet/runs/{$run}")->assertNotFound();
        $this->getJson('/kabinet/runs/not-a-uuid')->assertNotFound();
    }

    public function test_a_queued_run_of_a_user_gone_or_shut_out_closes_as_failed(): void
    {
        $eve = $this->user('eve@example.test', allowed: false);
        foreach (['999', (string) $eve->id] as $owner) {
            $run = Run::query()->create(['user_id' => $owner, 'resource' => 'posts', 'action' => 'archive', 'status' => Run::QUEUED, 'total' => 1]);

            (new RunAction($run->id, 0, $this->posts['Alpha'], []))->handle($this->app->make(Kabinet::class));

            $this->assertSame(Run::FAILED, $run->fresh()->status);
        }
        $this->assertSame(0, DB::table('kabinet_notifications')->count());
        $this->assertSame('draft', Post::find($this->posts['Alpha'])->status);
    }

    public function test_a_key_the_column_cannot_hold_finds_nothing(): void
    {
        // As Postgres answers `id = 'abc'` on a uuid column of a model without `HasUuids`: a data exception.
        $uuidKeyed = new class extends Model
        {
            protected $table = 'notes';

            protected $keyType = 'string';

            public function resolveRouteBindingQuery($query, $value, $field = null)
            {
                $failure = new class('invalid input syntax for type uuid') extends PDOException
                {
                    protected $code = '22P02';
                };
                // Laravel 10 put the connection's name first.
                throw new QueryException(...[...(version_compare(app()->version(), '10', '>=') ? ['kabinet'] : []), 'select', [], $failure]);
            }
        };

        $this->assertNull((new EloquentQueries)->find($uuidKeyed->newQuery(), 'abc'));
    }

    /** @return list<string> */
    public function test_a_model_adds_values_that_are_not_columns_for_the_panel_only(): void
    {
        $post = new class(['title' => 'Hi']) extends Model
        {
            protected $guarded = [];

            public function kabinetValues(): array
            {
                return ['shout' => strtoupper($this->title)];
            }
        };

        $this->assertSame(['title' => 'Hi', 'shout' => 'HI'], (new EloquentRecords)->values($post));
        $this->assertSame(['title' => 'Hi'], $post->toArray());
    }

    private function titles(string $query): array
    {
        return $this->getJson('/kabinet/resources/posts/records'.$query)->assertOk()->json('data.*.values.title');
    }
}
