<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Exceptions\AssistantToolError;
use App\Models\AssistantMessage;
use App\Models\AssistantToolCall;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Throwable;

/**
 * Which read-only tools each role gets, and the ONLY way a tool runs (Module 11). Fails closed:
 * a name outside the caller's role list is denied and logged; input is checked against the
 * tool's JSON Schema (extra fields such as program_id or user_id are rejected); a record outside
 * the caller's scope answers "You don't have access to this record." Every call is logged.
 */
class AssistantToolRegistry
{
    public const NO_ACCESS = 'You don\'t have access to this record.';

    public const NOT_FOR_ROLE = 'That tool isn\'t available for your role.';

    /** @var array<string, class-string<AssistantToolset>> */
    private const TOOLSETS = [
        'student' => StudentAssistantTools::class,
        'coordinator' => CoordinatorAssistantTools::class,
        'partner' => PartnerAssistantTools::class,
        'admin' => AdminAssistantTools::class,
        'dean' => AdminAssistantTools::class, // same tools, held to the dean's institute by programScope()
    ];

    /**
     * The tool definitions sent to the API for this role (and only this role).
     *
     * @return list<array{name: string, description: string, input_schema: array<string, mixed>}>
     */
    public function toolsFor(UserRole $role): array
    {
        return $this->toolset($role)->definitions();
    }

    /**
     * Run one tool_use block for the user and log it against the assistant reply.
     *
     * @return array{content: string, is_error: bool, status: string}
     */
    public function execute(User $user, string $name, mixed $input, AssistantMessage $reply): array
    {
        $started = hrtime(true);
        $toolset = $this->toolset($user->role);
        $definition = collect($toolset->definitions())->firstWhere('name', $name);

        if ($definition === null) {
            Log::warning('GIAS Assistant: tool denied for role', ['user_id' => $user->id, 'role' => $user->role->value, 'tool' => $name]);
            $result = $this->result(AssistantToolCall::DENIED, ['error' => self::NOT_FOR_ROLE], true);
        } elseif (($invalid = $this->validate($definition['input_schema'], $input)) !== null) {
            $result = $this->result(AssistantToolCall::ERROR, ['error' => "Invalid tool input: {$invalid}"], true);
        } else {
            $result = $this->run($toolset, $user, $name, (array) $input);
        }

        AssistantToolCall::create([
            'assistant_message_id' => $reply->id,
            'tool_name' => mb_substr($name, 0, 100),
            'input' => is_array($input) ? $input : ['_raw' => $input],
            'status' => $result['status'],
            'duration_ms' => (int) round((hrtime(true) - $started) / 1_000_000),
            'created_at' => now(),
        ]);

        return $result;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{content: string, is_error: bool, status: string}
     */
    private function run(AssistantToolset $toolset, User $user, string $name, array $input): array
    {
        try {
            return $this->result(AssistantToolCall::OK, $toolset->call($user, $name, $input), false);
        } catch (AuthorizationException|AccessDeniedHttpException|ModelNotFoundException) {
            return $this->result(AssistantToolCall::DENIED, ['error' => self::NO_ACCESS], true);
        } catch (AssistantToolError $e) {
            return $this->result(AssistantToolCall::ERROR, ['error' => $e->getMessage()], true);
        } catch (Throwable $e) {
            Log::error('GIAS Assistant: tool failed', ['tool' => $name, 'exception' => $e::class, 'message' => $e->getMessage()]);

            return $this->result(AssistantToolCall::ERROR, ['error' => 'That lookup failed. Please try again.'], true);
        }
    }

    /**
     * Minimal JSON Schema check for our tool schemas: an object, no unknown fields, required
     * fields present, string types, enums and max lengths. Returns the problem, or null.
     *
     * @param  array<string, mixed>  $schema
     */
    public function validate(array $schema, mixed $input): ?string
    {
        if (! is_array($input) || (array_is_list($input) && $input !== [])) {
            return 'expected an object';
        }
        $properties = (array) $schema['properties'];

        foreach (array_keys($input) as $field) {
            if (! array_key_exists($field, $properties)) {
                return "unexpected field \"{$field}\"";
            }
        }
        foreach ($schema['required'] ?? [] as $field) {
            if (! array_key_exists($field, $input)) {
                return "missing \"{$field}\"";
            }
        }
        foreach ($input as $field => $value) {
            $rule = $properties[$field];
            if (($rule['type'] ?? null) === 'string') {
                if (! is_string($value) || trim($value) === '') {
                    return "\"{$field}\" must be a non-empty string";
                }
                if (isset($rule['maxLength']) && mb_strlen($value) > $rule['maxLength']) {
                    return "\"{$field}\" is too long";
                }
                if (isset($rule['enum']) && ! in_array($value, $rule['enum'], true)) {
                    return "\"{$field}\" must be one of: ".implode(', ', $rule['enum']);
                }
            }
        }

        return null;
    }

    private function toolset(UserRole $role): AssistantToolset
    {
        return app(self::TOOLSETS[$role->value]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{content: string, is_error: bool, status: string}
     */
    private function result(string $status, array $data, bool $isError): array
    {
        return [
            'content' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION),
            'is_error' => $isError,
            'status' => $status,
        ];
    }
}
