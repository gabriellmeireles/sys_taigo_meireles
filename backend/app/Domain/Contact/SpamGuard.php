<?php

namespace App\Domain\Contact;

use Illuminate\Http\Request;

/**
 * Proteção anti-spam do formulário (P-21: começar sem fornecedor).
 * Interface para trocar depois por um desafio invisível (Turnstile, hCaptcha…) sem mexer no domínio.
 */
interface SpamGuard
{
    /** true quando o envio parece de robô (o envio é descartado em silêncio). */
    public function isSpam(Request $request): bool;
}
