<?php

namespace App\Domain\Localization;

use App\Models\Artwork;
use App\Models\Category;
use App\Models\Exhibition;
use App\Models\Page;
use App\Models\PageSection;
use App\Models\PressItem;
use App\Models\StudioItem;
use App\Models\Series;
use App\Models\Technique;
use InvalidArgumentException;

/**
 * O que é traduzível e como. "auto" = recebe tradução automática.
 * Nomes de séries, técnicas e categorias são traduzidos à mão (LibreTranslate não
 * tem glossário e erra termos técnicos — decisão da P-28).
 */
final class TranslatableTypes
{
    /**
     * model/table/fk: onde fica; fields: o que é traduzido; title: coluna que identifica o item
     * nas listas (e que não pode ficar vazia quando title_required); slug: gera slug por idioma
     * a partir do título; audit: colunas de rastreio existentes na tabela; json: campos JSON
     * com textos traduzíveis dentro (campo => chave do texto em cada item).
     */
    public const TYPES = [
        'artwork' => [
            'model' => Artwork::class,
            'table' => 'artwork_translations',
            'fk' => 'artwork_id',
            'label' => 'Obra',
            'auto' => true,
            'fields' => ['title', 'description', 'dimensions_note', 'seo_title', 'seo_description', 'og_title', 'og_description'],
            'title' => 'title',
            'slug' => true,
            'slug_max' => 220,
            'audit' => ['translated_at', 'reviewed_at', 'reviewed_by_admin_id'],
        ],
        'series' => [
            'model' => Series::class, 'table' => 'series_translations', 'fk' => 'series_id', 'label' => 'Série',
            'auto' => false, 'fields' => ['name'], 'title' => 'name', 'slug' => true, 'slug_max' => 180, 'audit' => [],
        ],
        'technique' => [
            'model' => Technique::class, 'table' => 'technique_translations', 'fk' => 'technique_id', 'label' => 'Técnica',
            'auto' => false, 'fields' => ['name'], 'title' => 'name', 'slug' => true, 'slug_max' => 180, 'audit' => [],
        ],
        'category' => [
            'model' => Category::class, 'table' => 'category_translations', 'fk' => 'category_id', 'label' => 'Categoria',
            'auto' => false, 'fields' => ['name'], 'title' => 'name', 'slug' => true, 'slug_max' => 180, 'audit' => [],
        ],
        'exhibition' => [
            'model' => Exhibition::class, 'table' => 'exhibition_translations', 'fk' => 'exhibition_id', 'label' => 'Exposição',
            'auto' => true,
            'fields' => ['title', 'summary', 'description', 'location_note', 'seo_title', 'seo_description', 'og_title', 'og_description'],
            'title' => 'title', 'slug' => true, 'slug_max' => 220, 'audit' => ['translated_at', 'reviewed_at'],
        ],
        // Páginas: o segmento da URL (slug) é fixo e nunca é regerado pela tradução
        'page' => [
            'model' => Page::class, 'table' => 'page_translations', 'fk' => 'page_id', 'label' => 'Página',
            'auto' => true,
            'fields' => ['title', 'intro', 'body', 'seo_title', 'seo_description', 'og_title', 'og_description'],
            'title' => 'title', 'slug' => false, 'audit' => ['translated_at', 'reviewed_at'],
        ],
        'page_section' => [
            'model' => PageSection::class, 'table' => 'page_section_translations', 'fk' => 'page_section_id', 'label' => 'Seção de página',
            'auto' => true, 'fields' => ['heading', 'body', 'attribution', 'cta_label'], 'json' => ['items' => 'text'],
            'title' => 'heading', 'title_required' => false, 'slug' => false, 'audit' => [],
        ],
        'studio_item' => [
            'model' => StudioItem::class, 'table' => 'studio_item_translations', 'fk' => 'studio_item_id', 'label' => 'Ateliê',
            'auto' => true, 'fields' => ['title', 'caption'],
            'title' => 'caption', 'title_required' => false, 'slug' => false, 'audit' => [],
        ],
        'press_item' => [
            'model' => PressItem::class, 'table' => 'press_item_translations', 'fk' => 'press_item_id', 'label' => 'Imprensa',
            'auto' => true, 'fields' => ['title', 'summary'], 'title' => 'title', 'slug' => false, 'audit' => [],
        ],
    ];

    public static function get(string $type): array
    {
        return self::TYPES[$type] ?? throw new InvalidArgumentException("Tipo traduzível desconhecido: {$type}");
    }

    public static function typeOf(object $model): string
    {
        foreach (self::TYPES as $type => $def) {
            if ($model instanceof $def['model']) {
                return $type;
            }
        }

        throw new InvalidArgumentException('Modelo não traduzível: '.$model::class);
    }
}
