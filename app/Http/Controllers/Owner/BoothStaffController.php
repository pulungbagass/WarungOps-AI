<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\Booth;
use App\Models\BoothStock;
use App\Models\Ingredient;
use App\Models\Role;
use App\Models\User;
use App\Models\UserBoothAssignment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class BoothStaffController extends Controller
{
    public function index(Request $request): View
    {
        $owner = $request->user();

        $booths = Booth::withCount(['stocks', 'assignments'])
            ->where('owner_id', $owner->id)
            ->orderBy('code')
            ->get();

        $cashiers = User::with(['assignedBooths', 'boothAssignments', 'activeBooth'])
            ->where('created_by', $owner->id)
            ->whereHas('role', fn ($q) => $q->where('name', Role::CASHIER))
            ->orderBy('name')
            ->get();

        $onDutyByBooth = [];
        foreach ($booths as $booth) {
            $onDutyByBooth[$booth->id] = $cashiers->filter(function (User $c) use ($booth): bool {
                $assignedToBooth = $c->boothAssignments->contains('booth_id', $booth->id);
                $activeHereToday = (int) $c->active_booth_id === (int) $booth->id
                    && $c->last_seen_at !== null
                    && $c->last_seen_at->isToday();

                return ($assignedToBooth && $c->isOnline()) || $activeHereToday;
            })->values();
        }

        return view('owner.booths-staff', compact('booths', 'cashiers', 'onDutyByBooth'));
    }

    public function storeBooth(Request $request): RedirectResponse
    {
        $owner = $request->user();

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:30', 'unique:booths,code'],
            'name' => ['required', 'string', 'max:150'],
            'business_mode' => ['required', 'in:fnb_kitchen,retail_kelontong,hybrid'],
            'address' => ['nullable', 'string'],
        ]);

        DB::transaction(function () use ($owner, $validated): void {
            $booth = Booth::create([
                'owner_id' => $owner->id,
                'code' => strtoupper(trim($validated['code'])),
                'name' => trim($validated['name']),
                'business_mode' => $validated['business_mode'],
                'address' => $validated['address'] ?? null,
                'is_active' => true,
            ]);

            foreach (Ingredient::where('owner_id', $owner->id)->get() as $ing) {
                BoothStock::create([
                    'booth_id' => $booth->id,
                    'ingredient_id' => $ing->id,
                    'current_stock_base' => 0,
                    'target_par_level_base' => max(0, (float) $ing->min_warehouse_alert),
                ]);
            }
        });

        return back()->with('success', 'Booth baru berhasil ditambahkan beserta kerangka stoknya.');
    }

    public function updateBooth(Request $request, Booth $booth): RedirectResponse
    {
        abort_unless((int) $booth->owner_id === (int) $request->user()->id, 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'business_mode' => ['required', 'in:fnb_kitchen,retail_kelontong,hybrid'],
            'address' => ['nullable', 'string'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $booth->update([
            'name' => trim($validated['name']),
            'business_mode' => $validated['business_mode'],
            'address' => $validated['address'] ?? null,
            'is_active' => (bool) ($validated['is_active'] ?? false),
        ]);

        return back()->with('success', "Booth \"{$booth->name}\" berhasil diperbarui.");
    }

    public function storeCashier(Request $request): RedirectResponse
    {
        $owner = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => ['required', 'string', 'min:6'],
            'pin_code' => ['required', 'digits:6'],
            'booth_ids' => ['required', 'array', 'min:1'],
            'booth_ids.*' => ['exists:booths,id'],
            'can_restock' => ['nullable', 'boolean'],
            'can_record_expense' => ['nullable', 'boolean'],
        ], [
            'pin_code.digits' => 'PIN Kasir wajib tepat 6 digit angka.',
            'booth_ids.required' => 'Pilih minimal 1 booth penugasan kasir.',
        ]);

        DB::transaction(function () use ($owner, $validated): void {
            $cashierRole = Role::firstOrCreate(
                ['name' => Role::CASHIER],
                ['display_name' => 'Kasir Booth']
            );

            $cashier = User::create([
                'role_id' => $cashierRole->id,
                'created_by' => $owner->id,
                'name' => trim($validated['name']),
                'email' => strtolower(trim($validated['email'])),
                'phone' => $validated['phone'] ?? null,
                'password' => Hash::make($validated['password']),
                ...User::pinAttributes($validated['pin_code']),
                'is_active' => true,
            ]);

            $allowedBoothIds = Booth::where('owner_id', $owner->id)
                ->whereIn('id', $validated['booth_ids'])
                ->pluck('id');

            foreach ($allowedBoothIds as $boothId) {
                UserBoothAssignment::create([
                    'user_id' => $cashier->id,
                    'booth_id' => $boothId,
                    'can_restock' => (bool) ($validated['can_restock'] ?? true),
                    'can_record_expense' => (bool) ($validated['can_record_expense'] ?? true),
                ]);
            }
        });

        return back()->with('success', 'Akun Kasir berhasil dibuat dan ditugaskan ke booth.');
    }

    /**
     * Tampilkan PIN POS kasir kepada Owner pemiliknya (hold-to-reveal / salin).
     * Dibatasi ketat per tenant: hanya kasir yang dibuat oleh Owner yang sedang login.
     */
    public function revealPin(Request $request, User $cashier): JsonResponse
    {
        abort_unless((int) $cashier->created_by === (int) $request->user()->id, 403);

        $pin = $cashier->revealablePin();
        $headers = ['Cache-Control' => 'no-store, private', 'Pragma' => 'no-cache'];

        if ($pin === null) {
            return response()->json([
                'pin' => null,
                'message' => 'PIN lama tersimpan sebagai hash dan tidak dapat ditampilkan. Atur ulang PIN lewat “Atur Akses”.',
            ], 404, $headers);
        }

        return response()->json(['pin' => $pin], 200, $headers);
    }

    public function updateCashier(Request $request, User $cashier): RedirectResponse
    {
        $owner = $request->user();
        abort_unless((int) $cashier->created_by === (int) $owner->id, 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => ['nullable', 'string', 'min:6'],
            'pin_code' => ['nullable', 'digits:6'],
            'is_active' => ['nullable', 'boolean'],
            'booth_ids' => ['required', 'array', 'min:1'],
            'booth_ids.*' => ['exists:booths,id'],
            'can_restock' => ['nullable', 'boolean'],
            'can_record_expense' => ['nullable', 'boolean'],
        ]);

        DB::transaction(function () use ($owner, $cashier, $validated): void {
            $updateData = [
                'name' => trim($validated['name']),
                'phone' => $validated['phone'] ?? null,
                'is_active' => (bool) ($validated['is_active'] ?? false),
            ];

            // PIN hanya diganti bila diisi. Hash dipakai verifikasi; salinan terenkripsi hanya untuk tampilan Owner.
            if (! empty($validated['pin_code'])) {
                $updateData = array_merge($updateData, User::pinAttributes($validated['pin_code']));
            }

            if (! empty($validated['password'])) {
                $updateData['password'] = Hash::make($validated['password']);
            }

            $cashier->update($updateData);

            $allowedBoothIds = Booth::where('owner_id', $owner->id)
                ->whereIn('id', $validated['booth_ids'])
                ->pluck('id');

            UserBoothAssignment::where('user_id', $cashier->id)->delete();

            foreach ($allowedBoothIds as $boothId) {
                UserBoothAssignment::create([
                    'user_id' => $cashier->id,
                    'booth_id' => $boothId,
                    'can_restock' => (bool) ($validated['can_restock'] ?? false),
                    'can_record_expense' => (bool) ($validated['can_record_expense'] ?? false),
                ]);
            }
        });

        return back()->with('success', "Penugasan & data kasir \"{$cashier->name}\" diperbarui.");
    }
}
