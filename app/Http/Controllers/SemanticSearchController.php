<?php

namespace App\Http\Controllers;

use App\Models\UserBoothAssignment;
use App\Services\GlobalSemanticSearchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SemanticSearchController extends Controller
{
    public function __construct(
        protected GlobalSemanticSearchService $searchService
    ) {}

    public function search(Request $request): JsonResponse
    {
        $user = $request->user();
        $query = (string) $request->query('q', '');
        $boothId = $request->query('booth_id') ? (int) $request->query('booth_id') : null;

        if ($boothId && $user->isCashier()) {
            $hasAccess = UserBoothAssignment::where('user_id', $user->id)
                ->where('booth_id', $boothId)
                ->exists();
            if (! $hasAccess) {
                $boothId = null;
            }
        }

        $results = $this->searchService->search($query, $user->effectiveOwnerId(), $boothId, 6);

        return response()->json($results);
    }
}
