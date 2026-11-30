<?php

declare(strict_types=1);

namespace Perfscope\Advice;

/**
 * How seriously an advisory should be taken.
 */
enum Severity: string
{
    /** Worth knowing, but not necessarily a problem. */
    case Info = 'info';

    /** Likely to distort the measurements or hurt real performance. */
    case Warning = 'warning';
}
