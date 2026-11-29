<?php

namespace App\Mail;

use App\Domain\Site\PublicRoutes;
use App\Models\ContactMessage;
use App\Models\Locale;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Aviso de nova mensagem para o e-mail destinatário (contact_settings.recipient_email).
 * Reply-To = visitante: responder no programa de e-mail já vai para quem escreveu (S-11).
 */
class ContactNotificationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public ContactMessage $contact) {}

    public function envelope(): Envelope
    {
        $title = $this->contact->artwork?->title();

        return new Envelope(
            replyTo: [new Address($this->contact->email, $this->contact->name)],
            subject: $title
                ? "Nova mensagem pelo site: {$this->contact->name} — {$title}"
                : "Nova mensagem pelo site: {$this->contact->name}",
        );
    }

    public function content(): Content
    {
        $artwork = $this->contact->artwork;

        return new Content(
            view: 'mail.contact-notification',
            text: 'mail.contact-notification-text',
            with: [
                'm' => $this->contact,
                'artworkTitle' => $artwork?->title(),
                'artworkUrl' => $artwork && $artwork->translation()
                    ? config('platform.site_url').app(PublicRoutes::class)->artworkPath($artwork->translation()->slug, Locale::SOURCE)
                    : null,
                'panelUrl' => config('platform.admin_url').'/mensagens/'.$this->contact->id,
                'localeName' => ['pt-BR' => 'Português', 'en' => 'Inglês', 'es' => 'Espanhol'][$this->contact->locale_code] ?? $this->contact->locale_code,
            ],
        );
    }
}
