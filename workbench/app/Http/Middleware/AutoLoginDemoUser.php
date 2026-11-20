<?php

declare(strict_types=1);

namespace Workbench\App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;
use Workbench\App\Models\User;

/**
 * Demo-only convenience: the workbench app has no registration flow, so sign
 * the seeded demo analyst in automatically. This middleware is never part of
 * the distributed plugin.
 */
final class AutoLoginDemoUser
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::check()) {
            $user = User::query()->first();

            if ($user instanceof User) {
                Auth::login($user);
            }
        }

        return $next($request);
    }
}
