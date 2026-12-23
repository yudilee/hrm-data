<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureArchiveNotFrozen
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('archive.frozen', true)) {
            $message = 'Pre-Odoo Archive is frozen (data as of 31 Oct 2026). Archive imports and destructive actions are disabled.';

            if ($request->expectsJson() || $request->ajax() || $request->is('api/*')) {
                return response()->json([
                    'success' => false,
                    'error' => 'archive_frozen',
                    'message' => $message,
                ], 403);
            }

            return redirect()->back()->with('error', $message);
        }

        return $next($request);
    }
}
