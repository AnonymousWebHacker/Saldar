<?php

namespace App\Domains\Accounts\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

/**
 * Decides which company the rest of the request runs against.
 *
 * The caller names a workspace in the `company` header. A header that names
 * nothing the caller belongs to is not an error here: it is quietly overwritten
 * with the first company on the caller's membership list, so everything
 * downstream may read the header without vetting it again. Two situations skip
 * the rewrite -- an install whose membership table has not been created yet, and
 * the platform administrator arriving with no header at all (admin mode).
 */
class CompanyMiddleware
{
    public const VERIFIED_MEMBERSHIP = 'company.verified_membership';

    public function handle(Request $request, Closure $next): Response
    {
        if (! Schema::hasTable('user_company')) {
            return $next($request);
        }

        $actor = $request->user();

        if ($actor === null) {
            return $next($request);
        }

        $requested = $request->header('company');

        if (! $requested && $actor->isSuperAdmin()) {
            return $next($request);
        }

        // The bootstrap response already needs the membership list.
        if ($request->routeIs('staff.bootstrap')) {
            $company = $actor->companies->find($requested) ?? $actor->companies->first();
            if ($company !== null) {
                $request->headers->set('company', $company->id);
                $request->attributes->set(self::VERIFIED_MEMBERSHIP, [(int) $actor->id, (int) $company->id]);
            }

            return $next($request);
        }

        if ($requested && $actor->hasCompany($requested)) {
            $request->attributes->set(self::VERIFIED_MEMBERSHIP, [(int) $actor->id, (int) $requested]);

            return $next($request);
        }

        $fallback = $actor->companies()->first();
        if ($fallback !== null) {
            $request->headers->set('company', $fallback->id);
            $request->attributes->set(self::VERIFIED_MEMBERSHIP, [(int) $actor->id, (int) $fallback->id]);
        }

        return $next($request);
    }
}
