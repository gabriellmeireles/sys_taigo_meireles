<?php

namespace App\Domain\Contact;

use App\Jobs\SendContactAutoReply;
use App\Jobs\SendContactNotification;
use App\Models\ContactMessage;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Caixa de entrada do formulário (docs/05 §6.4): grava, enfileira os dois e-mails,
 * reenvia o que falhou e apaga as mensagens mais antigas que a retenção (P-20).
 */
class ContactInbox
{
    public function receive(array $data): ContactMessage
    {
        $message = ContactMessage::create([
            'name' => $data['name'],
            'email' => mb_strtolower($data['email']),
            'phone' => $data['phone'] ?? null,
            'message' => $data['message'],
            'locale_code' => $data['locale'],
            'artwork_id' => $data['artwork_id'] ?? null,
            'source_path' => $data['source_path'] ?? null,
            'notification_status' => ContactMessage::PENDING,
            'auto_reply_status' => ContactMessage::PENDING,
        ]);

        $this->dispatch(new SendContactNotification($message->id));
        $this->dispatch(new SendContactAutoReply($message->id));

        return $message;
    }

    /** Reenvia só o que falhou (ou ficou pendente). */
    public function resend(ContactMessage $message): void
    {
        $updates = ['last_mail_error' => null];
        if ($message->notification_status !== ContactMessage::SENT) {
            $updates['notification_status'] = ContactMessage::PENDING;
        }
        if (in_array($message->auto_reply_status, [ContactMessage::FAILED, ContactMessage::PENDING], true)) {
            $updates['auto_reply_status'] = ContactMessage::PENDING;
        }
        $message->forceFill($updates)->save();

        if (($updates['notification_status'] ?? null) === ContactMessage::PENDING) {
            $this->dispatch(new SendContactNotification($message->id));
        }
        if (($updates['auto_reply_status'] ?? null) === ContactMessage::PENDING) {
            $this->dispatch(new SendContactAutoReply($message->id));
        }
    }

    /**
     * A mensagem já está salva: uma falha de e-mail nunca derruba o envio do formulário.
     * Com fila síncrona o erro sobe aqui; o job já marcou "failed" (botão Reenviar no painel).
     */
    private function dispatch(object $job): void
    {
        try {
            dispatch($job);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** Exclui mensagens mais antigas que site_settings.message_retention_days. Devolve quantas. */
    public function prune(): int
    {
        $days = DB::table('site_settings')->where('id', 1)->value('message_retention_days');
        if (! $days) {
            return 0; // NULL = manter até exclusão manual
        }

        return ContactMessage::where('created_at', '<', now()->subDays((int) $days))->delete();
    }
}
