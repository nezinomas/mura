<?php

namespace App\Http\Controllers;

use App\Mail\CorrespondenceLetter;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

class CorrespondenceController extends Controller
{
    private const MIN_SECONDS_TO_WRITE = 3;

    private const LETTERS_PER_HOUR = 3;

    public function create(): View
    {
        // After a refusal the form keeps its first token, so a quick resend is not taken for a bot.
        return view('correspondence', [
            'startedAt' => old('started_at', $this->tokenFor(now()->timestamp)),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        // A bot gets the same answer as a person, so it learns nothing to adapt to.
        $botReason = $this->botReason($request);
        if ($botReason !== '') {
            Log::info('Correspondence dropped as bot', ['reason' => $botReason]);

            return $this->sent();
        }

        $request->validate([
            'email' => ['nullable', 'email', 'max:255'],
            'message' => ['required', 'string', 'max:5000'],
        ]);

        if ($this->openTooLong($request)) {
            return back()
                ->withInput([
                    ...$request->except('started_at'),
                    'started_at' => $this->tokenFor(now()->timestamp - self::MIN_SECONDS_TO_WRITE),
                ])
                ->withErrors(['message' => 'This page was open too long. Please send your letter again.']);
        }

        // Counted before sending, so parallel posts cannot all slip under the limit.
        if (RateLimiter::increment('correspondence:'.$request->ip(), 3600) > self::LETTERS_PER_HOUR) {
            return back()->withInput()->withErrors([
                'message' => self::LETTERS_PER_HOUR.' letters have already been sent this hour. Please write again later.',
            ]);
        }

        Mail::to(config('mail.from.address'))
            ->send(new CorrespondenceLetter($request->message, $request->string('email')->toString()));

        return $this->sent();
    }

    private function botReason(Request $request): string
    {
        if ($request->filled('subject_line')) {
            return 'honeypot';
        }

        $startedAt = $this->startedAt($request);
        if ($startedAt === 0) {
            return 'bad timestamp';
        }

        if (now()->timestamp - $startedAt < self::MIN_SECONDS_TO_WRITE) {
            return 'too fast';
        }

        return '';
    }

    private function openTooLong(Request $request): bool
    {
        return now()->timestamp - $this->startedAt($request) > config('session.lifetime') * 60;
    }

    private function tokenFor(int $timestamp): string
    {
        return Crypt::encryptString((string) $timestamp);
    }

    /** The form's render time, or 0 when the token is missing or forged. */
    private function startedAt(Request $request): int
    {
        $token = $request->input('started_at');
        if (! is_string($token)) {
            return 0;
        }

        try {
            $timestamp = Crypt::decryptString($token);
        } catch (DecryptException) {
            return 0;
        }

        return ctype_digit($timestamp) ? (int) $timestamp : 0;
    }

    private function sent(): RedirectResponse
    {
        return back()->with('success', 'Your letter has been sent.');
    }
}
