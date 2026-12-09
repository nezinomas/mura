<?php

use App\Mail\CorrespondenceLetter;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    $this->freezeTime();
});

function startedAt(int $secondsAgo): string
{
    return Crypt::encryptString((string) now()->subSeconds($secondsAgo)->timestamp);
}

function letter(array $overrides = []): array
{
    return [
        'email' => 'reader@example.com',
        'message' => 'I love the quiet aesthetic of this space.',
        'started_at' => startedAt(3),
        ...$overrides,
    ];
}

function formToken(string $html): string
{
    preg_match('/<input\b[^>]*name="started_at"[^>]*value="([^"]+)"/', $html, $match);

    return $match[1] ?? '';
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
    $token = formToken($this->get('/correspondence')->getContent());
    $this->travel(3)->seconds();

    $this->post('/correspondence', letter(['started_at' => $token]))
        ->assertRedirect()
        ->assertSessionHas('success', 'Your letter has been sent.');

    Mail::assertSent(CorrespondenceLetter::class, fn (CorrespondenceLetter $mail) => $mail->hasTo(config('mail.from.address'))
        && $mail->messageBody === 'I love the quiet aesthetic of this space.'
        && $mail->senderEmail === 'reader@example.com');
});

test('a letter reaches the publisher as plain text, markup unrendered', function () {
    $this->post('/correspondence', letter(['message' => '<a href="http://phish.example">click</a>']));

    $sent = Mail::getSymfonyTransport()->messages()->sole()->getOriginalMessage();
    expect($sent->getHtmlBody())->toBeNull()
        ->and(trim($sent->getTextBody()))->toBe('<a href="http://phish.example">click</a>');
});

test('a bot letter is dropped without telling the bot, and logged', function (array $overrides, string $reason) {
    Mail::fake();
    Log::spy();

    $this->post('/correspondence', letter($overrides))
        ->assertRedirect()
        ->assertSessionHas('success', 'Your letter has been sent.');

    Mail::assertNothingSent();
    Log::shouldHaveReceived('info')->once()->with('Correspondence dropped as bot', ['reason' => $reason]);
})->with([
    'honeypot filled' => [['subject_line' => 'http://spam.example'], 'honeypot'],
    'sent too fast' => [fn () => ['started_at' => startedAt(2)], 'too fast'],
    'timestamp tampered' => [['started_at' => 'not-a-real-token'], 'bad timestamp'],
    'timestamp missing' => [['started_at' => ''], 'bad timestamp'],
    'timestamp as array' => [['started_at' => ['x']], 'bad timestamp'],
    'another encrypted value' => [fn () => ['started_at' => Crypt::encryptString('hash|token')], 'bad timestamp'],
    'serialized encrypted value' => [fn () => ['started_at' => Crypt::encrypt(now()->subSeconds(3)->timestamp)], 'bad timestamp'],
]);

test('a page open longer than a session asks for the letter again', function () {
    Mail::fake();
    config(['session.lifetime' => 120]);

    $this->post('/correspondence', letter(['started_at' => startedAt(7201)]))
        ->assertSessionHasErrors(['message' => 'This page was open too long. Please send your letter again.'])
        ->assertSessionHasInput('message', 'I love the quiet aesthetic of this space.');

    Mail::assertNothingSent();
});

test('a page open exactly a session long still sends', function () {
    Mail::fake();
    config(['session.lifetime' => 120]);

    $this->post('/correspondence', letter(['started_at' => startedAt(7200)]));

    Mail::assertSentCount(1);
});

test('a letter sent again at once after a refusal is not taken for a bot', function (array $refused) {
    Mail::fake();
    config(['session.lifetime' => 120]);
    $this->from('/correspondence')->post('/correspondence', letter($refused));

    $token = formToken($this->get('/correspondence')->getContent());
    $this->post('/correspondence', letter(['started_at' => $token]));

    Mail::assertSentCount(1);
})->with([
    'message missing' => [['message' => '']],
    'page open too long' => [fn () => ['started_at' => startedAt(7201)]],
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

test('a fourth letter within an hour is refused, its text kept', function () {
    Mail::fake();
    $this->post('/correspondence', letter());
    $this->post('/correspondence', letter());
    $this->post('/correspondence', letter());
    $this->travel(3599)->seconds();

    $this->post('/correspondence', letter(['message' => 'A fourth letter.']))
        ->assertSessionHasErrors(['message' => '3 letters have already been sent this hour. Please write again later.'])
        ->assertSessionHasInput('message', 'A fourth letter.');

    Mail::assertSentCount(3);
});

test('letters are accepted again after the hour', function () {
    Mail::fake();
    $this->post('/correspondence', letter());
    $this->post('/correspondence', letter());
    $this->post('/correspondence', letter());
    $this->travel(3600)->seconds();

    $this->post('/correspondence', letter())
        ->assertSessionHas('success', 'Your letter has been sent.');

    Mail::assertSentCount(4);
});

test('the hourly limit is per visitor', function () {
    Mail::fake();
    $this->post('/correspondence', letter());
    $this->post('/correspondence', letter());
    $this->post('/correspondence', letter());

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])->post('/correspondence', letter());

    Mail::assertSentCount(4);
});

test('posts that send nothing do not use up the letter limit', function (array $overrides) {
    Mail::fake();
    $this->post('/correspondence', letter($overrides));
    $this->post('/correspondence', letter($overrides));
    $this->post('/correspondence', letter($overrides));

    $this->post('/correspondence', letter());

    Mail::assertSentCount(1);
})->with([
    'invalid letter' => [['message' => '']],
    'bot letter' => [['subject_line' => 'http://spam.example']],
]);

test('an eleventh post of any kind within an hour is refused', function () {
    foreach (range(1, 10) as $post) {
        $this->post('/correspondence', letter(['subject_line' => 'http://spam.example']));
    }
    $this->travel(3599)->seconds();

    $this->post('/correspondence', letter(['subject_line' => 'http://spam.example']))->assertTooManyRequests();
});
