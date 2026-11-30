<?php

namespace App\Domain\Site;

use App\Models\Locale;
use Illuminate\Support\Facades\DB;

/**
 * Configurações públicas e textos de página (site_settings, contact_settings, pages).
 * Nada aqui é dado pessoal: o e-mail destinatário do formulário NÃO sai da API.
 */
class SiteContent
{
    public function __construct(private PublicRoutes $routes) {}

    /** Textos globais por idioma (site_setting_translations), com fallback ao de origem. */
    public function texts(string $locale): array
    {
        $rows = DB::table('site_setting_translations')->where('site_setting_id', 1)->get()->keyBy('locale_code');
        $row = $rows[$locale] ?? null;
        $source = $rows[Locale::SOURCE] ?? null;
        // Campo a campo: o que estiver vazio no idioma pedido vem do português
        $pick = fn (string $f) => (($row->{$f} ?? '') !== '') ? $row->{$f} : ($source->{$f} ?? null);

        return [
            'site_name' => $pick('site_name') ?? 'Taigo Meireles',
            // Guardado sem espaço nas pontas (o formulário apara); o espaço antes é sempre posto aqui
            'seo_title_suffix' => ' '.ltrim($pick('seo_title_suffix') ?? '— Taigo Meireles'),
            'default_seo_description' => $pick('default_seo_description'),
            'footer_tagline' => $pick('footer_tagline'),
            'sold_notice' => $pick('sold_notice'),
            'reserved_notice' => $pick('reserved_notice'),
            'price_on_request_label' => $pick('price_on_request_label'),
        ];
    }

    public function settings(): object
    {
        return DB::table('site_settings')->where('id', 1)->first() ?? (object) [];
    }

    /** Canais de contato públicos e mensagens pré-preenchidas por idioma. */
    public function contact(): array
    {
        $c = DB::table('contact_settings')->where('id', 1)->first();
        $messages = DB::table('contact_setting_translations')->where('contact_setting_id', 1)->get()->keyBy('locale_code');

        $byLocale = [];
        foreach ($this->routes->locales() as $code) {
            $m = $messages[$code] ?? $messages[Locale::SOURCE] ?? null;
            $byLocale[$code] = [
                'whatsapp_general_message' => $m->whatsapp_general_message ?? null,
                'whatsapp_artwork_message' => $m->whatsapp_artwork_message ?? null,
                'instagram_copy_text' => $m->instagram_copy_text ?? null,
            ];
        }

        return [
            'whatsapp_number' => $c->whatsapp_number ?? null,
            'instagram_username' => $c->instagram_username ?? null,
            'instagram_url' => $c->instagram_url ?? (isset($c->instagram_username) ? "https://www.instagram.com/{$c->instagram_username}/" : null),
            'public_email' => $c->public_email ?? null,
            'public_phone' => $c->public_phone ?? null,
            'studio_city' => $c->studio_city ?? null,
            'messages' => $byLocale,
        ];
    }

    /** Página fixa no idioma (título, introdução, corpo, SEO). */
    public function page(string $key, string $locale): ?array
    {
        $rows = DB::table('page_translations as t')
            ->join('pages as p', 'p.id', '=', 't.page_id')
            ->where('p.page_key', $key)
            ->get(['t.*'])->keyBy('locale_code');
        $row = $rows[$locale] ?? $rows[Locale::SOURCE] ?? null;
        if (! $row) {
            return null;
        }
        // Campo ainda vazio no idioma (tradução pendente): usa o do idioma de origem (P-11)
        $source = $rows[Locale::SOURCE] ?? null;
        foreach (['title', 'intro', 'body'] as $field) {
            if (($row->{$field} ?? null) === null || trim((string) $row->{$field}) === '') {
                $row->{$field} = $source?->{$field};
            }
        }

        return [
            'key' => $key,
            'title' => $row->title,
            'intro' => $row->intro,
            'body' => $row->body,
            'seo_title' => $row->seo_title,
            'seo_description' => $row->seo_description,
            'og_title' => $row->og_title,
            'og_description' => $row->og_description,
            'og_image_media_id' => $row->og_image_media_id,
            'updated_at' => DB::table('pages')->where('page_key', $key)->value('updated_at'),
        ];
    }

    /**
     * Seções visíveis de uma página (Início/Sobre), na ordem do painel.
     * @return array<int, array<string, mixed>>
     */
    public function sections(string $pageKey, string $locale): array
    {
        $sections = DB::table('page_sections as s')
            ->join('pages as p', 'p.id', '=', 's.page_id')
            ->where('p.page_key', $pageKey)
            ->where('s.is_visible', true)
            ->orderBy('s.sort_order')->orderBy('s.id')
            ->get(['s.*']);
        if ($sections->isEmpty()) {
            return [];
        }

        $translations = DB::table('page_section_translations')
            ->whereIn('page_section_id', $sections->pluck('id'))
            ->get()->groupBy('page_section_id');

        return $sections->map(function ($s) use ($translations, $locale) {
            $rows = ($translations[$s->id] ?? collect())->keyBy('locale_code');
            $t = $rows[$locale] ?? $rows[Locale::SOURCE] ?? null;

            return [
                'id' => $s->id,
                'type' => $s->section_type,
                'artwork_id' => $s->artwork_id,
                'media_file_id' => $s->media_file_id,
                'media_file_id_2' => $s->media_file_id_2,
                'settings' => $s->settings ? json_decode($s->settings, true) : [],
                'heading' => $t->heading ?? null,
                'body' => $t->body ?? null,
                'attribution' => $t->attribution ?? null,
                'cta_label' => $t->cta_label ?? null,
                'items' => isset($t->items) ? json_decode($t->items, true) : null,
            ];
        })->all();
    }

    public function heroArtworkId(): ?int
    {
        $id = DB::table('page_sections as s')
            ->join('pages as p', 'p.id', '=', 's.page_id')
            ->where('p.page_key', 'home')->where('s.section_type', 'hero_artwork')->where('s.is_visible', true)
            ->whereNotNull('s.artwork_id')
            ->orderBy('s.sort_order')->value('s.artwork_id');

        return $id ? (int) $id : null;
    }

    /** Obra da imagem de compartilhamento padrão, quando não há outra. */
    public function defaultOgMediaId(): ?int
    {
        return $this->settings()->default_og_media_id ?? null;
    }
}
