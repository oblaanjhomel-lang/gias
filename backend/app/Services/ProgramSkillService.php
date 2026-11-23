<?php

namespace App\Services;

use App\Models\Skill;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A program's skills (Module 5R). The program's OJT Coordinator manages them; an Admin can
 * manage any program's (program_id).
 */
class ProgramSkillService
{
    public function __construct(private readonly ProgramAccessService $access) {}

    /**
     * Every skill of the program (active and inactive) with usage counts.
     *
     * @return Collection<int, Skill>
     */
    public function list(User $actor, int|string|null $programId): Collection
    {
        $program = $this->access->resolve($actor, $programId);

        return $this->withCounts(Skill::query()->where('program_id', $program->id))->orderBy('name')->get();
    }

    /**
     * @param  array{name: string, program_id?: int|null}  $data
     */
    public function create(User $actor, array $data): Skill
    {
        $program = $this->access->resolve($actor, $data['program_id'] ?? null);
        $skill = Skill::create(['program_id' => $program->id, 'name' => $data['name'], 'is_active' => true]);

        return $skill->loadCount(['items', 'partners', 'students']); // same instance: a 201 response
    }

    /**
     * @param  array{name?: string, is_active?: bool}  $data
     */
    public function update(User $actor, Skill $skill, array $data): Skill
    {
        $this->access->authorize($actor, $skill->program_id);
        $skill->fill(array_intersect_key($data, array_flip(['name', 'is_active'])))->save();

        return $this->fresh($skill);
    }

    /**
     * Only an unused skill can be deleted (no test items, partner needs or student levels);
     * a used one must be deactivated instead, which keeps the history.
     */
    public function delete(User $actor, Skill $skill): void
    {
        $this->access->authorize($actor, $skill->program_id);

        $used = $skill->items()->exists()
            || DB::table('partner_skill')->where('skill_id', $skill->id)->exists()
            || DB::table('student_skill')->where('skill_id', $skill->id)->exists();

        if ($used) {
            throw ValidationException::withMessages([
                'skill' => "“{$skill->name}” is used by test items, partners or students, so it can’t be deleted. "
                    .'Deactivate it instead (is_active = false).',
            ]);
        }

        $skill->delete();
    }

    private function fresh(Skill $skill): Skill
    {
        return $this->withCounts(Skill::query()->whereKey($skill->id))->firstOrFail();
    }

    /**
     * items_count, partners_count (partners needing it), students_count (students holding it).
     *
     * @param  Builder<Skill>  $query
     * @return Builder<Skill>
     */
    private function withCounts(Builder $query): Builder
    {
        return $query->withCount(['items', 'partners', 'students']);
    }
}
