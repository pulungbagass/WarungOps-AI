<?php

namespace App\Http\Middleware;

use App\Models\Booth;
use App\Models\UserBoothAssignment;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureBoothAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $boothParam = $request->route('booth');

        $booth = $boothParam instanceof Booth
            ? $boothParam
            : Booth::findOrFail($boothParam);

        if ($user->isOwner()) {
            if ((int) $booth->owner_id !== (int) $user->id) {
                abort(403, 'Booth ini bukan milik akun usaha Anda.');
            }

            $request->attributes->set('booth_permissions', [
                'can_restock' => true,
                'can_record_expense' => true,
            ]);

            return $next($request);
        }

        $assignment = UserBoothAssignment::where('user_id', $user->id)
            ->where('booth_id', $booth->id)
            ->first();

        if (! $assignment || ! $booth->is_active) {
            abort(403, 'Anda belum ditugaskan pada booth ini.');
        }

        $request->attributes->set('booth_permissions', [
            'can_restock' => (bool) $assignment->can_restock,
            'can_record_expense' => (bool) $assignment->can_record_expense,
        ]);

        return $next($request);
    }
}
