<?php

namespace App\Console\Commands;

use App\Domain\Content\TranslationWriter;
use App\Models\Artwork;
use App\Models\Exhibition;
use App\Models\Locale;
use App\Models\MediaFile;
use App\Models\Page;
use App\Models\PressItem;
use App\Models\StudioItem;
use App\Models\YoutubeVideo;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Conteúdo de exemplo para ver o site completo no desenvolvimento (textos fictícios,
 * imagens reaproveitadas das obras de teste). Só roda em ambiente local; textos em
 * português, EN/ES saem pela tradução automática na fila.
 */
class SeedSampleContent extends Command
{
    protected $signature = 'dev:sample-content {--fresh : apaga o conteúdo de exemplo anterior}';

    protected $description = 'Cria conteúdo de exemplo (Sobre, Início, exposições, ateliê, imprensa) para desenvolvimento';

    private const VIDEO = 'https://www.youtube.com/watch?v=aqz-KE-bpKQ';

    public function handle(TranslationWriter $writer): int
    {
        if (! app()->environment('local')) {
            $this->error('Somente no ambiente local.');

            return self::FAILURE;
        }

        $media = MediaFile::where('kind', 'image')->where('processing_status', 'ready')->orderBy('id')->pluck('id')->all();
        $artworks = Artwork::orderBy('sort_order')->orderBy('id')->pluck('id')->all();
        if (count($media) < 3 || count($artworks) < 3) {
            $this->error('Importe as obras de teste antes (bash scripts/import-dev-artworks.sh).');

            return self::FAILURE;
        }
        $img = fn (int $i) => $media[$i % count($media)];

        if ($this->option('fresh')) {
            DB::table('page_sections')->delete();
            Exhibition::query()->delete();
            StudioItem::query()->delete();
            PressItem::query()->delete();
        }

        DB::transaction(function () use ($writer, $img, $artworks) {
            $this->about($writer, $img);
            $this->home($writer, $artworks);
            $this->exhibitions($writer, $img, $artworks);
            $this->studio($writer, $img);
            $this->press($writer, $img);
            $this->legal($writer);
        });

        $this->info('Conteúdo de exemplo criado. As traduções EN/ES seguem pela fila.');

        return self::SUCCESS;
    }

    private function about(TranslationWriter $writer, callable $img): void
    {
        $page = Page::where('page_key', 'about')->firstOrFail();
        $writer->save($page, [Locale::SOURCE => [
            'title' => 'Sobre',
            'intro' => 'Taigo Meireles é pintor. Suas séries partem da literatura, do cinema e da memória para pensar o olhar.',
        ]]);

        $sections = [
            ['image_text', ['image_side' => 'left'], $img(0), null, [
                'heading' => 'Biografia',
                'body' => "Nascido no interior de Minas Gerais, começou a pintar ainda criança, copiando as capas dos livros da biblioteca da escola.\n\nHoje vive e trabalha em São Paulo, onde mantém o ateliê. (Texto de exemplo.)",
            ]],
            ['timeline', null, null, null, [
                'heading' => 'Trajetória',
                'items' => [
                    ['year' => '2012', 'text' => 'Primeira exposição individual, em Belo Horizonte.'],
                    ['year' => '2016', 'text' => 'Início da série Literatura.'],
                    ['year' => '2019', 'text' => 'Série Ecrã, sobre cinema e memória.'],
                    ['year' => '2024', 'text' => 'Residência artística em Lisboa.'],
                ],
            ]],
            ['image_pair', null, $img(1), $img(2), ['body' => 'Detalhes do processo no ateliê.']],
            ['quote', null, null, null, [
                'body' => 'Pinto para entender o que vi antes de saber nomear.',
                'attribution' => 'Taigo Meireles',
            ]],
            ['text', null, null, null, [
                'heading' => 'Processo criativo',
                'body' => "Cada série começa com um livro ou um filme. A partir dele, surgem desenhos, depois estudos em pequeno formato e, por fim, as telas.\n\nA cor vem primeiro; a figura aparece depois.",
            ]],
            ['wide_image', null, $img(3), null, ['body' => 'O ateliê em São Paulo.']],
        ];
        $this->sections($writer, $page, $sections);
    }

    /** Texto de exemplo (o texto real vem do advogado — P-25). */
    private function legal(TranslationWriter $writer): void
    {
        $writer->save(Page::where('page_key', 'privacy')->firstOrFail(), [Locale::SOURCE => [
            'title' => 'Política de Privacidade',
            'intro' => 'Texto de exemplo para o desenvolvimento. O texto definitivo será fornecido pelo jurídico.',
            'body' => "## Quem somos\nEste site apresenta as obras de Taigo Meireles.\n\n## Formulário de contato\nGuardamos nome, e-mail, telefone (opcional) e a mensagem para responder ao seu contato.\n- As mensagens são excluídas após 24 meses.\n- Você pode pedir a exclusão a qualquer momento.\n\n## Métricas\nContamos visitas sem cookies e sem guardar o endereço IP.\n\n## Vídeos e Instagram\nVídeos do YouTube só são carregados depois do seu clique.",
        ]]);
    }

    private function home(TranslationWriter $writer, array $artworks): void
    {
        $page = Page::where('page_key', 'home')->firstOrFail();
        $this->sections($writer, $page, [
            ['hero_artwork', ['tone' => 'light'], null, null, [], $artworks[1]],
            ['manifesto', null, null, null, ['body' => 'A pintura é o tempo que a gente leva para olhar.', 'attribution' => 'Taigo Meireles']],
        ]);
    }

    private function sections(TranslationWriter $writer, Page $page, array $sections): void
    {
        $page->sections()->delete();
        foreach ($sections as $i => $s) {
            [$type, $settings, $m1, $m2, $texts] = $s;
            $section = $page->sections()->create([
                'section_type' => $type, 'sort_order' => $i, 'is_visible' => true, 'settings' => $settings,
                'media_file_id' => $m1, 'media_file_id_2' => $m2, 'artwork_id' => $s[5] ?? null,
            ]);
            $writer->save($section, [Locale::SOURCE => $texts]);
        }
    }

    private function exhibitions(TranslationWriter $writer, callable $img, array $artworks): void
    {
        $today = now(config('platform.timezone'))->startOfDay();
        $list = [
            ['Horizontes interiores', 'Pinacoteca do Estado', 'São Paulo', 'BR', $today->copy()->subDays(20), $today->copy()->addDays(40), 0,
                'Pinturas recentes das séries Ecrã e Literatura.'],
            ['Ecrã', 'Galeria Quadrado Azul', 'Porto', 'PT', $today->copy()->addDays(60), $today->copy()->addDays(120), 2,
                'A série completa pela primeira vez em Portugal.'],
            ['Personagens', 'Museu de Arte da Pampulha', 'Belo Horizonte', 'BR', $today->copy()->subYear(), $today->copy()->subYear()->addDays(45), 4,
                'Retratos de figuras da literatura.'],
            ['Primeiras telas', 'Centro Cultural', 'Belo Horizonte', 'BR', $today->copy()->subYears(3), $today->copy()->subYears(3)->addDays(30), 5,
                'Exposição individual de estreia.'],
        ];
        foreach ($list as [$title, $venue, $city, $country, $start, $end, $i, $summary]) {
            Exhibition::whereHas('translations', fn ($q) => $q->where('title', $title))->delete();
            $e = Exhibition::create([
                'start_date' => $start->toDateString(), 'end_date' => $end->toDateString(),
                'venue_name' => $venue, 'city' => $city, 'country_code' => $country,
                'venue_url' => 'https://example.com', 'cover_media_id' => $img($i),
                'youtube_video_id' => $i === 0 ? YoutubeVideo::idFromUrl(self::VIDEO) : null,
            ]);
            $e->images()->sync([$img($i) => ['sort_order' => 0], $img($i + 1) => ['sort_order' => 1], $img($i + 2) => ['sort_order' => 2]]);
            $e->artworks()->sync(collect(array_slice($artworks, $i, 3))->mapWithKeys(fn ($id, $k) => [$id => ['sort_order' => $k]])->all());
            $writer->save($e, [Locale::SOURCE => [
                'title' => $title, 'summary' => $summary,
                'description' => "{$summary}\n\nTexto de exemplo da exposição: curadoria, período e obras apresentadas.",
            ]]);
        }
    }

    private function studio(TranslationWriter $writer, callable $img): void
    {
        StudioItem::query()->delete();
        $items = [
            ['photo', 'space', 'wide', $img(6), 'A luz da manhã no ateliê.'],
            ['photo', 'process', 'tall', $img(7), 'Estudo em pequeno formato.'],
            ['photo', 'process', 'normal', $img(8), 'Camadas de cor.'],
            ['video', 'backstage', 'wide', null, 'Montagem de exposição.'],
            ['photo', 'backstage', 'normal', $img(3), 'Tela pronta para a viagem.'],
        ];
        foreach ($items as $i => [$type, $theme, $layout, $media, $caption]) {
            $item = StudioItem::create([
                'item_type' => $type, 'theme' => $theme, 'layout_hint' => $layout, 'sort_order' => $i,
                'media_file_id' => $media, 'youtube_video_id' => $type === 'video' ? YoutubeVideo::idFromUrl(self::VIDEO) : null,
            ]);
            $writer->save($item, [Locale::SOURCE => ['caption' => $caption]]);
        }
    }

    private function press(TranslationWriter $writer, callable $img): void
    {
        PressItem::query()->delete();
        // PDF mínimo de exemplo (kit de imprensa)
        $uuid = (string) Str::uuid();
        $path = sprintf('documents/%s/%s.pdf', substr($uuid, 0, 2), $uuid);
        $pdf = "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 595 842]>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";
        Storage::disk('local')->put($path, $pdf);
        $doc = MediaFile::create([
            'uuid' => $uuid, 'kind' => 'document', 'disk' => 'local', 'original_path' => $path,
            'original_filename' => 'Biografia Taigo Meireles.pdf', 'mime_type' => 'application/pdf',
            'size_bytes' => strlen($pdf), 'checksum_sha256' => hash('sha256', $pdf), 'processing_status' => 'ready',
        ]);

        $items = [
            ['article', 'Folha de S.Paulo', '2025-10-12', 'https://example.com/materia', null, null, $img(1), false,
                'O pintor que lê antes de pintar', 'Matéria sobre a série Literatura e o processo do artista.'],
            ['interview', 'Rádio Cultura', '2025-06-03', null, self::VIDEO, null, null, false,
                'Entrevista: a cor vem primeiro', 'Conversa sobre a série Ecrã.'],
            ['link', 'Revista Arte', '2024-03-20', 'https://example.com/revista', null, null, $img(4), false,
                'Cinco artistas para acompanhar', 'Lista de novos nomes da pintura brasileira.'],
            ['document', null, null, null, null, $doc->id, null, true,
                'Biografia curta', 'Texto de apresentação para jornalistas.'],
        ];
        foreach ($items as [$type, $outlet, $date, $url, $video, $docId, $cover, $kit, $title, $summary]) {
            $item = PressItem::create([
                'item_type' => $type, 'outlet_name' => $outlet, 'published_on' => $date, 'external_url' => $url,
                'youtube_video_id' => YoutubeVideo::idFromUrl($video), 'document_media_id' => $docId,
                'document_locale' => $docId ? Locale::SOURCE : null, 'cover_media_id' => $cover, 'is_press_kit' => $kit,
            ]);
            $writer->save($item, [Locale::SOURCE => ['title' => $title, 'summary' => $summary]]);
        }
    }
}
