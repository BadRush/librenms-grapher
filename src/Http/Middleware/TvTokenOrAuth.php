<?php

declare(strict_types=1);

namespace BadRush\Grapher\Http\Middleware;

use BadRush\Grapher\Models\GrapherDashboard;
use BadRush\Grapher\Models\GrapherTvToken;
use BadRush\Grapher\Policies\GrapherDashboardPolicy;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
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
            $request->attributes->set('grapher.tv_auth_mode', 'user');

            return $next($request);
        }

        $rawToken = $request->query('token');
        if (! is_string($rawToken) || $rawToken === '') {
            $rawToken = $request->header('X-Grapher-Token');
        }

        if (is_string($rawToken) && $rawToken !== '') {
            $candidateHash = hash('sha256', $rawToken);

            // 1. Per-dashboard token (single-screen pinned mode)
            if ($dashboard->tv_token_enabled
                && is_string($dashboard->tv_token_hash)
                && $dashboard->tv_token_hash !== ''
                && hash_equals($dashboard->tv_token_hash, $candidateHash)
            ) {
                $request->attributes->set('grapher.tv_auth_mode', 'dashboard');

                return $next($request);
            }

            // 2. Shared Playlist TV token (multi-dashboard carousel mode)
            /** @var GrapherTvToken|null $playlistToken */
            $playlistToken = GrapherTvToken::query()
                ->where('token_hash', $candidateHash)
                ->where('enabled', true)
                ->first();

            if ($playlistToken instanceof GrapherTvToken
                && hash_equals($playlistToken->token_hash, $candidateHash)
                && $playlistToken->allowsDashboard($dashboard->id)
            ) {
                $request->attributes->set('grapher.tv_auth_mode', 'playlist');
                $request->attributes->set('grapher.tv_token', $playlistToken);

                return $next($request);
            }
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        // Redirect unauthenticated browser visits to /grapher/tv/{slug} (without an explicit token)
        // to LibreNMS login and preserve the requested TV URL in session url.intended.
        $hasExplicitToken = is_string($rawToken) && $rawToken !== '';
        $isImageEndpoint = str_ends_with(strtolower($request->path()), '.png');
        if ($user === null && ! $hasExplicitToken && ! $isImageEndpoint) {
            $loginUrl = Route::has('login') ? route('login') : url('/login');

            return redirect()->guest($loginUrl);
        }

        abort(403);
    }
}
