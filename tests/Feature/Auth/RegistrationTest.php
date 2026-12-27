<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;

test('registration screen can be rendered', function () {
    $response = $this->get('/register');

    $response->assertStatus(200);
});

test('registration uses the custom username rule', function () {
    $response = $this->post('/register', [
        'name' => 'bad name',
        'email' => 'newuser@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $response->assertSessionHasErrors('name');

    $this->assertDatabaseMissing('users', [
        'email' => 'newuser@example.com',
    ]);
});

test('registration requires name of at least 3 characters', function () {
    $response = $this->post('/register', [
        'name' => 'ab',
        'email' => 'newuser@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $response->assertSessionHasErrors('name');
});

test('registration rejects name longer than 25 characters', function () {
    $response = $this->post('/register', [
        'name' => str_repeat('a', 26),
        'email' => 'newuser@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $response->assertSessionHasErrors('name');
});

test('new users can register', function () {
    $response = $this->post('/register', [
        'name' => 'Test_User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('dashboard', absolute: false));
});

test('one address can post the registration form ten times an hour', function () {
    foreach (range(1, 10) as $i) {
        $this->post('/register', ['name' => 'ab']);
    }

    $this->post('/register', [
        'name' => 'Test_User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertTooManyRequests();

    $this->assertDatabaseMissing('users', ['email' => 'test@example.com']);
});

test('the tenth registration post of the hour still goes through', function () {
    foreach (range(1, 9) as $i) {
        $this->post('/register', ['name' => 'ab']);
    }

    $this->post('/register', [
        'name' => 'Test_User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $this->assertDatabaseHas('users', ['email' => 'test@example.com']);
});

test('a used up registration limit leaves the reset form open', function () {
    Notification::fake();

    $user = User::factory()->create();
    foreach (range(1, 11) as $i) {
        $this->post('/register', ['name' => 'ab']);
    }

    $this->post('/forgot-password', ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPassword::class);
});
