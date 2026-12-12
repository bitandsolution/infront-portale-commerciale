<?php

namespace App\Domain\Reels\Data;

/**
 * A club of the reel, from a row of the frozen version: names, colours and logo of the club, the
 * partnership tier, the LED format with seconds and spots per match, the home matches, the seats.
 */
final readonly class ReelClub
{
    /**
     * @param  list<array{name: string, seats: int}>  $seats
     */
    public function __construct(
        public string $name,
        public string $shortName,
        public ?string $stadium,
        public ?string $logoPath,
        public string $color,
        public ?string $tier,
        public ?string $formatCode,
        public ?string $formatName,
        public int $ledSeconds,
        public int $matches,
        public array $seats,
    ) {}

    /** Spots of 15″ per match (D-093). */
    public function spotsPerMatch(): int
    {
        return intdiv($this->ledSeconds, 15);
    }

    public function seatCount(): int
    {
        return array_sum(array_column($this->seats, 'seats'));
    }
}
