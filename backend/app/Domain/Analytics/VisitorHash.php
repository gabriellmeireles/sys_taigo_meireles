<?php

namespace App\Domain\Analytics;

use Illuminate\Support\Facades\Cache;

/**
 * Pseudonimização do visitante (docs/05 §6.10): SHA-256(sal do dia + IP + UA + host).
 * O sal é aleatório, vale só para o dia (fuso do site) e expira sozinho no cache;
 * sem ele não há como refazer o hash nem ligar o mesmo visitante entre dias.
 * IP e User-Agent nunca são gravados.
 */
class VisitorHash
{
    public function for(string $ip, string $userAgent, string $host): string
    {
        return hash('sha256', $this->salt().'|'.$ip.'|'.$userAgent.'|'.mb_strtolower($host), true);
    }

    private function salt(): string
    {
        $day = now(config('platform.timezone'))->toDateString();

        return Cache::remember('analytics:salt:'.$day, now()->addHours(36), fn () => bin2hex(random_bytes(32)));
    }
}
