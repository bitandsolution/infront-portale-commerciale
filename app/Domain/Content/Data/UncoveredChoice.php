<?php

namespace App\Domain\Content\Data;

use App\Enums\SlideConditionType;
use App\Support\Text;

/**
 * A partnership tier (not the Libera) or a LED format chosen in a group without any slide of the
 * library that covers it (M08 §10; D-489, D-506, D-508; F6-04): "SS Lazio: nessuna slide per il
 * livello Top" in the club document, "Nessuna slide Infront per il format Domination" in the network
 * one. Kept apart from the warnings of the composition, for who approves; it never blocks.
 */
final readonly class UncoveredChoice
{
    /**
     * @param  SlideConditionType::PartnershipTier|SlideConditionType::LedFormat  $type
     * @param  string|null  $clubName  null in the network document (Infront slides)
     */
    public function __construct(
        public SlideConditionType $type,
        public string $code,
        public string $name,
        public ?string $clubName,
    ) {}

    public function warning(): string
    {
        $kind = $this->type === SlideConditionType::PartnershipTier ? 'tier' : 'format';

        return $this->clubName !== null
            ? Text::get('content.composition.uncovered_'.$kind, ['club' => $this->clubName, 'name' => $this->name])
            : Text::get('content.composition.uncovered_'.$kind.'_network', ['name' => $this->name]);
    }
}
