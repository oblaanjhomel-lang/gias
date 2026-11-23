<?php

namespace App\Services;

use App\Enums\DeploymentStatus;
use App\Models\User;
use App\Support\AcademicTerm;
use Illuminate\Support\Facades\DB;

/**
 * Revision R3: a partner's hosting history as COUNTS ONLY, per academic term and program, for
 * every deployment at their site (any status, closed included). One grouped SQL query; no
 * student column is ever selected (users is joined only for program_id).
 */
class PartnerHostingHistoryService
{
    public const TERMS = 8;

    /**
     * @return array{
     *     rows: list<array{term_key: string, term_label: string, program: array{code: string, name: string}, hosted: int, completed: int, withdrawn: int, active: int}>,
     *     totals: array{hosted: int, completed: int, withdrawn: int, active: int}
     * }
     */
    public function history(User $partnerUser): array
    {
        $profileId = $partnerUser->industryPartner()->value('id');
        $terms = AcademicTerm::list(self::TERMS); // newest first

        // start_date → index of its term in $terms (newest = 0); older deployments fall outside.
        // The dates come from AcademicTerm (Y-m-d), never from input; inlined so the same
        // expression can be grouped by position.
        $cases = array_map(
            fn (AcademicTerm $term, int $i) => sprintf(
                "when d.start_date between date '%s' and date '%s' then %d",
                $term->start->toDateString(), $term->end->toDateString(), $i,
            ),
            $terms, array_keys($terms),
        );
        $termIndex = 'case '.implode(' ', $cases).' end';
        [$completed, $closed] = DeploymentStatus::finishedValues();

        $rows = DB::table('deployments as d')
            ->join('students as s', 's.id', '=', 'd.student_id')
            ->join('users as su', 'su.id', '=', 's.user_id')
            ->leftJoin('programs as p', 'p.id', '=', 'su.program_id')
            ->where('d.industry_partner_id', $profileId ?? 0)
            ->whereRaw("({$termIndex}) is not null")
            ->groupByRaw('1, 2, 3')
            ->orderByRaw('1')
            ->orderBy('p.code')
            ->selectRaw(
                "{$termIndex} as term_index, p.code, p.name, count(*) as hosted, "
                .'count(*) filter (where d.status in (?, ?)) as completed, '
                .'count(*) filter (where d.status = ?) as withdrawn, '
                .'count(*) filter (where d.status = ?) as active',
                [$completed, $closed, DeploymentStatus::Withdrawn->value, DeploymentStatus::Active->value],
            )
            ->get()
            ->map(fn (object $r) => [
                'term_key' => $terms[(int) $r->term_index]->key(),
                'term_label' => $terms[(int) $r->term_index]->label(),
                'program' => ['code' => $r->code ?? '—', 'name' => $r->name ?? 'No program'],
                'hosted' => (int) $r->hosted,
                'completed' => (int) $r->completed,
                'withdrawn' => (int) $r->withdrawn,
                'active' => (int) $r->active,
            ])
            ->values();

        return [
            'rows' => $rows->all(),
            'totals' => [
                'hosted' => (int) $rows->sum('hosted'),
                'completed' => (int) $rows->sum('completed'),
                'withdrawn' => (int) $rows->sum('withdrawn'),
                'active' => (int) $rows->sum('active'),
            ],
        ];
    }
}
