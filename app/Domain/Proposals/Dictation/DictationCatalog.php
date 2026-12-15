<?php

namespace App\Domain\Proposals\Dictation;

use App\Domain\Inventory\Data\ClubSellability;
use App\Domain\Inventory\Data\SellableOption;
use App\Domain\Inventory\Services\SellableOptions;
use App\Domain\Proposals\Services\ProposalPeriod;
use App\Domain\Settings\Services\Settings;
use App\Enums\SellableStatus;
use App\Models\Client;
use App\Models\Season;
use App\Models\User;
use App\Support\Sports\NameNormalizer;

/**
 * What the dictation can choose for an agent (D-531): the agent's own active clients, the
 * default season with its limits, the selectable clubs of the season with the options on sale
 * (SellableOptions), the LED step and the maximum seats per club. The interpreters see only this,
 * so they never invent a client, a club or an option.
 */
final readonly class DictationCatalog
{
    /**
     * @param  array<int, string>  $clients  id → company name
     * @param  array<int, array{name: string, shortName: string, aliases: list<string>, tiers: array<string, array{id: int, name: string, free: bool}>, formats: array<string, array{id: int, name: string, remaining: int|null}>, variants: array<string, array{id: int, name: string, remaining: int|null}>}>  $clubs
     */
    public function __construct(
        public ?Season $season,
        public array $clients,
        public array $clubs,
        public int $ledStepSeconds,
        public int $maxSeats,
    ) {}

    public static function for(User $agent): self
    {
        $season = app(ProposalPeriod::class)->defaultSeason();
        $settings = app(Settings::class);

        $clients = Client::query()
            ->visibleTo($agent)
            ->where('owner_id', $agent->id)
            ->where('is_active', true)
            ->whereNull('merged_into_id')
            ->orderBy('company_name')
            ->pluck('company_name', 'id')
            ->all();

        $clubs = [];

        if ($season !== null) {
            foreach (app(SellableOptions::class)->selectableClubs($season) as $sellability) {
                $club = $sellability->club;
                $club->loadMissing('aliases');
                $clubs[$club->id] = [
                    'name' => $club->name,
                    'shortName' => $club->short_name,
                    'aliases' => array_values(array_map(strval(...), $club->aliases->pluck('alias')->all())),
                    'tiers' => self::options($sellability->partnership, fn (SellableOption $o): array => ['id' => $o->valueId, 'name' => $o->name, 'free' => $o->isFreePackage]),
                    'formats' => self::options($sellability->led, fn (SellableOption $o): array => ['id' => $o->valueId, 'name' => $o->name, 'remaining' => $o->remaining]),
                    'variants' => self::options($sellability->hospitality, fn (SellableOption $o): array => ['id' => $o->valueId, 'name' => $o->name, 'remaining' => $o->remaining]),
                ];
            }
        }

        return new self($season, $clients, $clubs, $settings->ledStepSeconds(), $settings->hospitalityMaxSeats());
    }

    /**
     * Only the options on sale now (available), by code.
     *
     * @template T of array
     *
     * @param  list<SellableOption>  $options
     * @param  callable(SellableOption): T  $map
     * @return array<string, T>
     */
    private static function options(array $options, callable $map): array
    {
        $result = [];

        foreach (ClubSellability::visible($options) as $option) {
            if ($option->status === SellableStatus::Available) {
                $result[$option->code] = $map($option);
            }
        }

        return $result;
    }

    /**
     * Names a dictated word can match for a club: name, short name and aliases, normalized.
     *
     * @return list<string>
     */
    public function clubNames(int $clubId): array
    {
        $club = $this->clubs[$clubId];

        return array_values(array_unique(array_filter(array_map(
            NameNormalizer::normalize(...),
            [$club['name'], $club['shortName'], ...$club['aliases']],
        ))));
    }

    /**
     * Text description for the model: one block per club with the codes it can use.
     */
    public function describe(): string
    {
        $lines = [];
        $lines[] = 'Stagione: '.($this->season !== null ? $this->season->code.' (dal '.$this->season->starts_on->format('Y-m-d').' al '.$this->season->ends_on->format('Y-m-d').')' : 'nessuna');
        $lines[] = 'Passo dei LED: '.$this->ledStepSeconds.' secondi. Massimo posti hospitality per club: '.$this->maxSeats.'.';
        $lines[] = '';
        $lines[] = 'Clienti dell\'agente (client_id: ragione sociale):';

        foreach ($this->clients as $id => $name) {
            $lines[] = "- {$id}: {$name}";
        }

        $lines[] = '';
        $lines[] = 'Club vendibili (club_id: nome; pacchetti, format LED con residuo in secondi a partita, varianti hospitality con posti residui):';

        foreach ($this->clubs as $id => $club) {
            $aliases = $club['aliases'] !== [] ? ' (detto anche: '.implode(', ', $club['aliases']).')' : '';
            $lines[] = "- {$id}: {$club['name']} / {$club['shortName']}{$aliases}";
            $lines[] = '  pacchetti: '.self::codes($club['tiers'], fn (array $o): string => $o['name'].($o['free'] ? ' (Libera, senza contatore)' : ''));
            $lines[] = '  format LED: '.self::codes($club['formats'], fn (array $o): string => $o['name'].($o['remaining'] !== null ? ', residuo '.$o['remaining'].'″' : ''));
            $lines[] = '  hospitality: '.self::codes($club['variants'], fn (array $o): string => $o['name'].($o['remaining'] !== null ? ', residuo '.$o['remaining'].' posti' : ''));
        }

        return implode("\n", $lines);
    }

    /**
     * @param  array<string, array<string, mixed>>  $options
     * @param  callable(array<string, mixed>): string  $label
     */
    private static function codes(array $options, callable $label): string
    {
        if ($options === []) {
            return 'nessuno';
        }

        return implode('; ', array_map(fn (string $code): string => $code.' = '.$label($options[$code]), array_keys($options)));
    }

    /**
     * Every code of a kind used by at least one club (the enums of the answer schema).
     *
     * @param  'tiers'|'formats'|'variants'  $kind
     * @return list<string>
     */
    public function allCodes(string $kind): array
    {
        $codes = [];

        foreach ($this->clubs as $club) {
            foreach (array_keys($club[$kind]) as $code) {
                $codes[$code] = true;
            }
        }

        return array_map('strval', array_keys($codes));
    }
}
