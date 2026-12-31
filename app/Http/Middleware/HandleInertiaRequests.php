<?php

namespace App\Http\Middleware;

use App\Services\Keyboard\KeyboardShortcutService;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role,
                ] : null,
                'is_super' => $user ? $user->isSuperAdmin() : false,
                'permissions' => $user && !$user->isSuperAdmin() ? $user->permissionSlugs() : [],
            ],
            'flash' => [
                'message' => fn () => $request->session()->get('message'),
                'error' => fn () => $request->session()->get('error'),
                'success' => fn () => $request->session()->get('success'),
            ],
            'csrf_token' => fn () => csrf_token(),
            'keyboard' => fn () => app(KeyboardShortcutService::class)->shared(),
        ];
    }
}
