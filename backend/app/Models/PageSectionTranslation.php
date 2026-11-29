<?php

namespace App\Models;

class PageSectionTranslation extends Translation
{
    protected $table = 'page_section_translations';

    protected function casts(): array
    {
        return parent::casts() + ['items' => 'array'];
    }
}
