<?php

namespace App\Http\Controllers;

use App\Models\Booth;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function home(): RedirectResponse
    {
        $user = Auth::user();
        if (! $user) {
            return redirect()->route('login');
        }

        return $user->isOwner()
            ? redirect()->route('owner.dashboard')
            : redirect()->route('cashier.dashboard');
    }

    public function showLogin(): View|RedirectResponse
    {
        if (Auth::check()) {
            return $this->home();
        }

        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ], [
            'email.required' => 'Email wajib diisi.',
            'password.required' => 'Kata sandi wajib diisi.',
        ]);

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => 'Email atau kata sandi tidak sesuai.']);
        }

        /** @var User $user */
        $user = Auth::user();

        if (! $user->is_active) {
            Auth::logout();

            return back()->withErrors(['email' => 'Akun Anda sedang dinonaktifkan oleh Owner.']);
        }

        $request->session()->regenerate();
        $user->update(['last_login_at' => now()]);

        return $user->isOwner()
            ? redirect()->intended(route('owner.dashboard'))
            : redirect()->intended(route('cashier.dashboard'));
    }

    public function showRegister(): View|RedirectResponse
    {
        if (Auth::check()) {
            return $this->home();
        }

        return view('auth.register');
    }

    /**
     * Public registration strictly creates Owner accounts + automatic first Booth (BOOTH-01 or unique code).
     */
    public function registerOwner(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:30'],
            'business_name' => ['required', 'string', 'max:150'],
            'business_mode' => ['required', 'in:fnb_kitchen,retail_kelontong,hybrid'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'pin_code' => ['required', 'digits:6'],
        ], [
            'email.unique' => 'Email sudah terdaftar.',
            'password.confirmed' => 'Konfirmasi kata sandi tidak cocok.',
            'pin_code.required' => 'PIN POS 6 digit wajib diisi.',
            'pin_code.digits' => 'PIN harus tepat 6 digit angka.',
        ]);

        $owner = DB::transaction(function () use ($validated): User {
            $ownerRole = Role::firstOrCreate(
                ['name' => Role::OWNER],
                ['display_name' => 'Pemilik Usaha (Owner)', 'permissions' => ['*']]
            );

            $user = User::create([
                'role_id' => $ownerRole->id,
                'created_by' => null,
                'name' => $validated['name'],
                'email' => $validated['email'],
                'phone' => $validated['phone'] ?? null,
                'password' => Hash::make($validated['password']),
                'pin_code' => Hash::make($validated['pin_code']),
                'is_active' => true,
                'last_login_at' => now(),
            ]);

            $defaultCode = Booth::where('code', 'BOOTH-01')->exists()
                ? 'BOOTH-'.str_pad((string) $user->id, 2, '0', STR_PAD_LEFT).'-01'
                : 'BOOTH-01';

            Booth::create([
                'owner_id' => $user->id,
                'code' => $defaultCode,
                'name' => $validated['business_name'],
                'business_mode' => $validated['business_mode'],
                'is_active' => true,
            ]);

            return $user;
        });

        Auth::login($owner);
        $request->session()->regenerate();

        return redirect()->route('owner.dashboard')
            ->with('success', 'Selamat datang di WarungOps AI! Booth pertama Anda telah dibuat otomatis.');
    }

    public function logout(Request $request): RedirectResponse
    {
        if ($user = $request->user()) {
            DB::table('users')
                ->where('id', $user->id)
                ->update([
                    'active_booth_id' => null,
                    'last_seen_at' => null,
                ]);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
