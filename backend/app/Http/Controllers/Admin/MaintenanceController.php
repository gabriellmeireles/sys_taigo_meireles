<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Site\Maintenance;
use App\Http\Controllers\Controller;
use App\Models\Locale;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Ajustes → Manutenção: liga/desliga o site público e edita a mensagem por idioma. */
class MaintenanceController extends Controller
{
    public function __construct(private Maintenance $maintenance) {}

    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->payload()]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'messages' => ['array'],
            'messages.*' => ['nullable', 'string', 'max:500'],
        ], [
            'messages.*.max' => 'Até 500 caracteres.',
        ]);

        DB::transaction(function () use ($data) {
            DB::table('site_settings')->updateOrInsert(['id' => 1], ['maintenance_enabled' => $data['enabled']]);

            $siteName = DB::table('site_setting_translations')
                ->where(['site_setting_id' => 1, 'locale_code' => Locale::SOURCE])->value('site_name') ?? 'Taigo Meireles';
            foreach (Locale::ALL as $locale) {
                if (! array_key_exists($locale, $data['messages'] ?? [])) {
                    continue;
                }
                $message = trim((string) $data['messages'][$locale]);
                $where = ['site_setting_id' => 1, 'locale_code' => $locale];
                $values = ['maintenance_message' => $message === '' ? null : $message];
                if (! DB::table('site_setting_translations')->where($where)->exists()) {
                    $values['site_name'] = $siteName;
                }
                DB::table('site_setting_translations')->updateOrInsert($where, $values);
            }
        });

        return response()->json(['data' => $this->payload()]);
    }

    /** Novo endereço de pré-visualização: o anterior deixa de funcionar. */
    public function renewToken(): JsonResponse
    {
        $this->maintenance->renewToken();

        return response()->json(['data' => $this->payload()]);
    }

    private function payload(): array
    {
        return [
            'enabled' => $this->maintenance->enabled(),
            'messages' => $this->maintenance->messages(),
            'default_messages' => Maintenance::DEFAULT_MESSAGES,
            'preview_url' => $this->maintenance->sitePreviewUrl(),
        ];
    }
}
