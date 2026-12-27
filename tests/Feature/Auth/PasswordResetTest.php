<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;

test('reset password link screen can be rendered', function () {
    $response = $this->get('/forgot-password');

    $response->assertStatus(200);
});

test('reset password link can be requested', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post('/forgot-password', ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPassword::class);
});

test('reset password screen can be rendered', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post('/forgot-password', ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPassword::class, function ($notification) {
        $response = $this->get('/reset-password/'.$notification->token);

        $response->assertStatus(200);

        return true;
    });
});

test('password can be reset with valid token', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post('/forgot-password', ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
        $response = $this->post('/reset-password', [
            'token' => $notification->token,
            'email' => $user->email,
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('login'));

        return true;
    });
});

test('one address gets five reset links an hour, whatever the emails', function () {
    Notification::fake();

    $users = User::factory()->count(6)->create();
    foreach ($users as $user) {
        $response = $this->post('/forgot-password', ['email' => $user->email]);
    }

    $response->assertTooManyRequests();
    Notification::assertSentTimes(ResetPassword::class, 5);
});

test('a reset link limit holds back only the address that reached it', function () {
    Notification::fake();

    $users = User::factory()->count(6)->create();
    foreach ($users as $user) {
        $this->post('/forgot-password', ['email' => $user->email]);
    }

    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.7'])
        ->post('/forgot-password', ['email' => $users->last()->email]);

    Notification::assertSentTo($users->last(), ResetPassword::class);
});
