<?php

declare(strict_types=1);

namespace Perfscope\Exception;

use RuntimeException;

/**
 * Raised when Perfscope cannot do what it was asked to do.
 *
 * By default the profiler is forgiving and never interrupts the application it
 * is measuring. This exception is only thrown from places where silence would
 * hide a real problem, such as a report file that cannot be written, or when
 * strict mode is switched on in the configuration.
 */
final class ProfilerException extends RuntimeException {}
