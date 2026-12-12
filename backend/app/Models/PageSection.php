<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Bloco do Início ou do Sobre. Ocultar (is_visible) não é rascunho (S-14). */
class PageSection extends Model
{
    use HasTranslations;

    public const CREATED_AT = null;

    /** Tipos permitidos por página. */
    public const TYPES = [
        'home' => ['hero_artwork', 'manifesto', 'intro', 'banner'],
        'about' => ['text', 'image_text', 'quote', 'wide_image', 'image_pair', 'timeline'],
    ];

    /** Páginas do site que o botão do banner pode abrir (settings.link_page). */
    public const LINK_PAGES = ['gallery', 'available', 'exhibitions', 'studio', 'press', 'about', 'contact'];

    /** Margem acima/abaixo do banner (settings.margin_top/bottom); vazio = a normal das seções. */
    public const MARGINS = ['none', 'small', 'large'];

    protected string $translationModel = PageSectionTranslation::class;
    protected string $translationForeignKey = 'page_section_id';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_visible' => 'boolean', 'settings' => 'array'];
    }

    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class);
    }

    public function artwork(): BelongsTo
    {
        return $this->belongsTo(Artwork::class);
    }

    public function media(): BelongsTo
    {
        return $this->belongsTo(MediaFile::class, 'media_file_id');
    }

    public function media2(): BelongsTo
    {
        return $this->belongsTo(MediaFile::class, 'media_file_id_2');
    }
}
