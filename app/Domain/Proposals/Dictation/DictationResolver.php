<?php

namespace App\Domain\Proposals\Dictation;

use App\Domain\Proposals\Services\ProposalPeriod;
use App\Support\LedDuration;
use App\Support\Text;

/**
 * Checks the raw answer of an interpreter against the catalog (demo prototype): unknown ids and
 * codes are dropped, LED seconds go down to the step and the residual, seats to the maximum per club
 * and the residual, the period to the defaults of the season when it is not valid. Every change is
 * told to the agent. SaveDraft checks everything again when the draft is created.
 */
final class DictationResolver
{
    /**
     * @param  array<string, mixed>  $raw
     */
    public function resolve(string $text, string $source, array $raw, DictationCatalog $catalog): DictationResult
    {
        $notes = array_values(array_filter(array_map(
            fn (mixed $note): string => is_string($note) ? trim($note) : '',
            (array) ($raw['not_understood'] ?? []),
        )));

        $clientId = is_numeric($raw['client_id'] ?? null) ? (int) $raw['client_id'] : null;

        if ($clientId !== null && ! array_key_exists($clientId, $catalog->clients)) {
            $clientId = null;
        }

        if ($clientId === null) {
            $notes[] = Text::get('dictation.notes.no_client');
        }

        $season = $catalog->season;
        [$startsOn, $endsOn] = [self::date($raw['starts_on'] ?? null), self::date($raw['ends_on'] ?? null)];

        if ($season !== null) {
            $startsOn ??= ProposalPeriod::defaultStart($season);
            $endsOn ??= ProposalPeriod::defaultEnd($season);

            if (ProposalPeriod::errors($season, $startsOn, $endsOn) !== []) {
                $notes[] = Text::get('dictation.notes.period_reset');
                $startsOn = ProposalPeriod::defaultStart($season);
                $endsOn = ProposalPeriod::defaultEnd($season);
            }
        }

        $clubs = [];

        foreach ((array) ($raw['clubs'] ?? []) as $item) {
            $item = (array) $item;
            $clubId = is_numeric($item['club_id'] ?? null) ? (int) $item['club_id'] : 0;

            if (! array_key_exists($clubId, $catalog->clubs) || array_key_exists($clubId, $clubs)) {
                continue;
            }

            $clubs[$clubId] = $this->club($clubId, $item, $catalog, $notes);
        }

        if ($clubs === []) {
            $notes[] = Text::get('dictation.notes.no_clubs');
        }

        return new DictationResult(
            text: $text,
            source: $source,
            clientId: $clientId,
            clientName: $clientId !== null ? $catalog->clients[$clientId] : null,
            seasonId: $season?->id,
            seasonLabel: $season?->code,
            startsOn: $startsOn,
            endsOn: $endsOn,
            clubs: array_values($clubs),
            notes: array_values(array_unique($notes)),
        );
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  list<string>  $notes
     * @return array{clubId: int, tierId: int|null, ledFormatId: int|null, ledSeconds: int, seats: array<int, int>, lines: list<string>, name: string}
     */
    private function club(int $clubId, array $item, DictationCatalog $catalog, array &$notes): array
    {
        $club = $catalog->clubs[$clubId];
        $name = $club['shortName'];
        $lines = [];

        $tierId = null;
        $tierCode = is_string($item['tier'] ?? null) ? $item['tier'] : null;

        if ($tierCode !== null) {
            if (isset($club['tiers'][$tierCode])) {
                $tierId = $club['tiers'][$tierCode]['id'];
                $lines[] = Text::get('dictation.lines.tier', ['name' => $club['tiers'][$tierCode]['name']]);
            } else {
                $notes[] = Text::get('dictation.notes.tier_unavailable', ['club' => $name]);
            }
        }

        $formatId = null;
        $seconds = 0;
        $formatCode = is_string($item['led_format'] ?? null) ? $item['led_format'] : null;

        if ($formatCode !== null) {
            if (! isset($club['formats'][$formatCode])) {
                $notes[] = Text::get('dictation.notes.format_unavailable', ['club' => $name]);
            } else {
                $format = $club['formats'][$formatCode];
                $step = max(1, $catalog->ledStepSeconds);
                $wanted = is_numeric($item['led_seconds'] ?? null) ? (int) $item['led_seconds'] : 60;
                $seconds = max($step, intdiv($wanted, $step) * $step);

                if ($format['remaining'] !== null && $seconds > $format['remaining']) {
                    $seconds = intdiv($format['remaining'], $step) * $step;
                    $notes[] = Text::get('dictation.notes.led_capped', ['club' => $name, 'duration' => LedDuration::format($seconds)]);
                }

                if ($seconds > 0) {
                    $formatId = $format['id'];
                    $lines[] = Text::get('dictation.lines.led', ['format' => $format['name'], 'duration' => LedDuration::format($seconds)]);
                } else {
                    $seconds = 0;
                }
            }
        }

        $seats = [];
        $total = 0;

        foreach ((array) ($item['seats'] ?? []) as $request) {
            $request = (array) $request;
            $code = is_string($request['variant'] ?? null) ? $request['variant'] : '';
            $count = is_numeric($request['seats'] ?? null) ? (int) $request['seats'] : 0;

            if ($count <= 0) {
                continue;
            }

            if (! isset($club['variants'][$code])) {
                $notes[] = Text::get('dictation.notes.seats_unavailable', ['club' => $name]);

                continue;
            }

            $variant = $club['variants'][$code];
            $allowed = min($count, $catalog->maxSeats - $total, $variant['remaining'] ?? PHP_INT_MAX);

            if ($allowed < $count) {
                $notes[] = Text::get('dictation.notes.seats_capped', ['club' => $name, 'count' => (string) max(0, $allowed)]);
            }

            if ($allowed > 0) {
                $seats[$variant['id']] = ($seats[$variant['id']] ?? 0) + $allowed;
                $total += $allowed;
                $lines[] = Text::get('dictation.lines.seats', ['count' => (string) $allowed, 'variant' => $variant['name']]);
            }
        }

        if ($lines === []) {
            $notes[] = Text::get('dictation.notes.club_empty', ['club' => $name]);
        }

        return ['clubId' => $clubId, 'tierId' => $tierId, 'ledFormatId' => $formatId, 'ledSeconds' => $seconds, 'seats' => $seats, 'lines' => $lines, 'name' => $name];
    }

    private static function date(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 && strtotime($value) !== false ? $value : null;
    }
}
