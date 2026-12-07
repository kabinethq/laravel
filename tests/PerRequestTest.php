<?php

namespace Kabinet\Laravel\Tests;

use Illuminate\Testing\TestResponse;
use Kabinet\Protocol;

/** What every panel request passes through, in order: protocol, `auth`, `AllowedUser`, CSRF; and how errors look. */
final class PerRequestTest extends TestCase
{
    private const POST = ['values' => ['title' => 'Hello', 'status' => 'draft']];

    public function test_a_guest_is_401(): void
    {
        $this->get('/kabinet/bootstrap')->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.']);
        $this->postJson('/kabinet/resources/posts/records', self::POST)->assertUnauthorized();
    }

    public function test_a_signed_in_write_without_a_csrf_token_is_419(): void
    {
        $this->checkCsrf();
        $this->signIn();

        $this->postJson('/kabinet/resources/posts/records', self::POST)->assertStatus(419)->assertExactJson(['message' => 'CSRF token mismatch.']);
        // A guest's write is "sign in", not "fetch a token".
        $this->app['auth']->forgetGuards();
        $this->postJson('/kabinet/logout')->assertUnauthorized();
    }

    public function test_a_same_origin_write_passes_with_the_token_cookie_alone(): void
    {
        $this->checkCsrf();
        $this->signIn();
        $cookie = $this->get('/kabinet/csrf-cookie');

        $this->sendTokenCookie($cookie)->withHeader('Sec-Fetch-Site', 'same-origin')
            ->postJson('/kabinet/resources/posts/records', self::POST)->assertCreated();
        // The cookie alone is what any site's form would send: only the browser's same-origin mark makes it a token.
        $this->sendTokenCookie($cookie)->withHeader('Sec-Fetch-Site', 'cross-site')
            ->postJson('/kabinet/resources/posts/records', self::POST)->assertStatus(419);
    }

    public function test_a_user_the_panel_stops_allowing_is_403_on_the_next_request(): void
    {
        $user = $this->signIn();
        $this->getJson('/kabinet/me')->assertOk();

        $user->update(['allowed' => false]);
        $this->getJson('/kabinet/me')->assertForbidden()->assertExactJson(['message' => 'Forbidden']);
    }

    public function test_another_protocol_major_is_426_before_401_or_419(): void
    {
        $mismatch = ['message' => Protocol::UNSUPPORTED, 'protocol' => Protocol::VERSION];
        $this->getJson('/kabinet/me', [Protocol::HEADER => '2.0'])->assertStatus(426)->assertExactJson($mismatch);

        $this->checkCsrf();
        $this->signIn();
        $this->postJson('/kabinet/resources/posts/records', self::POST, [Protocol::HEADER => '2.0'])->assertStatus(426)->assertExactJson($mismatch);
        $this->getJson('/kabinet/me', [Protocol::HEADER => '1.0'])->assertOk();
    }

    public function test_http_errors_are_json_with_the_status_text_whatever_the_accept_header(): void
    {
        $this->signIn();

        $this->get('/kabinet/nowhere')->assertNotFound()->assertExactJson(['message' => 'Not Found']);
        $this->get('/kabinet/resources/nothing/schema')->assertNotFound()->assertExactJson(['message' => 'Not Found']);
        $this->delete('/kabinet/me')->assertStatus(405)->assertExactJson(['message' => 'Method Not Allowed']);
    }

    public function test_invalid_input_is_laravels_422(): void
    {
        $this->signIn();

        $this->postJson('/kabinet/resources/posts/records', ['values' => []])->assertUnprocessable()->assertExactJson([
            'message' => 'The Title field is required. (and 1 more error)',
            'errors' => ['title' => ['The Title field is required.'], 'status' => ['The Status field is required.']],
        ]);
    }

    /** The session and the `XSRF-TOKEN` cookie as the browser keeps them: encrypted, as the response set them. */
    private function sendTokenCookie(TestResponse $cookie): static
    {
        return $this->withCredentials()->withUnencryptedCookies([
            config('session.cookie') => $cookie->getCookie(config('session.cookie'), false)->getValue(),
            'XSRF-TOKEN' => $cookie->getCookie('XSRF-TOKEN', false)->getValue(),
        ]);
    }
}
