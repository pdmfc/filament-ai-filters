<?php

declare(strict_types=1);

namespace Pdmfc\FilamentAiFilters;

use RuntimeException;

/**
 * A condition that the table does not allow. The message is shown to the user.
 */
final class ConditionException extends RuntimeException {}
