<?php

namespace App\Services;

use App\Enums\AssessmentKind;
use App\Enums\AssessmentStatus;
use App\Enums\PersonalityTrait;
use App\Events\AssessmentPublished;
use App\Models\Assessment;
use App\Models\AssessmentItem;
use App\Models\Program;
use App\Models\Skill;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Builds a program's tests (Module 5R). Only a DRAFT can be changed: published and archived
 * versions are locked (409), because students have taken or may be taking them. Changes go
 * into a new version (a clone). One published version per program and kind.
 */
class AssessmentBuilderService
{
    public function __construct(private readonly ProgramAccessService $access) {}

    /**
     * Every version of the program's test of this kind, newest first.
     *
     * @return Collection<int, Assessment>
     */
    public function list(User $actor, AssessmentKind $kind, int|string|null $programId): Collection
    {
        $program = $this->access->resolve($actor, $programId);

        return Assessment::query()
            ->where('program_id', $program->id)
            ->where('kind', $kind)
            ->withCount(['items', 'attempts'])
            ->orderByDesc('version')
            ->get();
    }

    public function show(User $actor, Assessment $assessment): Assessment
    {
        $this->access->authorize($actor, $assessment->program_id);

        return $this->loaded($assessment);
    }

    /**
     * A new draft. With a published version: a clone of it (next version). Without one: empty
     * for skills, or prefilled from config('gias.personality_template') for personality.
     */
    public function createDraft(User $actor, AssessmentKind $kind, int|string|null $programId): Assessment
    {
        $program = $this->access->resolve($actor, $programId);
        $this->ensureNoOpenDraft($program->id, $kind);

        $published = Assessment::query()
            ->where('program_id', $program->id)
            ->where('kind', $kind)
            ->where('status', AssessmentStatus::Published)
            ->first();

        if ($published) {
            return $this->cloneAsDraft($actor, $published);
        }

        return DB::transaction(function () use ($actor, $kind, $program) {
            $template = config('gias.personality_template');
            $assessment = Assessment::create([
                'program_id' => $program->id,
                'kind' => $kind,
                'version' => $this->nextVersion($program->id, $kind),
                'title' => $kind === AssessmentKind::Personality ? $template['title'] : "{$program->code} skills assessment",
                'instructions' => $kind === AssessmentKind::Personality
                    ? $template['instructions']
                    : 'Choose the best answer for each question. Your level in each skill comes from your score.',
                'status' => AssessmentStatus::Draft,
                'created_by' => $actor->id,
            ] + config('gias.assessments.bands'));

            if ($kind === AssessmentKind::Personality) {
                foreach ($template['items'] as $i => $item) {
                    $assessment->items()->create([
                        'position' => $i + 1,
                        'prompt' => $item['prompt'],
                        'trait' => $item['trait'],
                        'reverse_keyed' => $item['reverse_keyed'],
                    ]);
                }
            }

            return $this->loaded($assessment);
        });
    }

    /**
     * Clone any version (usually the published or archived one) into the next draft version.
     */
    public function newVersion(User $actor, Assessment $assessment): Assessment
    {
        $this->access->authorize($actor, $assessment->program_id);
        $this->ensureNoOpenDraft($assessment->program_id, $assessment->kind);

        return $this->cloneAsDraft($actor, $assessment);
    }

    /**
     * @param  array<string, mixed>  $data  title, instructions, time_limit_minutes, *_min
     */
    public function updateSettings(User $actor, Assessment $assessment, array $data): Assessment
    {
        $this->editable($actor, $assessment);

        $keys = ['title', 'instructions'];
        if ($assessment->kind === AssessmentKind::Skills) {
            $keys = [...$keys, 'time_limit_minutes', 'beginner_min', 'intermediate_min', 'advanced_min'];
        }
        $assessment->fill(array_intersect_key($data, array_flip($keys)))->save();

        return $this->loaded($assessment);
    }

    /**
     * @param  array<string, mixed>  $data  prompt + (skill_id, options) or (trait, reverse_keyed)
     */
    public function addItem(User $actor, Assessment $assessment, array $data): Assessment
    {
        $this->editable($actor, $assessment);

        DB::transaction(function () use ($assessment, $data) {
            $item = $assessment->items()->create([
                'position' => (int) $assessment->items()->max('position') + 1,
            ] + $this->itemAttributes($assessment, $data));
            $this->replaceOptions($assessment, $item, $data);
        });

        return $this->loaded($assessment);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateItem(User $actor, AssessmentItem $item, array $data): Assessment
    {
        $assessment = $item->assessment;
        $this->editable($actor, $assessment);

        DB::transaction(function () use ($assessment, $item, $data) {
            $item->update($this->itemAttributes($assessment, $data));
            $this->replaceOptions($assessment, $item, $data);
        });

        return $this->loaded($assessment);
    }

    public function deleteItem(User $actor, AssessmentItem $item): Assessment
    {
        $assessment = $item->assessment;
        $this->editable($actor, $assessment);

        DB::transaction(function () use ($assessment, $item) {
            $item->delete();
            $this->renumber($assessment, $assessment->items()->pluck('id')->all());
        });

        return $this->loaded($assessment);
    }

    /**
     * @param  list<int>  $itemIds  every item of the assessment, in the new order
     */
    public function reorder(User $actor, Assessment $assessment, array $itemIds): Assessment
    {
        $this->editable($actor, $assessment);

        $current = $assessment->items()->pluck('id')->all();
        $given = array_map('intval', $itemIds);
        if (count($given) !== count(array_unique($given)) || array_diff($current, $given) !== [] || array_diff($given, $current) !== []) {
            throw ValidationException::withMessages(['item_ids' => 'List every item of this test exactly once.']);
        }

        DB::transaction(fn () => $this->renumber($assessment, $given));

        return $this->loaded($assessment);
    }

    /**
     * Every publish rule with pass/fail, so the UI can show a checklist.
     *
     * @return array{ok: bool, checks: list<array{key: string, label: string, passed: bool, detail: string|null}>}
     */
    public function publishCheck(User $actor, Assessment $assessment): array
    {
        $this->access->authorize($actor, $assessment->program_id);

        return $this->checks($assessment);
    }

    /**
     * Publish the draft: the previous published version is archived. Fails (422) with every
     * failing rule listed.
     */
    public function publish(User $actor, Assessment $assessment): Assessment
    {
        $this->editable($actor, $assessment);

        $result = $this->checks($assessment);
        if (! $result['ok']) {
            throw ValidationException::withMessages([
                'checks' => array_values(array_map(
                    fn (array $c) => $c['detail'] ? "{$c['label']}: {$c['detail']}" : $c['label'],
                    array_filter($result['checks'], fn (array $c) => ! $c['passed']),
                )),
            ]);
        }

        DB::transaction(function () use ($assessment) {
            Assessment::query()
                ->where('program_id', $assessment->program_id)
                ->where('kind', $assessment->kind)
                ->where('status', AssessmentStatus::Published)
                ->lockForUpdate()
                ->update(['status' => AssessmentStatus::Archived]);

            $assessment->update(['status' => AssessmentStatus::Published, 'published_at' => now()]);
        });

        AssessmentPublished::dispatch($assessment);

        return $this->loaded($assessment);
    }

    // ---- Rules ----

    /**
     * @return array{ok: bool, checks: list<array{key: string, label: string, passed: bool, detail: string|null}>}
     */
    private function checks(Assessment $assessment): array
    {
        $items = $assessment->items()->with(['options', 'skill'])->get();
        $checks = [];

        if ($assessment->kind === AssessmentKind::Skills) {
            $min = (int) config('gias.assessments.skills_min_items');
            $checks[] = $this->check('min_items', "At least {$min} questions", $items->count() >= $min,
                $items->count() >= $min ? null : "the test has {$items->count()}");

            $badOptions = $items->filter(fn (AssessmentItem $i) => $i->options->count() < 2 || $i->options->count() > 6
                || $i->options->where('is_correct', true)->count() !== 1);
            $checks[] = $this->check('options', 'Every question has 2–6 options with exactly one correct answer', $badOptions->isEmpty(),
                $badOptions->isEmpty() ? null : 'check question '.$badOptions->pluck('position')->implode(', '));

            $badSkill = $items->filter(fn (AssessmentItem $i) => $i->skill === null
                || $i->skill->program_id !== $assessment->program_id || ! $i->skill->is_active);
            $checks[] = $this->check('item_skills', 'Every question tests an active skill of this program', $badSkill->isEmpty(),
                $badSkill->isEmpty() ? null : 'check question '.$badSkill->pluck('position')->implode(', '));

            $perSkill = (int) config('gias.assessments.items_per_skill');
            $counts = $items->countBy('skill_id');
            $short = Skill::query()->where('program_id', $assessment->program_id)->where('is_active', true)->orderBy('name')->get()
                ->filter(fn (Skill $s) => ($counts[$s->id] ?? 0) < $perSkill);
            $checks[] = $this->check('skill_coverage', "Every active program skill has at least {$perSkill} questions", $short->isEmpty(),
                $short->isEmpty() ? null : 'add questions for '.$short->pluck('name')->implode(', '));
        } else {
            $perTrait = (int) config('gias.assessments.items_per_trait');
            $counts = $items->countBy(fn (AssessmentItem $i) => $i->trait?->value);
            $short = array_filter(PersonalityTrait::cases(), fn (PersonalityTrait $t) => ($counts[$t->value] ?? 0) < $perTrait);
            $checks[] = $this->check('trait_coverage', "Every trait has at least {$perTrait} statements", $short === [],
                $short === [] ? null : 'add statements for '.implode(', ', array_map(fn (PersonalityTrait $t) => $t->label(), $short)));
        }

        return ['ok' => collect($checks)->every(fn (array $c) => $c['passed']), 'checks' => $checks];
    }

    /**
     * @return array{key: string, label: string, passed: bool, detail: string|null}
     */
    private function check(string $key, string $label, bool $passed, ?string $detail): array
    {
        return ['key' => $key, 'label' => $label, 'passed' => $passed, 'detail' => $detail];
    }

    // ---- Helpers ----

    private function editable(User $actor, Assessment $assessment): void
    {
        $this->access->authorize($actor, $assessment->program_id);

        if (! $assessment->isDraft()) {
            abort(409, 'Students have taken this version, so it can’t be edited. Create a new version to make changes.');
        }
    }

    private function ensureNoOpenDraft(int $programId, AssessmentKind $kind): void
    {
        $draft = Assessment::query()
            ->where('program_id', $programId)
            ->where('kind', $kind)
            ->where('status', AssessmentStatus::Draft)
            ->first();

        if ($draft) {
            abort(409, "Version {$draft->version} is already a draft. Edit or publish it first.");
        }
    }

    private function nextVersion(int $programId, AssessmentKind $kind): int
    {
        return (int) Assessment::query()->where('program_id', $programId)->where('kind', $kind)->max('version') + 1;
    }

    private function cloneAsDraft(User $actor, Assessment $source): Assessment
    {
        return DB::transaction(function () use ($actor, $source) {
            $copy = $source->replicate(['status', 'published_at', 'version', 'created_by', 'items_count', 'attempts_count']);
            $copy->fill([
                'version' => $this->nextVersion($source->program_id, $source->kind),
                'status' => AssessmentStatus::Draft,
                'published_at' => null,
                'created_by' => $actor->id,
            ])->save();

            foreach ($source->items()->with('options')->get() as $item) {
                $newItem = $copy->items()->create($item->only(['position', 'prompt', 'skill_id', 'trait', 'reverse_keyed']));
                foreach ($item->options as $option) {
                    $newItem->options()->create($option->only(['position', 'label', 'is_correct']));
                }
            }

            return $this->loaded($copy);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function itemAttributes(Assessment $assessment, array $data): array
    {
        return $assessment->kind === AssessmentKind::Skills
            ? ['prompt' => $data['prompt'], 'skill_id' => (int) $data['skill_id'], 'trait' => null, 'reverse_keyed' => false]
            : ['prompt' => $data['prompt'], 'skill_id' => null, 'trait' => $data['trait'], 'reverse_keyed' => (bool) ($data['reverse_keyed'] ?? false)];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function replaceOptions(Assessment $assessment, AssessmentItem $item, array $data): void
    {
        $item->options()->delete();
        if ($assessment->kind !== AssessmentKind::Skills) {
            return;
        }

        foreach (array_values($data['options']) as $i => $option) {
            $item->options()->create([
                'position' => $i + 1,
                'label' => $option['label'],
                'is_correct' => (bool) $option['is_correct'],
            ]);
        }
    }

    /**
     * @param  list<int>  $orderedIds
     */
    private function renumber(Assessment $assessment, array $orderedIds): void
    {
        foreach (array_values($orderedIds) as $i => $id) {
            AssessmentItem::query()->whereKey($id)->where('assessment_id', $assessment->id)->update(['position' => $i + 1]);
        }
    }

    private function loaded(Assessment $assessment): Assessment
    {
        return $assessment->refresh()
            ->load(['items.options', 'items.skill', 'program', 'creator'])
            ->loadCount(['items', 'attempts']);
    }
}
