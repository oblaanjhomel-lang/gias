<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * A student who hasn't submitted the skills assessment can't be recommended (409).
 */
class AssessmentIncompleteException extends RuntimeException
{
    /**
     * @param  array{status: string, ready: bool}  $status
     */
    public function __construct(public readonly string $studentName, public readonly array $status)
    {
        parent::__construct("{$studentName} hasn't completed the skills assessment.");
    }

    /**
     * An expected answer (409), not a fault: don't write it to the error log.
     */
    public function report(): void {}

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'reason' => 'assessment_incomplete',
            'status' => $this->status,
        ], 409);
    }
}
