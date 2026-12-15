<?php

namespace App\Services;

use App\Exceptions\AssistantToolError;
use App\Models\User;

/**
 * Base for the per-role GIAS Assistant tool classes (Module 11). Every tool is READ-ONLY and
 * scoped to the authenticated user through the existing services and policies; no tool input
 * can widen that scope. Subclasses list their tools in definitions() and implement one method
 * per tool, named after it in camelCase (get_my_profile → getMyProfile).
 */
abstract class AssistantToolset
{
    /**
     * Tool definitions sent to the Messages API: name, description, input_schema.
     *
     * @return list<array{name: string, description: string, input_schema: array<string, mixed>}>
     */
    abstract public function definitions(): array;

    /**
     * Run a tool already validated by AssistantToolRegistry.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function call(User $user, string $name, array $input): array
    {
        $method = lcfirst(str_replace('_', '', ucwords($name, '_')));

        return $this->{$method}($user, $input);
    }

    /**
     * @param  array<string, array<string, mixed>>  $properties
     * @param  list<string>  $required
     * @return array{name: string, description: string, input_schema: array<string, mixed>}
     */
    protected static function tool(string $name, string $description, array $properties = [], array $required = []): array
    {
        $schema = ['type' => 'object', 'properties' => (object) $properties, 'additionalProperties' => false];
        if ($required !== []) {
            $schema['required'] = $required;
        }

        return ['name' => $name, 'description' => $description, 'input_schema' => $schema];
    }

    /**
     * @param  list<string>  $values
     * @return array<string, mixed>
     */
    protected static function enum(array $values, string $description): array
    {
        return ['type' => 'string', 'enum' => $values, 'description' => $description];
    }

    /**
     * @return array<string, mixed>
     */
    protected static function text(string $description, int $maxLength = 100): array
    {
        return ['type' => 'string', 'maxLength' => $maxLength, 'description' => $description];
    }

    /**
     * Revision R5: the optional `month` input of the hours tools (DTR summary for a month).
     *
     * @return array<string, mixed>
     */
    protected static function monthInput(): array
    {
        return self::text('Optional: a month as YYYY-MM (e.g. 2026-11) to include that month\'s Daily Time Record summary: days logged, total hours, late entries.', 7);
    }

    /**
     * The validated `month` input, or null when not given.
     *
     * @param  array<string, mixed>  $input
     */
    protected static function month(array $input): ?string
    {
        $month = $input['month'] ?? null;
        if ($month !== null && ! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            self::fail('Use a month like 2026-11 (YYYY-MM).');
        }

        return $month;
    }

    protected static function maxRows(): int
    {
        return (int) config('gias.assistant.max_rows', 20);
    }

    /**
     * Cap a list at max_rows and say how many there were in total.
     *
     * @param  iterable<array<string, mixed>>  $rows
     * @return array{rows: list<array<string, mixed>>, total: int, truncated: bool}
     */
    protected static function rows(iterable $rows): array
    {
        $all = collect($rows)->values();

        return [
            'rows' => $all->take(self::maxRows())->all(),
            'total' => $all->count(),
            'truncated' => $all->count() > self::maxRows(),
        ];
    }

    /** Text people wrote (tasks, notes): shortened, and marked as data by the field name. */
    protected static function userText(?string $value, int $max = 200): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = trim(preg_replace('/\s+/', ' ', $value) ?? '');

        return mb_strlen($value) > $max ? mb_substr($value, 0, $max - 1).'…' : $value;
    }

    protected static function fail(string $message): never
    {
        throw new AssistantToolError($message);
    }
}
