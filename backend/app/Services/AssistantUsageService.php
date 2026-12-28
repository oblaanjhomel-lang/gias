<?php

namespace App\Services;

use App\Models\AssistantToolCall;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Admin oversight of the GIAS Assistant (Module 11): per role per day, how many messages were
 * sent, the tokens used (including prompt-cache tokens) and how many tool calls were denied.
 * Aggregates only; never any message content or tool input.
 */
class AssistantUsageService
{
    /**
     * @return array{from: string, to: string, rows: list<array<string, mixed>>, totals: list<array<string, mixed>>}
     */
    public function usage(User $viewer, ?string $from, ?string $to): array
    {
        $tz = config('gias.local_timezone', 'Asia/Manila');
        $toDate = $to ? CarbonImmutable::parse($to, $tz) : CarbonImmutable::now($tz);
        $fromDate = $from ? CarbonImmutable::parse($from, $tz) : $toDate->subDays(29);
        // Timestamps are stored as wall-clock time in app.timezone.
        $appTz = config('app.timezone');
        $range = [$fromDate->startOfDay()->setTimezone($appTz), $toDate->endOfDay()->setTimezone($appTz)];
        $day = "to_char((m.created_at at time zone '{$appTz}') at time zone '{$tz}', 'YYYY-MM-DD')";

        // A dean sees the usage of their institute: its students, coordinators and dean.
        $scope = $viewer->programScope();
        $inScope = fn (Builder $q) => $q->where(fn (Builder $q) => $q
            ->whereIn('u.program_id', $scope ?? [])
            ->orWhere('u.institute_id', $viewer->institute_id ?? 0));

        $messages = DB::table('assistant_messages as m')
            ->join('assistant_conversations as c', 'c.id', '=', 'm.assistant_conversation_id')
            ->join('users as u', 'u.id', '=', 'c.user_id')
            ->when($scope !== null, $inScope)
            ->whereBetween('m.created_at', $range)
            ->groupByRaw("{$day}, u.role")
            ->selectRaw(
                "{$day} as day, u.role, "
                ."count(*) filter (where m.role = 'user') as messages, "
                .'coalesce(sum(m.input_tokens), 0) as input_tokens, '
                .'coalesce(sum(m.output_tokens), 0) as output_tokens, '
                .'coalesce(sum(m.cache_creation_tokens), 0) as cache_creation_tokens, '
                .'coalesce(sum(m.cache_read_tokens), 0) as cache_read_tokens'
            )
            ->get();

        $denied = DB::table('assistant_tool_calls as t')
            ->join('assistant_messages as m', 'm.id', '=', 't.assistant_message_id')
            ->join('assistant_conversations as c', 'c.id', '=', 'm.assistant_conversation_id')
            ->join('users as u', 'u.id', '=', 'c.user_id')
            ->when($scope !== null, $inScope)
            ->where('t.status', AssistantToolCall::DENIED)
            ->whereBetween('t.created_at', $range)
            ->groupByRaw(str_replace('m.created_at', 't.created_at', $day).', u.role')
            ->selectRaw(str_replace('m.created_at', 't.created_at', $day).' as day, u.role, count(*) as n')
            ->get()
            ->keyBy(fn (object $r) => "{$r->day}|{$r->role}");

        $rows = [];
        foreach ($messages as $r) {
            $rows["{$r->day}|{$r->role}"] = [
                'date' => $r->day, 'role' => $r->role, 'messages' => (int) $r->messages,
                'input_tokens' => (int) $r->input_tokens, 'output_tokens' => (int) $r->output_tokens,
                'cache_creation_tokens' => (int) $r->cache_creation_tokens, 'cache_read_tokens' => (int) $r->cache_read_tokens,
                'denied_tool_calls' => 0,
            ];
        }
        foreach ($denied as $key => $r) {
            $rows[$key] ??= [
                'date' => $r->day, 'role' => $r->role, 'messages' => 0, 'input_tokens' => 0, 'output_tokens' => 0,
                'cache_creation_tokens' => 0, 'cache_read_tokens' => 0, 'denied_tool_calls' => 0,
            ];
            $rows[$key]['denied_tool_calls'] = (int) $r->n;
        }
        $rows = collect($rows)->sortBy([['date', 'desc'], ['role', 'asc']])->values();

        $totals = $rows->groupBy('role')->map(fn ($g, string $role) => [
            'role' => $role,
            'messages' => $g->sum('messages'),
            'input_tokens' => $g->sum('input_tokens'),
            'output_tokens' => $g->sum('output_tokens'),
            'cache_creation_tokens' => $g->sum('cache_creation_tokens'),
            'cache_read_tokens' => $g->sum('cache_read_tokens'),
            'denied_tool_calls' => $g->sum('denied_tool_calls'),
        ])->sortKeys()->values()->all();

        return ['from' => $fromDate->toDateString(), 'to' => $toDate->toDateString(), 'rows' => $rows->all(), 'totals' => $totals];
    }
}
