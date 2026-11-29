<?php

namespace App\Console\Commands;

use App\Domain\Contact\ContactInbox;
use Illuminate\Console\Command;

/** P-20: apaga mensagens de contato mais antigas que a retenção (padrão 730 dias). Roda todo dia. */
class PruneContactMessages extends Command
{
    protected $signature = 'contact:prune';

    protected $description = 'Exclui mensagens de contato mais antigas que a retenção configurada';

    public function handle(ContactInbox $inbox): int
    {
        $deleted = $inbox->prune();
        $this->info("{$deleted} mensagem(ns) excluída(s).");

        return self::SUCCESS;
    }
}
