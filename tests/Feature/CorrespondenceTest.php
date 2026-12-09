<?php

use App\Mail\CorrespondenceLetter;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    $this->freezeTime();
});

function letter(array $overrides = []): array
{
    return [
        'email' => 'reader@example.com',
        'message' => 'I love the quiet aesthetic of this space.',
        'started_at' => Crypt::encrypt(now()->subSeconds(3)->timestamp),
        ...$overrides,
    ];
}

test('anyone can view the correspondence page', function () {
    expect($this->get('/correspondence')->assertOk()->getContent())
        ->toMatch('/<h1\b[^>]*class="[^"]*\bmura-page-heading\b[^"]*"[^>]*>\s*Correspondence\s*<\/h1>/');
});

test('the form hides a honeypot field from people', function () {
    $html = $this->get('/correspondence')->getContent();

    expect($html)->toMatch('/<div\b[^>]*aria-hidden="true"[^>]*>\s*<input\b[^>]*name="subject_line"[^>]*tabindex="-1"/');
});

test('a user can send a letter from the form', function () {
    Mail::fake();
    $html = $this->get('/correspondence')->getContent();
    preg_match('/<input\b[^>]*name="started_at"[^>]*value="([^"]+)"/', $html, $match);
    $this->travel(3)->seconds();

    $this->post('/correspondence', letter(['started_at' => $match[1] ?? '']))
        ->assertRedirect()
        ->assertSessionHas('success', 'Your letter has been sent.');

    Mail::assertSent(CorrespondenceLetter::class, fn (CorrespondenceLetter $mail) => $mail->hasTo(config('mail.from.address'))
        && $mail->messageBody === 'I love the quiet aesthetic of this space.'
        && $mail->senderEmail === 'reader@example.com');
});

test('a bot letter is dropped without telling the bot', function (array $overrides) {
    Mail::fake();

    $this->post('/correspondence', letter($overrides))
        ->assertRedirect()
        ->assertSessionHas('success', 'Your letter has been sent.');

    Mail::assertNothingSent();
})->with([
    'honeypot filled' => [['subject_line' => 'http://spam.example']],
    'sent too fast' => [fn () => ['started_at' => Crypt::encrypt(now()->subSeconds(2)->timestamp)]],
    'timestamp tampered' => [['started_at' => 'not-a-real-token']],
    'timestamp missing' => [['started_at' => '']],
    'timestamp as array' => [['started_at' => ['x']]],
]);

test('a letter without a return address has an empty one', function () {
    Mail::fake();

    $this->post('/correspondence', letter(['email' => null]));

    Mail::assertSent(CorrespondenceLetter::class, fn (CorrespondenceLetter $mail) => $mail->senderEmail === '');
});

test('a letter requires a message', function () {
    $this->post('/correspondence', letter(['message' => '']))
        ->assertSessionHasErrors(['message' => 'The message field is required.']);
});

test('a fourth letter within an hour is refused', function () {
    Mail::fake();
    $this->post('/correspondence', letter());
    $this->post('/correspondence', letter());
    $this->post('/correspondence', letter());
    $this->travel(59)->minutes();

    $this->post('/correspondence', letter())->assertTooManyRequests();
});

test('letters are accepted again after the hour', function () {
    Mail::fake();
    $this->post('/correspondence', letter());
    $this->post('/correspondence', letter());
    $this->post('/correspondence', letter());
    $this->travel(61)->minutes();

    $this->post('/correspondence', letter())
        ->assertSessionHas('success', 'Your letter has been sent.');
});
