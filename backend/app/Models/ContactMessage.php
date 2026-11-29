<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Mensagem do formulário de contato — o único dado pessoal do sistema (docs/07 §8.7).
 * Excluída a qualquer momento pelo painel e automaticamente após a retenção (P-20).
 */
class ContactMessage extends Model
{
    public const SENT = 'sent';
    public const FAILED = 'failed';
    public const PENDING = 'pending';
    public const DISABLED = 'disabled';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_read' => 'boolean', 'read_at' => 'datetime'];
    }

    public function artwork(): BelongsTo
    {
        return $this->belongsTo(Artwork::class);
    }

    public function markRead(bool $read = true): void
    {
        $this->forceFill(['is_read' => $read, 'read_at' => $read ? ($this->read_at ?? now()) : null])->save();
    }
}
