<?php

namespace App\Domain\Contact;

use Illuminate\Http\Request;

/**
 * Sem fornecedor externo:
 *  - campo armadilha "website", invisível para pessoas: preenchido = robô;
 *  - tempo mínimo de preenchimento: o site envia quantos milissegundos o formulário ficou
 *    aberto; robôs que postam direto não mandam o campo ou mandam valores baixos.
 * O limite por IP fica no middleware de throttle da rota.
 */
class HoneypotSpamGuard implements SpamGuard
{
    public function __construct(private int $minSeconds = 3) {}

    public function isSpam(Request $request): bool
    {
        if (trim((string) $request->input('website', '')) !== '') {
            return true;
        }

        $elapsed = $request->input('elapsed_ms');

        return ! is_numeric($elapsed) || (int) $elapsed < $this->minSeconds * 1000;
    }
}
