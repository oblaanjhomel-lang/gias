<?php

namespace App\Models;

use App\Enums\PersonalityTrait;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A personality trait a partner prefers in interns. Informational only.
 */
#[Fillable(['industry_partner_id', 'trait'])]
class PartnerTraitPreference extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['trait' => PersonalityTrait::class];
    }
}
