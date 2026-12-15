<?php

namespace App\Domain\Proposals\Data;

/**
 * The special request of a group as the agent writes it (D-532): the tick "Richiesta speciale" and
 * the free text, at most MAX_LENGTH characters. The text is kept even without the tick.
 */
final readonly class SpecialRequestData
{
    public const MAX_LENGTH = 2000;

    public function __construct(
        public bool $requested,
        public string $text,
    ) {}

    /** What the group shows and the audit records: the text with the tick, otherwise null. */
    public function value(): ?string
    {
        return $this->requested ? $this->text : null;
    }
}
