<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Contact\ContactInbox;
use App\Http\Controllers\Controller;
use App\Models\ContactMessage;
use App\Models\Locale;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Caixa de entrada (tela 4.4). Respostas são feitas fora do sistema (S-11). */
class MessageController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $f = $request->validate([
            'status' => ['nullable', Rule::in(['all', 'unread', 'read'])],
            'q' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $page = ContactMessage::query()
            ->with('artwork.translations')
            ->when(($f['status'] ?? 'all') !== 'all', fn ($q) => $q->where('is_read', ($f['status'] ?? null) === 'read'))
            ->when($f['q'] ?? null, function ($q, $term) {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('message', 'like', $like));
            })
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(30);

        return response()->json([
            'data' => collect($page->items())->map(fn ($m) => $this->summary($m))->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function unreadCount(): JsonResponse
    {
        return response()->json(['data' => ['unread' => ContactMessage::where('is_read', false)->count()]]);
    }

    /** Abrir marca como lida automaticamente. */
    public function show(ContactMessage $message): JsonResponse
    {
        if (! $message->is_read) {
            $message->markRead();
        }

        return response()->json(['data' => $this->detail($message->load('artwork.translations'))]);
    }

    public function update(Request $request, ContactMessage $message): JsonResponse
    {
        $data = $request->validate(['is_read' => ['required', 'boolean']]);
        $message->markRead((bool) $data['is_read']);

        return response()->json(['data' => $this->detail($message->load('artwork.translations'))]);
    }

    /** Ações em lote: marcar lidas / não lidas / excluir. */
    public function bulk(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['integer'],
            'action' => ['required', Rule::in(['read', 'unread', 'delete'])],
        ]);

        $query = ContactMessage::whereKey($data['ids']);
        $affected = match ($data['action']) {
            'read' => $query->where('is_read', false)->update(['is_read' => true, 'read_at' => now()]),
            'unread' => $query->update(['is_read' => false, 'read_at' => null]),
            'delete' => $query->delete(),
        };

        return response()->json(['data' => ['affected' => $affected]]);
    }

    /** Exclusão definitiva (S-13). */
    public function destroy(ContactMessage $message): Response
    {
        $message->delete();

        return response()->noContent();
    }

    public function resend(ContactMessage $message, ContactInbox $inbox): JsonResponse
    {
        $inbox->resend($message);

        return response()->json(['data' => $this->detail($message->refresh()->load('artwork.translations'))]);
    }

    private function summary(ContactMessage $m): array
    {
        return [
            'id' => $m->id,
            'name' => $m->name,
            'email' => $m->email,
            'excerpt' => Str::limit(preg_replace('/\s+/', ' ', $m->message), 140),
            'artwork_title' => $m->artwork?->title(Locale::SOURCE),
            'locale' => $m->locale_code,
            'is_read' => $m->is_read,
            'has_mail_problem' => $m->notification_status === ContactMessage::FAILED || $m->auto_reply_status === ContactMessage::FAILED,
            'created_at' => $m->created_at?->toIso8601String(),
        ];
    }

    private function detail(ContactMessage $m): array
    {
        $artwork = $m->artwork;
        $slug = $artwork?->translation(Locale::SOURCE)?->slug;

        return [
            ...$this->summary($m),
            'phone' => $m->phone,
            'message' => $m->message,
            'artwork' => $artwork ? [
                'id' => $artwork->id,
                'title' => $artwork->title(Locale::SOURCE),
                'year' => $artwork->year,
                'site_url' => $slug ? config('platform.site_url').app(\App\Domain\Site\PublicRoutes::class)->artworkPath($slug, Locale::SOURCE) : null,
            ] : null,
            'source_path' => $m->source_path,
            'read_at' => $m->read_at?->toIso8601String(),
            'notification_status' => $m->notification_status,
            'auto_reply_status' => $m->auto_reply_status,
            'last_mail_error' => $m->last_mail_error,
        ];
    }
}
