<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Corta el acceso a las pantallas que no van por la matriz de permisos sino por el
 * `.env` (config/panel.php), como en el panel del sitio municipal: hoy, Actividad.
 *
 * Uso: `->middleware('panel:actividad')`.
 */
class VerificarPanel
{
    public function handle(Request $request, Closure $next, string $pantalla): Response
    {
        abort_unless((bool) $request->user()?->puedeVerPanel($pantalla), 403);

        return $next($request);
    }
}
