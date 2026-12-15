<?php

namespace App\Domain\Proposals\Dictation;

use App\Domain\Proposals\Data\DraftClubData;
use App\Domain\Proposals\Data\DraftData;
use App\Domain\Proposals\Data\SpecialRequestData;

/**
 * Checked outcome of a dictation (D-531): the choices that the configurator accepts, the
 * lines shown to the agent and what was not understood. Kept in the session between "Interpreta"
 * and "Crea la bozza", so it is plain arrays.
 */
final readonly class DictationResult
{
    /**
     * @param  list<array{clubId: int, tierId: int|null, ledFormatId: int|null, ledSeconds: int, seats: array<int, int>, lines: list<string>, name: string}>  $clubs
     * @param  list<string>  $notes
     */
    public function __construct(
        public string $text,
        public string $source,
        public ?int $clientId,
        public ?string $clientName,
        public ?int $seasonId,
        public ?string $seasonLabel,
        public ?string $startsOn,
        public ?string $endsOn,
        public array $clubs,
        public array $notes,
    ) {}

    public function canCreate(): bool
    {
        return $this->clientId !== null;
    }

    public function draftData(?SpecialRequestData $specialRequest = null): DraftData
    {
        return new DraftData(
            clientId: (int) $this->clientId,
            seasonId: $this->seasonId,
            startsOn: $this->startsOn,
            endsOn: $this->endsOn,
            clubs: array_map(fn (array $club): DraftClubData => new DraftClubData(
                clubId: $club['clubId'],
                tierId: $club['tierId'],
                ledFormatId: $club['ledFormatId'],
                ledSeconds: $club['ledSeconds'],
                seats: $club['seats'],
            ), $this->clubs),
            specialRequest: $specialRequest,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return get_object_vars($this);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(...$data);
    }
}
