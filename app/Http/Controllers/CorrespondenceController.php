<?php

namespace App\Http\Controllers;

use App\Mail\CorrespondenceLetter;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;

class CorrespondenceController extends Controller
{
    private const MIN_SECONDS_TO_WRITE = 3;

    public function create(): View
    {
        return view('correspondence', [
            'startedAt' => Crypt::encrypt(now()->timestamp),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        // A bot gets the same answer as a person, so it learns nothing to adapt to.
        if ($this->isBot($request)) {
            return $this->sent();
        }

        $request->validate([
            'email' => ['nullable', 'email', 'max:255'],
            'message' => ['required', 'string', 'max:5000'],
        ]);

        Mail::to(config('mail.from.address'))
            ->send(new CorrespondenceLetter($request->message, $request->string('email')->toString()));

        return $this->sent();
    }

    private function isBot(Request $request): bool
    {
        $token = $request->input('started_at');

        if ($request->filled('subject_line') || ! is_string($token)) {
            return true;
        }

        try {
            $startedAt = (int) Crypt::decrypt($token);
        } catch (DecryptException) {
            return true;
        }

        return now()->timestamp - $startedAt < self::MIN_SECONDS_TO_WRITE;
    }

    private function sent(): RedirectResponse
    {
        return back()->with('success', 'Your letter has been sent.');
    }
}
