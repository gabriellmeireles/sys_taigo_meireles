<?php

namespace App\Http\Controllers\Admin\Auth;

use App\Domain\Admins\AdminAccounts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\LoginRequest;
use App\Http\Resources\AdminResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * Login por sessão com cookie (Sanctum, modo SPA).
 * Antes do login, o painel chama GET /sanctum/csrf-cookie.
 */
class SessionController extends Controller
{
    public function store(LoginRequest $request): AdminResource
    {
        $request->authenticate();
        $request->session()->regenerate();

        $admin = $request->user();
        $admin->forceFill(['last_login_at' => now()])->save();

        return new AdminResource($admin);
    }

    public function show(Request $request): AdminResource
    {
        return new AdminResource($request->user());
    }

    /** Minha conta: nome e e-mail. */
    public function update(Request $request, AdminAccounts $accounts): AdminResource
    {
        $admin = $request->user();
        if ($request->has('email')) {
            $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        }
        $data = $request->validate(AdminAccounts::profileRules($admin), AdminAccounts::profileMessages());

        $accounts->updateProfile($admin, $data, $admin);

        return new AdminResource($admin);
    }

    public function destroy(Request $request): Response
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }
}
