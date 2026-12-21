<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureModuleAccess
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string $module): Response
    {
        $user = $request->user();

        if (! $user) {
            return redirect()->route('login');
        }

        if (! $user->is_active) {
            abort(403, 'Su cuenta está inactiva.');
        }

        if ($module === 'admin') {
            if (! $user->canAccessAdminPanel()) {
                abort(403, 'Acceso no autorizado al panel administrativo.');
            }

            return $next($request);
        }

        // Administrators and Managers have full operational access
        if ($user->hasRole(['admin', 'manager'])) {
            return $next($request);
        }

        $allowed = match ($module) {
            'pos' => $user->can('pos.view-tables'),
            'kds_kitchen' => $user->can('kds.view-kitchen'),
            'kds_bar' => $user->can('kds.view-bar'),
            'kds_any' => $user->can('kds.update-status') && ($user->can('kds.view-kitchen') || $user->can('kds.view-bar')),
            'cashier' => $user->can('pos.open-close-cash'),
            default => false,
        };

        if (! $allowed) {
            abort(403, "Acceso no autorizado al módulo [{$module}]. Su rol no tiene los permisos requeridos.");
        }

        return $next($request);
    }
}
