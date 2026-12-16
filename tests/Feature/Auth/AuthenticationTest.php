<?php

use App\Actions\Auth\IssueAccessToken;
use App\Models\User;
use Illuminate\Support\Sleep;

describe('register', function (): void {
    it('creates a user and returns a working token', function (): void {
        $response = $this->postJson('/api/auth/register', [
            'name' => 'Ikrom',
            'email' => 'ikrom@example.com',
            'password' => 'secret-password',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.user.email', 'ikrom@example.com')
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonStructure(['data' => ['token', 'token_type', 'expires_at', 'user' => ['id', 'name', 'email']]])
            ->assertJsonMissingPath('data.user.password');

        $this->withToken($response->json('data.token'))
            ->getJson('/api/images')
            ->assertOk();
    });

    it('stores the password hashed', function (): void {
        $this->postJson('/api/auth/register', [
            'name' => 'Ikrom',
            'email' => 'ikrom@example.com',
            'password' => 'secret-password',
        ])->assertCreated();

        expect(User::sole()->password)->not->toBe('secret-password');
    });

    it('treats e-mail addresses as case-insensitive', function (): void {
        User::factory()->create(['email' => 'ikrom@example.com']);

        $this->postJson('/api/auth/register', [
            'name' => 'Ikrom',
            'email' => ' Ikrom@Example.com ',
            'password' => 'secret-password',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');
    });

    it('validates the input', function (array $payload, string $field): void {
        $this->postJson('/api/auth/register', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);
    })->with([
        'missing name' => [['email' => 'a@example.com', 'password' => 'secret-password'], 'name'],
        'invalid e-mail' => [['name' => 'A', 'email' => 'not-an-email', 'password' => 'secret-password'], 'email'],
        'short password' => [['name' => 'A', 'email' => 'a@example.com', 'password' => 'short'], 'password'],
    ]);
});

describe('login', function (): void {
    // Failed logins are padded to a fixed time; the tests should not wait for it.
    beforeEach(fn () => Sleep::fake());

    it('returns a token for valid credentials', function (): void {
        $user = User::factory()->create(['password' => 'secret-password']);

        $response = $this->postJson('/api/auth/login', [
            'email' => $user->email,
            'password' => 'secret-password',
        ]);

        $response->assertOk()->assertJsonPath('data.user.id', $user->id);

        $this->withToken($response->json('data.token'))
            ->getJson('/api/images')
            ->assertOk();
    });

    it('names the token after the device and tells the client when it expires', function (): void {
        config(['sanctum.expiration' => 60]);
        $user = User::factory()->create(['password' => 'secret-password']);

        $this->freezeSecond();

        $this->postJson('/api/auth/login', [
            'email' => $user->email,
            'password' => 'secret-password',
            'device_name' => 'Ikrom\'s iPhone',
        ])->assertOk()->assertJsonPath('data.expires_at', now()->addHour()->toJSON());

        expect($user->tokens()->sole()->name)->toBe('Ikrom\'s iPhone');
    });

    it('uses a default token name when the client sends none', function (): void {
        $user = User::factory()->create(['password' => 'secret-password']);

        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'secret-password'])->assertOk();

        expect($user->tokens()->sole()->name)->toBe(IssueAccessToken::DEFAULT_NAME);
    });

    it('rejects an expired token', function (): void {
        config(['sanctum.expiration' => 60]);
        $user = User::factory()->create(['password' => 'secret-password']);

        $token = $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'secret-password'])
            ->json('data.token');

        $this->travel(61)->minutes();

        $this->withToken($token)->getJson('/api/images')->assertUnauthorized();
    });

    it('rejects a wrong password and an unknown e-mail with the same answer', function (string $email): void {
        User::factory()->create(['email' => 'ikrom@example.com', 'password' => 'secret-password']);

        $this->postJson('/api/auth/login', ['email' => $email, 'password' => 'wrong-password'])
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'These credentials do not match our records.']);
    })->with(['ikrom@example.com', 'nobody@example.com']);

    it('pads failed logins to a fixed time, whether or not the e-mail exists', function (): void {
        User::factory()->create(['email' => 'ikrom@example.com', 'password' => 'secret-password']);

        foreach (['ikrom@example.com', 'nobody@example.com'] as $email) {
            $this->postJson('/api/auth/login', ['email' => $email, 'password' => 'wrong-password'])
                ->assertUnauthorized();
        }

        Sleep::assertSleptTimes(2);
    });

    it('does not delay a successful login', function (): void {
        $user = User::factory()->create(['password' => 'secret-password']);

        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'secret-password'])->assertOk();

        Sleep::assertNeverSlept();
    });

    it('limits repeated attempts', function (): void {
        foreach (range(1, 10) as $attempt) {
            $this->postJson('/api/auth/login', ['email' => 'a@example.com', 'password' => 'x'])
                ->assertUnauthorized();
        }

        $this->postJson('/api/auth/login', ['email' => 'a@example.com', 'password' => 'x'])
            ->assertTooManyRequests();
    });
});

describe('logout', function (): void {
    it('revokes the token that was used for the request', function (): void {
        $user = User::factory()->create();
        $token = $user->createToken('api')->plainTextToken;
        $otherToken = $user->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson('/api/auth/logout')->assertNoContent();

        // The guard caches the user for the lifetime of the test application.
        auth()->forgetGuards();
        $this->withToken($token)->getJson('/api/images')->assertUnauthorized();

        auth()->forgetGuards();
        $this->withToken($otherToken)->getJson('/api/images')->assertOk();
    });
});

it('rejects requests without a token', function (string $method, string $uri): void {
    $this->json($method, $uri)
        ->assertUnauthorized()
        ->assertExactJson(['message' => 'Unauthenticated.']);
})->with([
    ['POST', '/api/auth/logout'],
    ['GET', '/api/images'],
    ['POST', '/api/images'],
    ['GET', '/api/images/01JF0000000000000000000000'],
    ['DELETE', '/api/images/01JF0000000000000000000000'],
]);

it('answers in JSON even when the client does not ask for it', function (): void {
    // Plain requests, without an "Accept: application/json" header.
    $this->get('/api/images')
        ->assertUnauthorized()
        ->assertExactJson(['message' => 'Unauthenticated.']);

    $this->post('/api/auth/login', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email', 'password']);

    $this->get('/api/unknown-route')
        ->assertNotFound()
        ->assertExactJson(['message' => 'Not found.']);
});
