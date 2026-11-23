<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A tool could not answer (e.g. an ambiguous name). Returned to the model as a tool_result
 * with is_error: true; never an HTTP error.
 */
class AssistantToolError extends RuntimeException {}
