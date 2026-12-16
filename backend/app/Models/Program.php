<?php

namespace App\Models;

use App\Enums\PlacementMethod;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['code', 'name', 'required_ojt_hours', 'placement_method'])]
class Program extends Model
{
    /** Matches the column default, so new models have it before a refresh. */
    protected $attributes = [
        'required_ojt_hours' => 486,
        'placement_method' => 'skills',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['required_ojt_hours' => 'integer', 'placement_method' => PlacementMethod::class];
    }

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * @return HasMany<Skill, $this>
     */
    public function skills(): HasMany
    {
        return $this->hasMany(Skill::class);
    }

    /**
     * @return HasMany<Assessment, $this>
     */
    public function assessments(): HasMany
    {
        return $this->hasMany(Assessment::class);
    }
}
