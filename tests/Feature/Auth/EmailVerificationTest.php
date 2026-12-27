<?php

use App\Models\User;
use Illuminate\Support\Facades\Notification;

// Nothing here needs a verified address, and the address is the user's own to change:
// a page that mails it would mail anyone.
test('no page sends a verification mail', function () {
    Notification::fake();
    $user = User::factory()->create(['email_verified_at' => null]);

    $this->actingAs($user)->post('/email/verification-notification')->assertNotFound();
    $this->actingAs($user)->get('/verify-email')->assertNotFound();

    Notification::assertNothingSent();
});
