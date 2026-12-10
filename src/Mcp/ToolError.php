<?php

declare(strict_types=1);

namespace Estafette\Mcp;

/**
 * A failure reported to the agent as a tool result with isError = true,
 * so the model can read it and adapt (wrong folder, bad argument…).
 */
final class ToolError extends \RuntimeException
{
}
