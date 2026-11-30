<?php

declare(strict_types=1);

namespace Perfscope\Advice;

/**
 * One plain language observation about a profile.
 */
final readonly class Advisory
{
    /**
     * @param string $code short stable identifier, safe to match on in scripts
     * @param string $message sentence shown to the developer
     */
    public function __construct(
        public Severity $severity,
        public string $code,
        public string $message,
    ) {}

    /**
     * @return array<string, string>
     */
    public function toArray(): array
    {
        return [
            'severity' => $this->severity->value,
            'code' => $this->code,
            'message' => $this->message,
        ];
    }
}
