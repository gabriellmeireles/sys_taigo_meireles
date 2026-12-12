<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Content\TranslationWriter;
use App\Http\Controllers\Controller;
use App\Http\Resources\AdminContent;
use App\Models\Locale;
use App\Models\Page;
use App\Models\PageSection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Tela 4.8 — Páginas: título, introdução, corpo (Privacidade/Termos), SEO por idioma e,
 * no Início e no Sobre, seções ordenáveis. O segmento da URL não é editável aqui.
 */
class PageController extends Controller
{
    public function __construct(private TranslationWriter $writer) {}

    public function index(): JsonResponse
    {
        $pages = Page::with('translations')->withCount('sections')->orderBy('id')->get();

        return response()->json(['data' => $pages->map(fn (Page $p) => [
            'key' => $p->page_key,
            'title' => $p->translation(Locale::SOURCE)?->title,
            'has_sections' => in_array($p->page_key, Page::WITH_SECTIONS, true),
            'sections_count' => $p->sections_count,
            'translation_states' => AdminContent::translations($p)['translation_states'],
            'updated_at' => $p->updated_at?->toIso8601String(),
        ])]);
    }

    public function show(string $key): JsonResponse
    {
        return response()->json(['data' => $this->payload($this->page($key))]);
    }

    public function update(Request $request, string $key): JsonResponse
    {
        $page = $this->page($key);
        $data = $request->validate($this->translationRules(), [
            'translations.'.Locale::SOURCE.'.title.required' => 'Informe o título da página.',
        ]);

        DB::transaction(function () use ($page, $data, $request) {
            $this->writer->save($page, $data['translations'], $request->user());
            $page->touch();
        });

        return response()->json(['data' => $this->payload($page->fresh())]);
    }

    public function storeSection(Request $request, string $key): JsonResponse
    {
        $page = $this->page($key);
        $data = $this->validateSection($request, $page);

        $section = DB::transaction(function () use ($page, $data, $request) {
            $section = $page->sections()->create($this->sectionAttributes($data) + [
                'sort_order' => (int) $page->sections()->max('sort_order') + 1,
            ]);
            $this->writer->save($section, $data['translations'] ?? [], $request->user());
            $page->touch();

            return $section;
        });

        return response()->json(['data' => $this->section($section->fresh())], 201);
    }

    public function updateSection(Request $request, string $key, int $id): JsonResponse
    {
        $page = $this->page($key);
        $section = $page->sections()->findOrFail($id);
        $data = $this->validateSection($request, $page);

        DB::transaction(function () use ($page, $section, $data, $request) {
            $section->update($this->sectionAttributes($data));
            $this->writer->save($section, $data['translations'] ?? [], $request->user());
            $page->touch();
        });

        return response()->json(['data' => $this->section($section->fresh())]);
    }

    public function destroySection(string $key, int $id): Response
    {
        $page = $this->page($key);
        $page->sections()->findOrFail($id)->delete();
        $page->touch();

        return response()->noContent();
    }

    public function orderSections(Request $request, string $key): JsonResponse
    {
        $page = $this->page($key);
        $ids = $request->validate(['ids' => ['required', 'array'], 'ids.*' => ['integer']])['ids'];

        DB::transaction(function () use ($page, $ids) {
            foreach (array_values($ids) as $i => $id) {
                $page->sections()->whereKey($id)->update(['sort_order' => $i]);
            }
            $page->touch();
        });

        return response()->json(['data' => $this->payload($page->fresh())['sections']]);
    }

    private function page(string $key): Page
    {
        return Page::where('page_key', $key)->firstOrFail();
    }

    private function translationRules(): array
    {
        $rules = ['translations' => ['required', 'array'], 'translations.'.Locale::SOURCE.'.title' => ['required', 'string', 'max:200']];
        foreach (Locale::ALL as $l) {
            $p = "translations.{$l}.";
            $rules[$p.'title'] ??= ['nullable', 'string', 'max:200'];
            $rules[$p.'intro'] = ['nullable', 'string', 'max:5000'];
            $rules[$p.'body'] = ['nullable', 'string', 'max:100000'];
            $rules[$p.'seo_title'] = ['nullable', 'string', 'max:70'];
            $rules[$p.'seo_description'] = ['nullable', 'string', 'max:170'];
            $rules[$p.'og_title'] = ['nullable', 'string', 'max:100'];
            $rules[$p.'og_description'] = ['nullable', 'string', 'max:200'];
        }

        return $rules;
    }

    private function validateSection(Request $request, Page $page): array
    {
        abort_unless(isset(PageSection::TYPES[$page->page_key]), 422, 'Esta página não tem seções.');

        $rules = [
            'section_type' => ['required', Rule::in(PageSection::TYPES[$page->page_key])],
            'is_visible' => ['boolean'],
            'artwork_id' => ['nullable', 'integer', 'exists:artworks,id', 'required_if:section_type,hero_artwork'],
            'media_file_id' => ['nullable', 'integer', Rule::exists('media_files', 'id')->where('kind', 'image'), 'required_if:section_type,image_text,wide_image,image_pair,banner'],
            'media_file_id_2' => ['nullable', 'integer', Rule::exists('media_files', 'id')->where('kind', 'image'), 'required_if:section_type,image_pair'],
            'settings' => ['nullable', 'array'],
            'settings.image_side' => ['nullable', Rule::in(['left', 'right'])],
            'settings.tone' => ['nullable', Rule::in(['light', 'dark'])],
            'settings.link_page' => ['nullable', Rule::in(PageSection::LINK_PAGES)],
            'settings.link_url' => ['nullable', 'url:http,https', 'max:500'],
            'settings.margin_top' => ['nullable', Rule::in(PageSection::MARGINS)],
            'settings.margin_bottom' => ['nullable', Rule::in(PageSection::MARGINS)],
            'translations' => ['array'],
        ];
        foreach (Locale::ALL as $l) {
            $p = "translations.{$l}.";
            $rules[$p.'heading'] = ['nullable', 'string', 'max:250'];
            $rules[$p.'body'] = ['nullable', 'string', 'max:20000'];
            $rules[$p.'attribution'] = ['nullable', 'string', 'max:200'];
            $rules[$p.'cta_label'] = ['nullable', 'string', 'max:80'];
            $rules[$p.'items'] = ['nullable', 'array', 'max:60'];
            $rules[$p.'items.*.year'] = ['nullable', 'string', 'max:20'];
            $rules[$p.'items.*.text'] = ['nullable', 'string', 'max:1000'];
        }

        return $request->validate($rules, [
            'artwork_id.required_if' => 'Escolha a obra em destaque.',
            'media_file_id.required_if' => 'Envie a imagem deste bloco.',
            'media_file_id_2.required_if' => 'Envie a segunda imagem.',
            'settings.link_url.url' => 'Informe um endereço completo, começando com https://.',
        ]);
    }

    private function sectionAttributes(array $data): array
    {
        return [
            'section_type' => $data['section_type'],
            'is_visible' => $data['is_visible'] ?? true,
            'artwork_id' => $data['section_type'] === 'hero_artwork' ? $data['artwork_id'] : null,
            'media_file_id' => $data['media_file_id'] ?? null,
            'media_file_id_2' => $data['section_type'] === 'image_pair' ? ($data['media_file_id_2'] ?? null) : null,
            'settings' => array_filter($data['settings'] ?? []) ?: null,
        ];
    }

    private function payload(Page $page): array
    {
        $page->load(['translations', 'sections.translations', 'sections.media.variants', 'sections.media2.variants', 'sections.artwork.translations']);

        return [
            'key' => $page->page_key,
            ...AdminContent::translations($page),
            'has_sections' => in_array($page->page_key, Page::WITH_SECTIONS, true),
            'section_types' => PageSection::TYPES[$page->page_key] ?? [],
            'sections' => $page->sections->map(fn ($s) => $this->section($s))->values(),
            'updated_at' => $page->updated_at?->toIso8601String(),
        ];
    }

    private function section(PageSection $s): array
    {
        $s->loadMissing(['translations', 'media.variants', 'media2.variants', 'artwork.translations']);

        return [
            'id' => $s->id,
            'section_type' => $s->section_type,
            'is_visible' => $s->is_visible,
            'sort_order' => $s->sort_order,
            'artwork' => $s->artwork ? ['id' => $s->artwork->id, 'title' => $s->artwork->title(Locale::SOURCE), 'year' => $s->artwork->year] : null,
            'media' => AdminContent::media($s->media),
            'media_2' => AdminContent::media($s->media2),
            'settings' => $s->settings ?? [],
            ...AdminContent::translations($s),
        ];
    }
}
