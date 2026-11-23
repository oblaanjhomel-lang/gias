<?php

namespace App\Services;

use App\Enums\PersonalityTrait;
use App\Models\IndustryPartner;
use App\Models\Program;
use App\Models\Skill;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The signed-in partner's matching profile (Module 5R): accepted programs, needed skills per
 * accepted program, and preferred personality traits (informational only).
 */
class PartnerProfileService
{
    // Accepted programs

    /**
     * @return list<array{id: int, code: string, name: string}>
     */
    public function programs(User $partnerUser): array
    {
        return $this->profile($partnerUser)->programs()->orderBy('code')->get()
            ->map(fn (Program $p) => ['id' => $p->id, 'code' => $p->code, 'name' => $p->name])
            ->all();
    }

    /**
     * Replaces the accepted programs. Removing a program also removes the skills needed for it.
     *
     * @param  list<int>  $programIds
     * @return list<array{id: int, code: string, name: string}>
     */
    public function syncPrograms(User $partnerUser, array $programIds): array
    {
        $profile = $this->profile($partnerUser);
        $ids = array_values(array_unique(array_map('intval', $programIds)));

        DB::transaction(function () use ($profile, $ids) {
            $profile->programs()->sync($ids);
            DB::table('partner_skill')
                ->where('industry_partner_id', $profile->id)
                ->when($ids !== [], fn ($q) => $q->whereNotIn('program_id', $ids))
                ->delete();
        });

        return $this->programs($partnerUser);
    }

    // Needed skills, per accepted program

    /**
     * The partner's needs for one accepted program, plus the program's active skills to choose from.
     *
     * @return array{selected: list<array{skill_id: int, name: string, importance: int}>, available: list<array{id: int, name: string}>}
     */
    public function skills(User $partnerUser, int $programId): array
    {
        $profile = $this->profile($partnerUser);
        $this->ensureAccepted($profile, $programId);

        return ['selected' => $this->skillList($profile, $programId), 'available' => $this->available($programId)];
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    private function available(int $programId): array
    {
        return Skill::query()->where('program_id', $programId)->where('is_active', true)->orderBy('name')
            ->get(['id', 'name'])->map(fn (Skill $s) => ['id' => $s->id, 'name' => $s->name])->all();
    }

    /**
     * Replaces the needs for one program. Links to DEACTIVATED skills aren't shown or edited,
     * so a save keeps them (they come back if the skill is re-activated).
     *
     * @param  list<array{skill_id: int, importance: int}>  $items
     * @return array{selected: list<array{skill_id: int, name: string, importance: int}>, available: list<array{id: int, name: string}>}
     */
    public function syncSkills(User $partnerUser, int $programId, array $items): array
    {
        $profile = $this->profile($partnerUser);
        $this->ensureAccepted($profile, $programId);

        $ids = array_map(fn (array $i) => (int) $i['skill_id'], $items);
        $valid = Skill::query()->whereIn('id', $ids)->where('program_id', $programId)->where('is_active', true)->pluck('id')->all();
        foreach ($ids as $index => $id) {
            if (! in_array($id, $valid, true)) {
                throw ValidationException::withMessages([
                    "skills.{$index}.skill_id" => 'This skill isn’t an active skill of the selected program.',
                ]);
            }
        }

        DB::transaction(function () use ($profile, $programId, $items) {
            DB::table('partner_skill')
                ->where('industry_partner_id', $profile->id)
                ->where('program_id', $programId)
                ->whereIn('skill_id', Skill::query()->where('program_id', $programId)->where('is_active', true)->select('id'))
                ->delete();

            DB::table('partner_skill')->insert(array_map(fn (array $i) => [
                'industry_partner_id' => $profile->id,
                'program_id' => $programId,
                'skill_id' => (int) $i['skill_id'],
                'importance' => (int) $i['importance'],
            ], $items));
        });

        return ['selected' => $this->skillList($profile, $programId), 'available' => $this->available($programId)];
    }

    // Preferred traits (informational only)

    /**
     * @return list<string>
     */
    public function traits(User $partnerUser): array
    {
        return $this->traitList($this->profile($partnerUser));
    }

    /**
     * @param  list<string>  $traits
     * @return list<string>
     */
    public function syncTraits(User $partnerUser, array $traits): array
    {
        $profile = $this->profile($partnerUser);
        $traits = array_values(array_unique($traits));

        DB::transaction(function () use ($profile, $traits) {
            $profile->traitPreferences()->delete();
            foreach ($traits as $trait) {
                $profile->traitPreferences()->create(['trait' => $trait]);
            }
        });

        return $this->traitList($profile);
    }

    /**
     * @return list<string> in the standard Big Five order
     */
    private function traitList(IndustryPartner $profile): array
    {
        $chosen = $profile->traitPreferences()->pluck('trait')->map(fn (PersonalityTrait $t) => $t->value)->all();

        return array_values(array_filter(PersonalityTrait::values(), fn (string $t) => in_array($t, $chosen, true)));
    }

    /**
     * @return list<array{skill_id: int, name: string, importance: int}>
     */
    private function skillList(IndustryPartner $profile, int $programId): array
    {
        return DB::table('partner_skill')
            ->join('skills', 'skills.id', '=', 'partner_skill.skill_id')
            ->where('partner_skill.industry_partner_id', $profile->id)
            ->where('partner_skill.program_id', $programId)
            ->where('skills.is_active', true)
            ->orderBy('skills.name')
            ->get(['skills.id', 'skills.name', 'partner_skill.importance'])
            ->map(fn (object $r) => ['skill_id' => (int) $r->id, 'name' => $r->name, 'importance' => (int) $r->importance])
            ->all();
    }

    private function ensureAccepted(IndustryPartner $profile, int $programId): void
    {
        if (! $profile->programs()->whereKey($programId)->exists()) {
            throw ValidationException::withMessages([
                'program_id' => 'Add this program to “Programs we accept interns from” first.',
            ]);
        }
    }

    private function profile(User $partnerUser): IndustryPartner
    {
        return $partnerUser->industryPartner()->firstOrFail();
    }
}
