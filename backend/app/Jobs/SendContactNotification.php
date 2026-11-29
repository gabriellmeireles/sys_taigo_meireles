<?php

namespace App\Jobs;

use App\Mail\ContactNotificationMail;
use App\Models\ContactMessage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/** Avisa o e-mail destinatário de uma nova mensagem. Falha final → status "failed" e [Reenviar] no painel. */
class SendContactNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;
    public array $backoff = [30, 120];

    public function __construct(public int $messageId) {}

    public function handle(): void
    {
        $message = ContactMessage::with('artwork.translations')->find($this->messageId);
        if (! $message) {
            return; // excluída antes do envio
        }

        $recipient = DB::table('contact_settings')->where('id', 1)->value('recipient_email');
        if (! $recipient) {
            throw new \RuntimeException('E-mail destinatário não configurado.');
        }

        Mail::to($recipient)->send(new ContactNotificationMail($message));
        $message->forceFill(['notification_status' => ContactMessage::SENT])->save();
    }

    public function failed(Throwable $e): void
    {
        ContactMessage::whereKey($this->messageId)->update([
            'notification_status' => ContactMessage::FAILED,
            'last_mail_error' => Str::limit('Notificação: '.$e->getMessage(), 495),
        ]);
    }
}
