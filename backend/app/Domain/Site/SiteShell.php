<?php

namespace App\Domain\Site;

/**
 * Meta dinâmica (P-16, opção C): devolve o index.html do Angular com <title>, description,
 * Open Graph, canonical, hreflang e JSON-LD já no HTML — WhatsApp, Instagram e redes sociais
 * não executam JavaScript ao montar a prévia do link. O Angular renderiza o restante.
 */
class SiteShell
{
    public function render(array $meta): string
    {
        $html = $this->template();
        $lang = $meta['locale'] ?? 'pt-BR';

        $html = preg_replace('/<html([^>]*)\blang="[^"]*"/i', '<html$1lang="'.$this->e($lang).'"', $html, 1);
        $html = preg_replace('#<title>.*?</title>#is', '<title>'.$this->e($meta['title'] ?? '').'</title>', $html, 1);

        return str_ireplace('</head>', $this->tags($meta)."\n  </head>", $html);
    }

    public function tags(array $meta): string
    {
        $tags = [];
        $tags[] = $this->metaTag('name', 'description', $meta['description'] ?? null);
        $tags[] = $this->metaTag('name', 'robots', $meta['robots'] ?? null);
        if (! empty($meta['canonical'])) {
            $tags[] = '<link rel="canonical" href="'.$this->e($meta['canonical']).'" />';
        }
        foreach ($meta['hreflang'] ?? [] as $code => $url) {
            $tags[] = '<link rel="alternate" hreflang="'.$this->e($code).'" href="'.$this->e($url).'" />';
        }
        foreach (['type', 'title', 'description', 'image', 'url', 'site_name', 'locale'] as $key) {
            $tags[] = $this->metaTag('property', "og:{$key}", $meta['og'][$key] ?? null);
        }
        if (! empty($meta['og']['image'])) {
            $tags[] = $this->metaTag('property', 'og:image:width', '1200');
            $tags[] = $this->metaTag('property', 'og:image:height', '630');
        }
        $tags[] = $this->metaTag('name', 'twitter:card', ! empty($meta['og']['image']) ? 'summary_large_image' : 'summary');
        foreach ($meta['json_ld'] ?? [] as $ld) {
            // JSON_HEX_TAG impede que um "</script>" no conteúdo feche o bloco
            $tags[] = '<script type="application/ld+json">'.json_encode($ld, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP).'</script>';
        }

        return '    '.implode("\n    ", array_filter($tags));
    }

    private function template(): string
    {
        $path = config('platform.site_index_path');
        if ($path && is_file($path)) {
            return (string) file_get_contents($path);
        }

        // Sem build do site (ex.: só a API no ar): HTML mínimo, ainda útil para prévias de link.
        return "<!doctype html>\n<html lang=\"pt-BR\">\n  <head>\n    <meta charset=\"utf-8\" />\n    <title></title>\n    <meta name=\"viewport\" content=\"width=device-width, initial-scale=1\" />\n  </head>\n  <body>\n    <tm-root></tm-root>\n  </body>\n</html>\n";
    }

    private function metaTag(string $attr, string $name, ?string $content): ?string
    {
        if ($content === null || $content === '') {
            return null;
        }

        return '<meta '.$attr.'="'.$this->e($name).'" content="'.$this->e($content).'" />';
    }

    private function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
