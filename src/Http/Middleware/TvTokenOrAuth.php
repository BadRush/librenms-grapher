<?php

declare(strict_types=1);

namespace BadRush\Grapher\Http\Middleware;

use BadRush\Grapher\Models\GrapherDashboard;
use BadRush\Grapher\Policies\GrapherDashboardPolicy;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

final class TvTokenOrAuth
{
    public function __construct(
        private readonly GrapherDashboardPolicy $policy,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $routeDashboard = $request->route('dashboard');
        $dashboard = $routeDashboard instanceof GrapherDashboard
            ? $routeDashboard
            : (is_string($routeDashboard)
                ? GrapherDashboard::query()->where('slug', $routeDashboard)->first()
                : null);

        if (! $dashboard instanceof GrapherDashboard) {
            abort(404);
        }

        $user = Auth::user();
        if ($user !== null && $this->policy->view($user, $dashboard)) {
            return $next($request);
        }

        $rawToken = $request->query('token');
        if (! is_string($rawToken) || $rawToken === '') {
            $rawToken = $request->header('X-Grapher-Token');
        }

        if ($dashboard->tv_token_enabled
            && is_string($dashboard->tv_token_hash)
            && $dashboard->tv_token_hash !== ''
            && is_string($rawToken)
            && $rawToken !== ''
            && hash_equals($dashboard->tv_token_hash, hash('sha256', $rawToken))
        ) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        abort(403);
    }
}
