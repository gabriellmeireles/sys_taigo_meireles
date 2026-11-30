<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Locale;
use App\Http\Resources\MediaResource;
use App\Models\MediaFile;
use App\Models\MediaVariant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Configurações → Site (tela 4.18) e configurações gerais de SEO (tela 4.15).
 * Textos por idioma são escritos à mão (sem tradução automática); campo vazio em EN/ES
 * faz o site usar o português.
 */
class SiteSettingsController extends Controller
{
    /** Textos da tela Site, por idioma. */
    private const SITE_TEXTS = ['site_name', 'footer_tagline', 'sold_notice', 'reserved_notice', 'price_on_request_label'];

    /** Textos da tela SEO, por idioma. */
    private const SEO_TEXTS = ['seo_title_suffix', 'default_seo_description'];

    private const LIMITS = [
        'site_name' => 120, 'footer_tagline' => 200, 'sold_notice' => 250, 'reserved_notice' => 250,
        'price_on_request_label' => 60, 'seo_title_suffix' => 60, 'default_seo_description' => 170,
    ];

    public function site(): JsonResponse
    {
        return response()->json(['data' => $this->sitePayload()]);
    }

    public function updateSite(Request $request): JsonResponse
    {
        $request->merge([
            'social_links' => array_values(array_filter(array_map('trim', (array) $request->input('social_links', [])), 'strlen')),
        ]);

        $data = $request->validate([
            ...$this->textRules(self::SITE_TEXTS),
            'translations.pt-BR.site_name' => ['required', 'string', 'max:120'],
            'hide_price_unless_available' => ['required', 'boolean'],
            'artwork_frame_bg' => ['required', Rule::in(['white', 'mist'])],
            'message_retention_days' => ['nullable', 'integer', 'min:30', 'max:3650'],
            'analytics_raw_retention_days' => ['required', 'integer', 'min:30', 'max:365'],
            'social_links' => ['array', 'max:8'],
            'social_links.*' => ['url:https', 'max:255'],
        ], [
            'translations.pt-BR.site_name.required' => 'Informe o nome do site em português.',
            'message_retention_days.min' => 'Guarde as mensagens por pelo menos 30 dias (ou escolha "até eu excluir").',
            'analytics_raw_retention_days.min' => 'Mínimo de 30 dias.',
            'analytics_raw_retention_days.max' => 'Máximo de 365 dias.',
            'social_links.max' => 'No máximo 8 perfis.',
            'social_links.*.url' => 'Use o endereço completo do perfil, começando com https://.',
            'translations.*.*.max' => 'Texto longo demais para este campo.',
        ]);

        DB::transaction(function () use ($data) {
            DB::table('site_settings')->updateOrInsert(['id' => 1], [
                'hide_price_unless_available' => $data['hide_price_unless_available'],
                'artwork_frame_bg' => $data['artwork_frame_bg'],
                'message_retention_days' => $data['message_retention_days'] ?? null,
                'analytics_raw_retention_days' => $data['analytics_raw_retention_days'],
                'social_links' => json_encode($data['social_links'] ?? []),
            ]);
            $this->saveTexts($data['translations'] ?? [], self::SITE_TEXTS);
        });

        return response()->json(['data' => $this->sitePayload()]);
    }

    public function seo(): JsonResponse
    {
        return response()->json(['data' => $this->seoPayload()]);
    }

    public function updateSeo(Request $request): JsonResponse
    {
        $data = $request->validate([
            ...$this->textRules(self::SEO_TEXTS),
            'default_og_media_id' => ['nullable', 'integer', Rule::exists('media_files', 'id')->where('kind', 'image')],
        ], [
            'translations.*.default_seo_description.max' => 'Até 170 caracteres (o Google corta descrições maiores).',
            'translations.*.seo_title_suffix.max' => 'Até 60 caracteres.',
            'default_og_media_id.exists' => 'Escolha uma imagem da biblioteca.',
        ]);

        DB::transaction(function () use ($data) {
            DB::table('site_settings')->updateOrInsert(['id' => 1], ['default_og_media_id' => $data['default_og_media_id'] ?? null]);
            $this->saveTexts($data['translations'] ?? [], self::SEO_TEXTS);
        });

        return response()->json(['data' => $this->seoPayload()]);
    }

    private function textRules(array $fields): array
    {
        $rules = ['translations' => ['array'], 'translations.*' => ['array']];
        foreach ($fields as $f) {
            $rules["translations.*.{$f}"] = ['nullable', 'string', 'max:'.self::LIMITS[$f]];
        }

        return $rules;
    }

    /** Grava só os campos da tela; o nome do site é obrigatório na tabela, então EN/ES vazios herdam o do português. */
    private function saveTexts(array $translations, array $fields): void
    {
        $sourceName = $translations[Locale::SOURCE]['site_name']
            ?? DB::table('site_setting_translations')->where(['site_setting_id' => 1, 'locale_code' => Locale::SOURCE])->value('site_name')
            ?? 'Taigo Meireles';

        foreach (Locale::ALL as $locale) {
            if (! array_key_exists($locale, $translations)) {
                continue;
            }
            $values = [];
            foreach ($fields as $f) {
                $v = isset($translations[$locale][$f]) ? trim((string) $translations[$locale][$f]) : '';
                $values[$f] = $v === '' ? null : $v;
            }
            if (array_key_exists('site_name', $values) && $values['site_name'] === null) {
                $values['site_name'] = $sourceName;
            }
            $exists = DB::table('site_setting_translations')->where(['site_setting_id' => 1, 'locale_code' => $locale])->exists();
            if (! $exists && ! array_key_exists('site_name', $values)) {
                $values['site_name'] = $sourceName;
            }
            DB::table('site_setting_translations')->updateOrInsert(
                ['site_setting_id' => 1, 'locale_code' => $locale],
                [...$values, 'translation_status' => 'manual', 'is_outdated' => false],
            );
        }
    }

    private function texts(array $fields): array
    {
        $rows = DB::table('site_setting_translations')->where('site_setting_id', 1)->get()->keyBy('locale_code');
        $out = [];
        foreach (Locale::ALL as $locale) {
            foreach ($fields as $f) {
                $out[$locale][$f] = $rows[$locale]->{$f} ?? null;
            }
        }

        return $out;
    }

    private function sitePayload(): array
    {
        $s = DB::table('site_settings')->where('id', 1)->first();

        return [
            'translations' => $this->texts(self::SITE_TEXTS),
            'hide_price_unless_available' => (bool) ($s->hide_price_unless_available ?? true),
            'artwork_frame_bg' => $s->artwork_frame_bg ?? 'white',
            'message_retention_days' => $s->message_retention_days ?? null,
            'analytics_raw_retention_days' => (int) ($s->analytics_raw_retention_days ?? 90),
            'social_links' => array_values((array) json_decode($s->social_links ?? '[]', true)),
            // Só leitura: vêm do servidor (.env) e da regra de negócio
            'timezone' => config('platform.timezone'),
            'source_locale' => Locale::SOURCE,
            'fallback_locale' => 'en',
        ];
    }

    private function seoPayload(): array
    {
        $s = DB::table('site_settings')->where('id', 1)->first();
        $thumb = $s?->default_og_media_id
            ? MediaVariant::where('media_file_id', $s->default_og_media_id)->where('variant', 'og')->where('format', 'jpeg')->first()
            : null;

        return [
            'translations' => $this->texts(self::SEO_TEXTS),
            'default_og_media_id' => $s->default_og_media_id ?? null,
            'default_og_thumb' => $thumb?->url(),
            // Para o campo de imagem do painel mostrar a atual
            'default_og_media' => ($m = $s?->default_og_media_id ? MediaFile::with('variants')->find($s->default_og_media_id) : null)
                ? (new MediaResource($m))->resolve() : null,
            // Só leitura: liga em produção pelo .env (SITE_INDEXABLE=true)
            'indexable' => (bool) config('platform.site_indexable'),
        ];
    }
}
