<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class CorrespondenceLetter extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $messageBody,
        public string $senderEmail,
    ) {}

    public function build(): static
    {
        // Plain text only: a visitor's markup must never render in the publisher's inbox.
        $mail = $this->subject('mura. Correspondence')
            ->text('mail.correspondence-text');

        if ($this->senderEmail !== '') {
            $mail->replyTo($this->senderEmail);
        }

        return $mail;
    }
}
