<?php

namespace App\Http\Controllers\Booth;

use App\Http\Controllers\Controller;
use App\Models\Booth;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BoothSelectorController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        if ($user->isOwner()) {
            $booths = Booth::where('owner_id', $user->id)
                ->withCount(['stocks', 'readyMenus'])
                ->orderBy('code')
                ->get();
        } else {
            $booths = $user->assignedBooths()
                ->where('booths.is_active', true)
                ->withCount(['stocks', 'readyMenus'])
                ->orderBy('booths.code')
                ->get();
        }

        $todayStr = now()->toDateString();
        $boothIds = $booths->pluck('id')->all();

        $holdCounts = empty($boothIds)
            ? collect()
            : Transaction::whereIn('booth_id', $boothIds)
                ->where('payment_status', 'hold_unpaid')
                ->groupBy('booth_id')
                ->selectRaw('booth_id, COUNT(*) AS cnt')
                ->pluck('cnt', 'booth_id');

        $todayRevenue = empty($boothIds)
            ? collect()
            : Transaction::whereIn('booth_id', $boothIds)
                ->whereDate('created_at', $todayStr)
                ->where('payment_status', 'paid')
                ->groupBy('booth_id')
                ->selectRaw('booth_id, SUM(grand_total) AS rev')
                ->pluck('rev', 'booth_id');

        return view('booth.selector', compact('booths', 'holdCounts', 'todayRevenue'));
    }
}
