<?php

namespace App\Http\Middleware;

use App\Models\Booth;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class TrackUserActivity
{
    /**
     * Lightweight presence tracker:
     * - Throttles `last_seen_at` DB writes to once per 60 seconds.
     * - Tracks `active_booth_id` when the current route targets a Booth.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user) {
            $now = now();
            $updates = [];

            if ($user->last_seen_at === null || $user->last_seen_at->lt($now->copy()->subSeconds(60))) {
                $updates['last_seen_at'] = $now;
            }

            $boothId = $this->resolveRouteBoothId($request, $user->effectiveOwnerId());
            if ($boothId !== null && (int) $user->active_booth_id !== $boothId) {
                $updates['active_booth_id'] = $boothId;
            }

            if ($updates !== []) {
                DB::table('users')
                    ->where('id', $user->id)
                    ->update($updates);
            }
        }

        return $next($request);
    }

    protected function resolveRouteBoothId(Request $request, int $ownerId): ?int
    {
        $routeBooth = $request->route('booth');

        if ($routeBooth instanceof Booth) {
            return (int) $routeBooth->owner_id === $ownerId ? (int) $routeBooth->id : null;
        }

        if (is_numeric($routeBooth)) {
            $id = Booth::where('owner_id', $ownerId)
                ->whereKey((int) $routeBooth)
                ->value('id');

            return $id !== null ? (int) $id : null;
        }

        return null;
    }
}
