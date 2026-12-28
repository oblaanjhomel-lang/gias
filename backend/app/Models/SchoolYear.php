<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

/**
 * A school year set by the admin: ay_start 2027 = "AY 2027–2028". At most one is current.
 */
#[Fillable(['ay_start', 'is_current', 'started_at', 'started_by'])]
class SchoolYear extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ay_start' => 'integer',
            'is_current' => 'boolean',
            'started_at' => 'datetime',
        ];
    }

    private const CURRENT_CACHE_KEY = 'gias.current_school_year_ay_start';

    protected static function booted(): void
    {
        // Any change to a school year may change which one is current.
        static::saved(fn () => Cache::forget(self::CURRENT_CACHE_KEY));
        static::deleted(fn () => Cache::forget(self::CURRENT_CACHE_KEY));
    }

    /** The current school year, or null before the admin has set one. */
    public static function current(): ?self
    {
        return self::query()->where('is_current', true)->first();
    }

    /**
     * The current school year's first year (2027 = AY 2027–2028), or null before one is set.
     * Cached (it's read on most requests, e.g. for the header's term); 0 stands for "none".
     */
    public static function currentAyStart(): ?int
    {
        $ayStart = (int) Cache::rememberForever(
            self::CURRENT_CACHE_KEY,
            fn () => self::query()->where('is_current', true)->value('ay_start') ?? 0,
        );

        return $ayStart === 0 ? null : $ayStart;
    }

    /** Forget the cached current year (after changes that bypass the model, e.g. query updates). */
    public static function forgetCurrent(): void
    {
        Cache::forget(self::CURRENT_CACHE_KEY);
    }

    /** "AY 2027–2028" */
    public function label(): string
    {
        return sprintf('AY %d–%d', $this->ay_start, $this->ay_start + 1);
    }

    /**
     * @return HasMany<Student, $this>
     */
    public function students(): HasMany
    {
        return $this->hasMany(Student::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function startedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
    }
}
