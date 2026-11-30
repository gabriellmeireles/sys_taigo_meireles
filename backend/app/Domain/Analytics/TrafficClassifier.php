<?php

namespace App\Domain\Analytics;

/**
 * Classifica a visita sem guardar nada identificável (docs/05 §6.10):
 * robô ou não, tipo de aparelho, canal de origem e domínio de referência.
 */
class TrafficClassifier
{
    private const BOT = '/bot|crawl|spider|slurp|scrapy|curl|wget|python|httpclient|axios|go-http|java\/|okhttp|headless|phantom|puppeteer|playwright|selenium|lighthouse|pagespeed|gtmetrix|pingdom|uptime|monitor|preview|facebookexternalhit|embedly|whatsapp|telegram|discord|slack|vkshare|bingpreview|yandex|baidu|ahrefs|semrush|mj12|petal|dataprovider/i';

    private const SEARCH = [
        'google.', 'bing.com', 'duckduckgo.com', 'yahoo.', 'yandex.', 'baidu.com', 'ecosia.org',
        'search.brave.com', 'startpage.com', 'qwant.com', 'naver.com', 'seznam.cz',
    ];

    private const SOCIAL = [
        'instagram.com', 'facebook.com', 'fb.me', 'm.facebook.com', 'l.facebook.com', 'lm.facebook.com',
        't.co', 'twitter.com', 'x.com', 'linkedin.com', 'lnkd.in', 'pinterest.', 'pin.it', 'tiktok.com',
        'youtube.com', 'youtu.be', 'threads.net', 'reddit.com', 'whatsapp.com', 'wa.me', 't.me',
        'bsky.app', 'behance.net', 'tumblr.com', 'vk.com',
    ];

    public function isBot(?string $userAgent): bool
    {
        $ua = trim((string) $userAgent);

        return $ua === '' || preg_match(self::BOT, $ua) === 1;
    }

    /** @return 'mobile'|'tablet'|'desktop'|'unknown' */
    public function device(?string $userAgent): string
    {
        $ua = (string) $userAgent;
        if ($ua === '') {
            return 'unknown';
        }
        if (preg_match('/iPad|Tablet|PlayBook|Silk|Kindle|(Android(?!.*Mobile))/i', $ua)) {
            return 'tablet';
        }
        if (preg_match('/Mobi|iPhone|iPod|Android|Windows Phone|BlackBerry|Opera Mini/i', $ua)) {
            return 'mobile';
        }

        return 'desktop';
    }

    /** Só o domínio, sem "www." — null quando não há referência válida. */
    public function referrerDomain(?string $referrer): ?string
    {
        $host = $referrer ? parse_url($referrer, PHP_URL_HOST) : null;
        if (! is_string($host) || $host === '') {
            return null;
        }
        $host = mb_strtolower(preg_replace('/^www\./i', '', $host));

        return mb_substr($host, 0, 120);
    }

    /**
     * Canal: campanha (UTM) > interno (mesmo site) > direto (sem referência) > busca > social > referência.
     * @param  string[]  $siteHosts  hosts do próprio site (sem www.)
     */
    public function channel(?string $referrerDomain, ?string $utmSource, ?string $utmMedium, array $siteHosts): string
    {
        if ($utmSource || $utmMedium) {
            return 'campaign';
        }
        if ($referrerDomain === null) {
            return 'direct';
        }
        if (in_array($referrerDomain, $siteHosts, true)) {
            return 'internal';
        }
        if ($this->matches($referrerDomain, self::SEARCH)) {
            return 'search';
        }
        if ($this->matches($referrerDomain, self::SOCIAL)) {
            return 'social';
        }

        return 'referral';
    }

    /** Idioma do navegador reduzido ao código de 2 letras ("pt-BR" → "pt"). */
    public function language(?string $value): ?string
    {
        $code = mb_strtolower(substr(trim((string) $value), 0, 2));

        return preg_match('/^[a-z]{2}$/', $code) ? $code : null;
    }

    private function matches(string $domain, array $list): bool
    {
        foreach ($list as $entry) {
            if (str_ends_with($entry, '.')) {
                // "google." cobre google.com, google.com.br, news.google.de...
                if (preg_match('/(^|\.)'.preg_quote($entry, '/').'/', $domain)) {
                    return true;
                }
            } elseif ($domain === $entry || str_ends_with($domain, '.'.$entry)) {
                return true;
            }
        }

        return false;
    }
}
