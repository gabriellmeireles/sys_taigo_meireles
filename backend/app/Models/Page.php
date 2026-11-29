<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Página fixa do site (10, criadas pelo DDL). Só updated_at. */
class Page extends Model
{
    use HasTranslations;

    public const CREATED_AT = null;
    /** Páginas montadas por seções (blocos ordenáveis). */
    public const WITH_SECTIONS = ['home', 'about'];

    protected string $translationModel = PageTranslation::class;
    protected string $translationForeignKey = 'page_id';

    protected $guarded = ['id'];

    public function sections(): HasMany
    {
        return $this->hasMany(PageSection::class)->orderBy('sort_order')->orderBy('id');
    }
}
