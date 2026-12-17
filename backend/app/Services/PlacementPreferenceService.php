<?php

namespace App\Services;

use App\Enums\PlacementMethod;
use App\Models\IndustryPartner;
use App\Models\PlacementPreference;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Student-preference placement, student side: a student ranks up to MAX_CHOICES partners that
 * accept their program. Choosing places nobody: the coordinator places by preference
 * (RecommendationService::draft('preference')) and confirms. Changing the choices moves the
 * student to the back of the queue (submitted_at); saving the same list again keeps their place.
 */
class PlacementPreferenceService
{
    public const MAX_CHOICES = 3;

    public function __construct(private readonly RecommendationService $recommendations) {}

    /**
     * The student's choices, what they can choose from, and whether they can choose now.
     *
     * @return array<string, mixed>
     */
    public function forStudent(User $studentUser): array
    {
        $student = $this->student($studentUser);
        $method = $studentUser->program?->placement_method;
        $enabled = $method === PlacementMethod::StudentPreference;

        $options = $enabled ? $this->recommendations->partnerOptionsForStudent($student) : [];
        $byId = collect($options)->keyBy(fn (array $o) => $o['partner']->id);
        $choices = $student->placementPreferences()->with('industryPartner')->get();
        $deployment = $student->activeDeployment()->with('industryPartner')->first();

        return [
            'placement_method' => $method?->value,
            'enabled' => $enabled,
            'max_choices' => self::MAX_CHOICES,
            'placement' => $deployment ? [
                'partner_id' => $deployment->industryPartner->user_id,
                'company_name' => $deployment->industryPartner->company_name,
                'start_date' => $deployment->start_date?->toDateString(),
            ] : null,
            'submitted_at' => $choices->first()?->submitted_at?->toIso8601String(),
            'choices' => $enabled ? $choices->map(fn (PlacementPreference $p) => [
                'choice' => $p->choice,
                // A chosen partner may have left the pool since (deactivated / stopped accepting the program).
                'available' => $byId->has($p->industry_partner_id),
                'partner' => $this->partnerRow($p->industryPartner, $byId->get($p->industry_partner_id)),
            ])->values()->all() : [],
            'options' => array_map(fn (array $o) => $this->partnerRow($o['partner'], $o), $options),
        ];
    }

    /**
     * Replace the student's choices with $partnerUserIds (partner USER ids, first choice first;
     * empty clears them). 422 unless the program places by student preference, while the
     * student is placed, or for a partner that doesn't accept the program or has no open slot
     * (a partner already among the student's choices may stay even when full).
     *
     * @param  list<int>  $partnerUserIds
     * @return array<string, mixed>
     */
    public function update(User $studentUser, array $partnerUserIds): array
    {
        $student = $this->student($studentUser);

        if ($studentUser->program?->placement_method !== PlacementMethod::StudentPreference) {
            $this->fail('Your program doesn’t place students by preference, so there are no choices to make.');
        }
        if ($student->activeDeployment()->exists()) {
            $this->fail('You’re already placed, so your choices can’t change.');
        }

        $options = collect($this->recommendations->partnerOptionsForStudent($student))
            ->keyBy(fn (array $o) => $o['partner']->user_id);
        $current = $student->placementPreferences()->get();
        $currentPartnerIds = $current->pluck('industry_partner_id')->all();

        $partnerIds = [];
        foreach ($partnerUserIds as $userId) {
            $option = $options->get($userId);
            if ($option === null) {
                $this->fail('One of your choices doesn’t accept your program or is no longer active. Choose again.');
            }
            if ($option['open'] < 1 && ! in_array($option['partner']->id, $currentPartnerIds, true)) {
                $this->fail("{$option['partner']->company_name} has no open slot left. Choose another partner.");
            }
            $partnerIds[] = $option['partner']->id;
        }

        if ($partnerIds !== $currentPartnerIds) {
            DB::transaction(function () use ($student, $partnerIds) {
                $student->placementPreferences()->delete();
                $now = now();
                foreach ($partnerIds as $i => $partnerId) {
                    $student->placementPreferences()->create([
                        'industry_partner_id' => $partnerId,
                        'choice' => $i + 1,
                        'submitted_at' => $now,
                    ]);
                }
            });
        }

        return $this->forStudent($studentUser);
    }

    /**
     * @param  array{open: int, distance_km: float|null}|null  $option
     * @return array<string, mixed>
     */
    private function partnerRow(IndustryPartner $partner, ?array $option): array
    {
        return [
            'id' => $partner->user_id,
            'company_name' => $partner->company_name,
            'city' => $partner->city,
            'province' => $partner->province->value,
            'open' => $option['open'] ?? 0,
            'distance_km' => $option['distance_km'] ?? null,
        ];
    }

    private function student(User $studentUser): Student
    {
        return $studentUser->student()->with('user.program')->firstOrFail();
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['partner_ids' => $message]);
    }
}
