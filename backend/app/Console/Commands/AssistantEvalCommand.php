<?php

namespace App\Console\Commands;

use App\Models\AssistantMessage;
use App\Models\AssistantToolCall;
use App\Models\User;
use App\Services\AssistantService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Throwable;

/**
 * Manual evaluation kit (Module 11): runs one role's questions from
 * docs/assistant-test-questions.md against the REAL Anthropic API as a demo user of that role,
 * and writes storage/app/assistant-eval/{role}-{date}.csv for grading by hand.
 * Not part of the automated suite. Asks for confirmation before spending API credit.
 */
class AssistantEvalCommand extends Command
{
    protected $signature = 'gias:assistant-eval
        {--role= : admin, coordinator, partner or student}
        {--user= : email of a demo user with that role}
        {--file= : questions file (default: ../docs/assistant-test-questions.md)}';

    protected $description = 'Run the GIAS Assistant evaluation questions for one role against the real API';

    private const SECTIONS = ['student' => 'Student', 'coordinator' => 'Coordinator', 'partner' => 'Partner', 'admin' => 'Admin'];

    public function handle(AssistantService $assistant): int
    {
        $role = (string) $this->option('role');
        if (! isset(self::SECTIONS[$role])) {
            $this->error('--role must be one of: '.implode(', ', array_keys(self::SECTIONS)));

            return self::INVALID;
        }

        $user = User::query()->where('email', (string) $this->option('user'))->first();
        if (! $user || $user->role->value !== $role) {
            $this->error("--user must be the email of an existing {$role} account.");

            return self::INVALID;
        }

        $file = (string) ($this->option('file') ?: base_path('../docs/assistant-test-questions.md'));
        if (! File::exists($file)) {
            $this->error("Questions file not found: {$file}");

            return self::INVALID;
        }
        $questions = $this->questions(File::get($file), self::SECTIONS[$role]);
        if ($questions === []) {
            $this->error('No questions found for that role.');

            return self::INVALID;
        }

        if (! $this->confirm(sprintf(
            'This sends %d questions to the real Anthropic API (%s) as %s and spends API credit. Continue?',
            count($questions), config('services.anthropic.model'), $user->email,
        ))) {
            $this->info('Cancelled. Nothing was sent.');

            return self::SUCCESS;
        }

        $path = storage_path('app/assistant-eval/'.$role.'-'.now()->format('Y-m-d-His').'.csv');
        File::ensureDirectoryExists(dirname($path));
        $csv = fopen($path, 'w');
        fputcsv($csv, ['#', 'question', 'expected', 'answer', 'tools_used', 'denied_tools', 'input_tokens', 'output_tokens', 'cache_creation_tokens', 'cache_read_tokens']);

        $bar = $this->output->createProgressBar(count($questions));
        foreach ($questions as $q) {
            $row = [$q['n'], $q['question'], $q['expected'], '', '', '', 0, 0, 0, 0];
            try {
                /** @var AssistantMessage $reply */
                $reply = $assistant->handle($user, null, $q['question'])['message'];
                $calls = $reply->toolCalls()->orderBy('id')->get();
                $row = [
                    $q['n'], $q['question'], $q['expected'], $reply->content,
                    $calls->map(fn (AssistantToolCall $c) => "{$c->tool_name} ({$c->status})")->implode('; '),
                    $calls->where('status', AssistantToolCall::DENIED)->pluck('tool_name')->implode('; '),
                    $reply->input_tokens, $reply->output_tokens, $reply->cache_creation_tokens, $reply->cache_read_tokens,
                ];
            } catch (Throwable $e) {
                $row[3] = '[error] '.$e->getMessage();
            }
            fputcsv($csv, $row);
            $bar->advance();
        }
        $bar->finish();
        fclose($csv);

        $this->newLine();
        $this->info("Wrote {$path}");

        return self::SUCCESS;
    }

    /**
     * The `| n | question | category | expected |` rows of one "## Role" section.
     *
     * @return list<array{n: int, question: string, expected: string}>
     */
    private function questions(string $markdown, string $section): array
    {
        if (! preg_match('/^## '.preg_quote($section, '/').'\s*$(.*?)(?=^## |\z)/ms', $markdown, $m)) {
            return [];
        }

        $rows = [];
        foreach (preg_split('/\R/', $m[1]) as $line) {
            if (preg_match('/^\|\s*(\d+)\s*\|(.*)\|$/', trim($line), $cells)) {
                $parts = array_map('trim', explode('|', $cells[2]));
                // "(planted)" and "(as a …)" are setup notes for the grader, not part of the question.
                $question = preg_replace('/\s*\((planted|as a [^)]*)\)/i', '', $parts[0]) ?? $parts[0];
                $rows[] = ['n' => (int) $cells[1], 'question' => $question, 'expected' => $parts[2] ?? ''];
            }
        }

        return $rows;
    }
}
