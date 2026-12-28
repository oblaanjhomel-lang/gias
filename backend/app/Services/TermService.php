<?php

namespace App\Services;

use App\Models\User;
use App\Support\AcademicTerm;
use App\Support\SelectedSchoolYear;

class TermService
{
    public function __construct(private readonly AnalyticsService $analytics) {}

    /**
     * The 8 latest terms, or a past school year's own (latest first). `current` is the one shown first.
     *
     * @return array{current: array<string, string>, terms: list<array<string, string>>}
     */
    public function overview(User $viewer): array
    {
        $past = SelectedSchoolYear::past();
        $terms = $past === null ? AcademicTerm::list(8) : array_reverse(AcademicTerm::ofYear($past));

        return [
            'current' => $this->analytics->defaultTerm($viewer)->toArray(),
            'terms' => array_map(fn (AcademicTerm $t) => $t->toArray(), $terms),
        ];
    }
}
