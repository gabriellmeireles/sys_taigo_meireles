<?php

namespace App\Jobs;

use App\Domain\Contact\AutoReplyTemplates;
use App\Mail\ContactAutoReplyMail;
use App\Models\ContactMessage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/** Confirmação automática ao visitante, no idioma em que escreveu (desligável por idioma). */
class SendContactAutoReply implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;
    public array $backoff = [30, 120];

    public function __construct(public int $messageId) {}

    public function handle(AutoReplyTemplates $templates): void
    {
        $message = ContactMessage::find($this->messageId);
        if (! $message) {
            return;
        }

        $template = $templates->for($message->locale_code);
        if (! $template || ! $template['is_enabled']) {
            $message->forceFill(['auto_reply_status' => ContactMessage::DISABLED])->save();

            return;
        }

        Mail::to($message->email, $message->name)->send(new ContactAutoReplyMail(
            $templates->render($template['subject'], $message->name, $message->message),
            $templates->render($template['body'], $message->name, $message->message),
            $message->locale_code,
        ));
        $message->forceFill(['auto_reply_status' => ContactMessage::SENT])->save();
    }

    public function failed(Throwable $e): void
    {
        ContactMessage::whereKey($this->messageId)->update([
            'auto_reply_status' => ContactMessage::FAILED,
            'last_mail_error' => Str::limit('Confirmação: '.$e->getMessage(), 495),
        ]);
    }
}
