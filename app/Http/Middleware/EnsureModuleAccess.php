<?php

namespace App\Http\Middleware;

use App\Enums\Module;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets a signed-in user into a module's screens only when the module is on
 * their list; everyone else lands back on the hub.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class EnsureModuleAccess
{
    public function handle(Request $request, Closure $next, string $module): Response
    {
        if ($request->user()?->hasModule(Module::from($module))) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            abort(Response::HTTP_FORBIDDEN);
        }

        return redirect()->route('home');
    }
}
