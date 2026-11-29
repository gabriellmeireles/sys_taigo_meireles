<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Confirmação automática para o visitante, no idioma do site em que escreveu. */
class ContactAutoReplyMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $subjectLine, public string $bodyText, public string $lang = 'pt-BR') {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.contact-auto-reply',
            text: 'mail.contact-auto-reply-text',
            with: ['body' => $this->bodyText, 'lang' => $this->lang],
        );
    }
}
