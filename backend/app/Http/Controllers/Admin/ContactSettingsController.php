<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Contact\AutoReplyTemplates;
use App\Http\Controllers\Controller;
use App\Mail\ContactAutoReplyMail;
use App\Models\Locale;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Configurações → Contato (tela 4.16) e → Respostas automáticas (tela 4.17).
 * Mensagens por idioma são editadas à mão (sem tradução automática).
 */
class ContactSettingsController extends Controller
{
    private const MESSAGE_FIELDS = ['whatsapp_general_message', 'whatsapp_artwork_message', 'instagram_copy_text'];

    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->contactPayload()]);
    }

    public function update(Request $request): JsonResponse
    {
        // Aceita o número com +, espaços, parênteses e traços; grava só os dígitos (E.164 sem "+")
        $request->merge([
            'whatsapp_number' => ($n = preg_replace('/\D+/', '', (string) $request->input('whatsapp_number'))) !== '' ? $n : null,
            'instagram_username' => ($u = ltrim(trim((string) $request->input('instagram_username')), '@')) !== '' ? $u : null,
        ]);

        $data = $request->validate([
            'recipient_email' => ['required', 'email', 'max:191'],
            'whatsapp_number' => ['nullable', 'regex:/^[1-9][0-9]{7,14}$/'],
            'instagram_username' => ['nullable', 'regex:/^[A-Za-z0-9._]{1,30}$/'],
            'instagram_url' => ['nullable', 'url:https', 'max:255'],
            'public_email' => ['nullable', 'email', 'max:191'],
            'public_phone' => ['nullable', 'string', 'max:30'],
            'studio_city' => ['nullable', 'string', 'max:120'],
            'messages' => ['array'],
            'messages.*' => ['array'],
            'messages.*.*' => ['nullable', 'string', 'max:500'],
        ], [
            'recipient_email.required' => 'Informe o e-mail que recebe as mensagens do formulário.',
            'recipient_email.email' => 'E-mail inválido.',
            'whatsapp_number.regex' => 'Use o formato internacional, com código do país e DDD (ex.: +55 11 99999-9999).',
            'instagram_username.regex' => 'Usuário do Instagram inválido (letras, números, ponto e sublinhado).',
            'instagram_url.url' => 'Informe o endereço completo, começando com https://.',
            'public_email.email' => 'E-mail inválido.',
            'messages.*.*.max' => 'Máximo de 500 caracteres.',
        ]);

        DB::transaction(function () use ($data) {
            DB::table('contact_settings')->updateOrInsert(['id' => 1], collect($data)->except('messages')->all());
            foreach (Locale::ALL as $locale) {
                $values = array_intersect_key($data['messages'][$locale] ?? [], array_flip(self::MESSAGE_FIELDS));
                if ($values === []) {
                    continue;
                }
                DB::table('contact_setting_translations')->updateOrInsert(
                    ['contact_setting_id' => 1, 'locale_code' => $locale],
                    array_map(fn ($v) => ($v = trim((string) $v)) === '' ? null : $v, $values),
                );
            }
        });

        return response()->json(['data' => $this->contactPayload()]);
    }

    /** [Enviar e-mail de teste] para o destinatário atual. */
    public function testEmail(Request $request): JsonResponse
    {
        $to = DB::table('contact_settings')->where('id', 1)->value('recipient_email');
        abort_unless($to, 422, 'Configure o e-mail destinatário antes de testar.');

        return $this->sendTest($to, 'Teste do formulário de contato', "Este é um e-mail de teste enviado pelo painel por {$request->user()->name}.\n\nSe chegou, as mensagens do formulário do site serão entregues neste endereço.");
    }

    public function autoReplies(): JsonResponse
    {
        $rows = DB::table('auto_reply_templates')->get()->keyBy('locale_code');

        return response()->json(['data' => [
            'variables' => AutoReplyTemplates::VARIABLES,
            'templates' => collect(Locale::ALL)->mapWithKeys(fn ($code) => [$code => [
                'is_enabled' => (bool) ($rows[$code]->is_enabled ?? false),
                'subject' => $rows[$code]->subject ?? '',
                'body' => $rows[$code]->body ?? '',
                'updated_at' => isset($rows[$code]) ? \Illuminate\Support\Carbon::parse($rows[$code]->updated_at)->toIso8601String() : null,
            ]]),
        ]]);
    }

    public function updateAutoReply(Request $request, string $locale): JsonResponse
    {
        abort_unless(in_array($locale, Locale::ALL, true), 404);
        $data = $request->validate([
            'is_enabled' => ['required', 'boolean'],
            'subject' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:5000'],
        ], [
            'subject.required' => 'Informe o assunto.',
            'body.required' => 'Escreva o texto da confirmação.',
        ]);

        DB::table('auto_reply_templates')->updateOrInsert(['locale_code' => $locale], $data + [
            'updated_by_admin_id' => $request->user()->id,
            'updated_at' => now(),
        ]);

        return $this->autoReplies();
    }

    /** [Enviar teste para mim]: a confirmação do idioma, para o e-mail do administrador logado. */
    public function testAutoReply(Request $request, string $locale, AutoReplyTemplates $templates): JsonResponse
    {
        abort_unless(in_array($locale, Locale::ALL, true), 404);
        $template = $templates->for($locale);
        abort_unless($template, 422, 'Nenhuma confirmação cadastrada para este idioma.');
        $admin = $request->user();
        $sample = 'Mensagem de exemplo enviada pelo formulário do site.';

        return $this->sendTest(
            $admin->email,
            '[Teste] '.$templates->render($template['subject'], $admin->name, $sample),
            $templates->render($template['body'], $admin->name, $sample),
            $locale,
        );
    }

    private function sendTest(string $to, string $subject, string $body, string $locale = 'pt-BR'): JsonResponse
    {
        try {
            Mail::to($to)->send(new ContactAutoReplyMail($subject, $body, $locale));
        } catch (Throwable $e) {
            return response()->json(['message' => 'Não foi possível enviar: '.Str::limit($e->getMessage(), 200)], 502);
        }

        return response()->json(['data' => ['sent_to' => $to]]);
    }

    private function contactPayload(): array
    {
        $c = DB::table('contact_settings')->where('id', 1)->first();
        $t = DB::table('contact_setting_translations')->where('contact_setting_id', 1)->get()->keyBy('locale_code');

        return [
            'recipient_email' => $c->recipient_email ?? '',
            'whatsapp_number' => $c->whatsapp_number ?? null,
            'instagram_username' => $c->instagram_username ?? null,
            'instagram_url' => $c->instagram_url ?? null,
            'public_email' => $c->public_email ?? null,
            'public_phone' => $c->public_phone ?? null,
            'studio_city' => $c->studio_city ?? null,
            'messages' => collect(Locale::ALL)->mapWithKeys(fn ($code) => [$code => collect(self::MESSAGE_FIELDS)
                ->mapWithKeys(fn ($f) => [$f => $t[$code]->{$f} ?? null])->all()])->all(),
        ];
    }
}
