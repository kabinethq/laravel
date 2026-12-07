<?php

namespace Kabinet\Laravel\Tests;

use Kabinet\Laravel\Tests\Fixtures\PostResource;
use Kabinet\Kabinet;

/** `SessionController`: the session guard, the `allow()` gate and the login throttle. */
final class SignInTest extends TestCase
{
    private const FAILED = ['message' => 'These credentials do not match our records.', 'errors' => ['email' => ['These credentials do not match our records.']]];

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        // Stored, so a session is found again only by its cookie (`forgetRequestState`).
        $app['config']->set('session.driver', 'database');
    }

    public function test_signing_in_starts_a_new_session_and_signing_out_ends_it_on_the_server(): void
    {
        $user = $this->user();
        $planted = str_repeat('a', 40);

        $signedIn = $this->withCredentials()->withCookie(config('session.cookie'), $planted)
            ->postJson('/kabinet/login', ['email' => $user->email, 'password' => self::PASSWORD]);
        $signedIn->assertOk()->assertExactJson(['id' => (string) $user->id, 'name' => 'ann', 'email' => 'ann@example.test']);
        $session = $signedIn->getCookie(config('session.cookie'))->getValue();
        $this->assertNotSame($planted, $session);

        $this->forgetRequestState();
        $this->withCookie(config('session.cookie'), $planted)->getJson('/kabinet/me')->assertUnauthorized();
        $this->forgetRequestState();
        $this->withCookie(config('session.cookie'), $session)->getJson('/kabinet/me')->assertOk();

        $this->postJson('/kabinet/logout')->assertNoContent();
        $this->forgetRequestState();
        $this->withCookie(config('session.cookie'), $session)->getJson('/kabinet/me')->assertUnauthorized();
    }

    public function test_the_csrf_cookie_endpoint_sets_the_token_cookie(): void
    {
        $this->getJson('/kabinet/csrf-cookie')->assertNoContent()->assertCookie('XSRF-TOKEN');
    }

    public function test_a_wrong_password_is_auth_failed(): void
    {
        $user = $this->user();

        $this->postJson('/kabinet/login', ['email' => $user->email, 'password' => 'wrong'])->assertUnprocessable()->assertExactJson(self::FAILED);
        $this->assertGuest('kabinet');
    }

    public function test_a_user_the_panel_refuses_gets_the_same_answer_and_stays_a_guest(): void
    {
        $user = $this->user(allowed: false);

        $this->postJson('/kabinet/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertUnprocessable()->assertExactJson(self::FAILED);
        $this->assertGuest('kabinet');
    }

    public function test_a_panel_without_an_allow_rule_lets_nobody_in(): void
    {
        $this->app->singleton(Kabinet::class, fn () => (new Kabinet)->resource(PostResource::class));
        $user = $this->user();

        $this->postJson('/kabinet/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertStatus(500);
        $this->assertGuest('kabinet');
    }

    public function test_five_failures_per_email_and_address_are_throttled_accents_folded(): void
    {
        $user = $this->user();
        foreach (['ann@example.test', 'ánn@example.test', 'ANN@example.test', 'ann@example.test', 'ånn@example.test'] as $email) {
            $this->postJson('/kabinet/login', ['email' => $email, 'password' => 'wrong'])->assertUnprocessable();
        }

        $this->postJson('/kabinet/login', ['email' => $user->email, 'password' => self::PASSWORD])
            ->assertStatus(429)->assertHeader('Retry-After')->assertExactJson(['message' => 'Too Many Attempts.']);
        // Another address has its own counter.
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])
            ->postJson('/kabinet/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertOk();
    }

    public function test_thirty_failures_from_one_address_across_emails_are_throttled(): void
    {
        $user = $this->user();
        for ($i = 0; $i < 30; $i++) {
            $this->postJson('/kabinet/login', ['email' => "nobody{$i}@example.test", 'password' => 'wrong'])->assertUnprocessable();
        }

        $this->postJson('/kabinet/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertStatus(429)->assertHeader('Retry-After');
    }

    /**
     * The next request as a browser's: in a test the app's guard keeps its user and the session store its data
     * from one request to the next, so only the session cookie would carry them over.
     */
    private function forgetRequestState(): void
    {
        $this->app['auth']->forgetGuards();
        $this->app->forgetInstance('session.store');
        $this->app['session']->forgetDrivers();
    }
}
