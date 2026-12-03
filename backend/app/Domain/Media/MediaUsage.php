<?php

namespace App\Domain\Media;

use Illuminate\Support\Facades\DB;

/**
 * Onde cada arquivo da biblioteca é usado (tela 4.12: "Usado em: Obra X, Exposição Y").
 * Uma mídia em uso não pode ser excluída.
 */
class MediaUsage
{
    /**
     * Referências: [tabela, coluna, tipo, como achar o título e o link].
     * O título vem sempre do português (idioma de origem).
     */
    private function sources(): array
    {
        return [
            ['artwork_images', 'media_file_id', 'Obra', 'artwork_id', 'artwork'],
            ['artwork_translations', 'og_image_media_id', 'Obra (imagem ao compartilhar)', 'artwork_id', 'artwork'],
            ['exhibitions', 'cover_media_id', 'Exposição (capa)', 'id', 'exhibition'],
            ['exhibition_images', 'media_file_id', 'Exposição (galeria)', 'exhibition_id', 'exhibition'],
            ['exhibition_translations', 'og_image_media_id', 'Exposição (imagem ao compartilhar)', 'exhibition_id', 'exhibition'],
            ['studio_items', 'media_file_id', 'Ateliê', 'id', 'studio'],
            ['press_items', 'cover_media_id', 'Imprensa (capa)', 'id', 'press'],
            ['press_items', 'document_media_id', 'Imprensa (PDF)', 'id', 'press'],
            ['page_sections', 'media_file_id', 'Página (seção)', 'page_id', 'page'],
            ['page_sections', 'media_file_id_2', 'Página (seção)', 'page_id', 'page'],
            ['page_translations', 'og_image_media_id', 'Página (imagem ao compartilhar)', 'page_id', 'page'],
            ['series', 'cover_media_id', 'Série (capa)', 'id', 'series'],
            ['series_translations', 'og_image_media_id', 'Série (imagem ao compartilhar)', 'series_id', 'series'],
            ['site_settings', 'default_og_media_id', 'SEO (imagem padrão)', 'id', 'seo'],
        ];
    }

    /** @return array<int, array{type: string, title: string, link: string|null}> */
    public function of(int $mediaId): array
    {
        $out = [];
        foreach ($this->sources() as [$table, $column, $label, $ownerColumn, $kind]) {
            $owners = DB::table($table)->where($column, $mediaId)->distinct()->pluck($ownerColumn);
            foreach ($owners as $ownerId) {
                $out[] = ['type' => $label, ...$this->describe($kind, (int) $ownerId)];
            }
        }

        // A mesma obra pode aparecer duas vezes (imagem e imagem social): uma linha por tipo basta
        return array_values(array_unique($out, SORT_REGULAR));
    }

    /** Quantas referências cada mídia tem (para a grade). @return array<int, int> */
    public function counts(array $mediaIds): array
    {
        $counts = array_fill_keys($mediaIds, 0);
        if (! $mediaIds) {
            return $counts;
        }
        foreach ($this->sources() as [$table, $column]) {
            $rows = DB::table($table)->whereIn($column, $mediaIds)->groupBy($column)->selectRaw("{$column} AS m, COUNT(*) AS n")->get();
            foreach ($rows as $r) {
                $counts[(int) $r->m] += (int) $r->n;
            }
        }

        return $counts;
    }

    /** Onde uma mídia pode ser usada (filtro "Onde é usado" da tela 4.12). */
    public const PLACES = ['artwork', 'exhibition', 'studio', 'press', 'page', 'series', 'seo'];

    /** Subconsulta "está em uso" para filtrar a lista; com $place, só naquele tipo de lugar. */
    public function usedIdsQuery(?string $place = null): \Illuminate\Database\Query\Builder
    {
        $query = null;
        foreach ($this->sources() as [$table, $column, , , $kind]) {
            if ($place !== null && $kind !== $place) {
                continue;
            }
            $q = DB::table($table)->select("{$column} as id")->whereNotNull($column);
            $query = $query ? $query->union($q) : $q;
        }

        return DB::query()->fromSub($query, 'used')->select('id');
    }

    private function describe(string $kind, int $id): array
    {
        $title = fn (string $table, string $fk, string $col = 'title') => DB::table($table)->where($fk, $id)
            ->where('locale_code', 'pt-BR')->value($col);

        return match ($kind) {
            'artwork' => ['title' => $title('artwork_translations', 'artwork_id') ?? "Obra #{$id}", 'link' => "/obras/{$id}"],
            'exhibition' => ['title' => $title('exhibition_translations', 'exhibition_id') ?? "Exposição #{$id}", 'link' => "/exposicoes/{$id}"],
            'studio' => ['title' => $title('studio_item_translations', 'studio_item_id', 'caption') ?: 'Item do ateliê', 'link' => '/atelie'],
            'press' => ['title' => $title('press_item_translations', 'press_item_id') ?? "Imprensa #{$id}", 'link' => "/imprensa/{$id}"],
            'page' => ['title' => $title('page_translations', 'page_id') ?? 'Página', 'link' => ($key = DB::table('pages')->where('id', $id)->value('page_key')) ? "/paginas/{$key}" : null],
            'series' => ['title' => DB::table('series_translations')->where('series_id', $id)->where('locale_code', 'pt-BR')->value('name') ?? 'Série', 'link' => '/series'],
            'seo' => ['title' => 'Imagem padrão ao compartilhar', 'link' => '/seo'],
            default => ['title' => '—', 'link' => null],
        };
    }
}
