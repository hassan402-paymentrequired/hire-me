<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps money and team changes to the person who owns the business, not their staff.
 */
class EnsureBusinessOwner
{
    /**
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->hasProviderSetup()) {
            return redirect()->route('business.dashboard')
                ->with('error-toast', 'Only the business owner can do this.');
        }

        return $next($request);
    }
}
