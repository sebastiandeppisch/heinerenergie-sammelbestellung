<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps signed-in people without a group out of the internal area.
 */
class EnsureInternalUser
{
    private const string MESSAGE = 'Dieser Bereich ist nur für Mitglieder einer Initiative zugänglich.';

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->isInternal() === true) {
            return $next($request);
        }

        if ($request->is('api/*') || ($request->expectsJson() && ! $request->inertia())) {
            throw new AuthorizationException(self::MESSAGE);
        }

        // Rendered here, because the exception handler leads SPA requests back to the dashboard, which is internal too.
        return Inertia::render('Error', ['status' => 403, 'message' => self::MESSAGE, 'intendedUrl' => null])
            ->toResponse($request)
            ->setStatusCode(403);
    }
}
