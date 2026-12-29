<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;

class User extends Authenticatable
{
    use HasFactory, Notifiable, SoftDeletes;

    protected $fillable = [
        'role_id',
        'created_by',
        'name',
        'email',
        'phone',
        'password',
        'pin_code',
        'pin_encrypted',
        'is_active',
        'last_login_at',
        'last_seen_at',
        'active_booth_id',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'pin_code',
        'pin_encrypted',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
            'last_seen_at' => 'datetime',
        ];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function cashiers(): HasMany
    {
        return $this->hasMany(User::class, 'created_by');
    }

    public function booths(): HasMany
    {
        return $this->hasMany(Booth::class, 'owner_id');
    }

    public function boothAssignments(): HasMany
    {
        return $this->hasMany(UserBoothAssignment::class);
    }

    public function assignedBooths(): BelongsToMany
    {
        return $this->belongsToMany(Booth::class, 'user_booth_assignments')
            ->withPivot(['can_restock', 'can_record_expense', 'created_at']);
    }

    public function ingredients(): HasMany
    {
        return $this->hasMany(Ingredient::class, 'owner_id');
    }

    public function menuCategories(): HasMany
    {
        return $this->hasMany(MenuCategory::class, 'owner_id');
    }

    public function menus(): HasMany
    {
        return $this->hasMany(Menu::class, 'owner_id');
    }

    public function operationalNotes(): HasMany
    {
        return $this->hasMany(OperationalNote::class, 'owner_id');
    }

    public function shifts(): HasMany
    {
        return $this->hasMany(CashierShift::class, 'user_id');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class, 'cashier_id');
    }

    public function isOwner(): bool
    {
        return $this->role?->name === Role::OWNER;
    }

    public function isCashier(): bool
    {
        return $this->role?->name === Role::CASHIER;
    }

    /**
     * Simpan PIN kasir sebagai hash (bcrypt) — tidak pernah plaintext.
     */
    public function setPin(string $plainPin): void
    {
        $this->forceFill([
            'pin_code' => Hash::make($plainPin),
            'pin_encrypted' => Crypt::encryptString($plainPin),
        ]);
    }

    /**
     * Atribut PIN untuk disimpan: hash (verifikasi) + salinan terenkripsi (hanya untuk tampilan Owner).
     *
     * @return array{pin_code: string, pin_encrypted: string}
     */
    public static function pinAttributes(string $plainPin): array
    {
        return [
            'pin_code' => Hash::make($plainPin),
            'pin_encrypted' => Crypt::encryptString($plainPin),
        ];
    }

    public function hasRevealablePin(): bool
    {
        return ! empty($this->getAttributes()['pin_encrypted'] ?? null);
    }

    /** PIN asli dari salinan terenkripsi; null bila belum tersimpan / tidak dapat didekripsi. */
    public function revealablePin(): ?string
    {
        $cipher = $this->getAttributes()['pin_encrypted'] ?? null;
        if (empty($cipher)) {
            return null;
        }

        try {
            return Crypt::decryptString($cipher);
        } catch (DecryptException) {
            return null;
        }
    }

    /**
     * Verifikasi PIN. Mendukung data lama (plaintext) lalu otomatis di-upgrade menjadi hash.
     */
    public function verifyPin(string $plainPin): bool
    {
        $stored = (string) ($this->getAttributes()['pin_code'] ?? '');
        if ($stored === '') {
            return false;
        }

        if (Hash::info($stored)['algoName'] === 'unknown') {
            // Legacy plaintext PIN → bandingkan aman waktu-konstan, lalu rehash.
            if (! hash_equals($stored, $plainPin)) {
                return false;
            }
            $this->forceFill(static::pinAttributes($plainPin))->saveQuietly();

            return true;
        }

        return Hash::check($plainPin, $stored);
    }

    public function activeBooth(): BelongsTo
    {
        return $this->belongsTo(Booth::class, 'active_booth_id');
    }

    public function isOnline(int $minutes = 5): bool
    {
        return $this->last_seen_at !== null
            && $this->last_seen_at->greaterThanOrEqualTo(now()->subMinutes($minutes));
    }

    public function effectiveOwnerId(): int
    {
        return $this->isOwner() ? (int) $this->id : (int) ($this->created_by ?? $this->id);
    }
}
