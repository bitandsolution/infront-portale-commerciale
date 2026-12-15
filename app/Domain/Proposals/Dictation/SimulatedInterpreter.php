<?php

namespace App\Domain\Proposals\Dictation;

use App\Models\Club;
use App\Support\Sports\NameNormalizer;
use App\Support\Text;
use Illuminate\Support\Carbon;

/**
 * Interpretation without the AI (demo prototype, fallback when there is no API key or the API does
 * not answer): names of clients, clubs, packages, formats and variants recognized in the normalized
 * text, numbers in digits or words, months for the period. The same choices go to every club named.
 */
final class SimulatedInterpreter implements DictationInterpreter
{
    private const NUMBERS = [
        'UN' => 1, 'UNO' => 1, 'UNA' => 1, 'DUE' => 2, 'TRE' => 3, 'QUATTRO' => 4, 'CINQUE' => 5,
        'SEI' => 6, 'SETTE' => 7, 'OTTO' => 8, 'NOVE' => 9, 'DIECI' => 10,
    ];

    private const MONTHS = [
        'GENNAIO' => 1, 'FEBBRAIO' => 2, 'MARZO' => 3, 'APRILE' => 4, 'MAGGIO' => 5, 'GIUGNO' => 6,
        'LUGLIO' => 7, 'AGOSTO' => 8, 'SETTEMBRE' => 9, 'OTTOBRE' => 10, 'NOVEMBRE' => 11, 'DICEMBRE' => 12,
    ];

    /** Spoken names of the system formats, besides their name and code. */
    private const FORMAT_WORDS = [
        'FILA_1' => ['PRIMA FILA', '1A FILA', 'FILA 1'],
        'FILA_2' => ['SECONDA FILA', '2A FILA', 'FILA 2'],
    ];

    /** Legal forms and generic words never enough to recognize a client. */
    private const CLIENT_NOISE = ['S', 'P', 'A', 'R', 'L', 'SPA', 'SRL', 'SNC', 'SAS', 'SRLS', 'SOCIETA', 'GRUPPO'];

    public function name(): string
    {
        return 'simulated';
    }

    public function interpret(string $text, DictationCatalog $catalog, string $today): array
    {
        $words = ' '.self::normalize($text).' ';

        $clubIds = $this->clubs($words, $catalog);
        $tierCode = $this->tier($words, $catalog);
        [$formatCode, $seconds] = $this->led($words, $catalog);
        $seats = $this->seats($words, $catalog);

        $clubs = array_map(fn (int $clubId): array => [
            'club_id' => $clubId,
            'tier' => $tierCode,
            'led_format' => $formatCode,
            'led_seconds' => $seconds,
            'seats' => $seats,
        ], $clubIds);

        [$startsOn, $endsOn] = $this->period($words, $catalog);

        return [
            'client_id' => $this->client($words, $catalog),
            'starts_on' => $startsOn,
            'ends_on' => $endsOn,
            'clubs' => $clubs,
            'not_understood' => $this->unsellableClubs($words, $catalog),
        ];
    }

    /** Decimal numbers survive the normalization: "1,5" → "1DEC5". */
    private static function normalize(string $text): string
    {
        return NameNormalizer::normalize((string) preg_replace('/(\d+)[,.](\d+)/', '$1DEC$2', $text));
    }

    private static function contains(string $words, string $name): bool
    {
        return $name !== '' && str_contains($words, ' '.$name.' ');
    }

    private function client(string $words, DictationCatalog $catalog): ?int
    {
        $best = null;
        $bestScore = 0;

        foreach ($catalog->clients as $id => $name) {
            $tokens = array_values(array_filter(
                explode(' ', self::normalize($name)),
                fn (string $token): bool => mb_strlen($token) >= 3 && ! in_array($token, self::CLIENT_NOISE, true),
            ));
            $score = 0;

            foreach ($tokens as $token) {
                if (self::contains($words, $token)) {
                    $score += mb_strlen($token);
                }
            }

            if ($score > $bestScore) {
                $best = $id;
                $bestScore = $score;
            }
        }

        return $best;
    }

    /**
     * @return list<int>
     */
    private function clubs(string $words, DictationCatalog $catalog): array
    {
        $found = [];

        foreach (array_keys($catalog->clubs) as $clubId) {
            foreach ($catalog->clubNames($clubId) as $name) {
                $position = mb_strpos($words, ' '.$name.' ');

                if ($position !== false) {
                    $found[$clubId] = min($found[$clubId] ?? PHP_INT_MAX, $position);
                }
            }
        }

        asort($found);

        return array_keys($found);
    }

    /**
     * Clubs of the portal named in the text but not sellable in the season.
     *
     * @return list<string>
     */
    private function unsellableClubs(string $words, DictationCatalog $catalog): array
    {
        $notes = [];

        foreach (Club::query()->where('is_active', true)->whereNotIn('id', array_keys($catalog->clubs))->get(['id', 'name', 'short_name']) as $club) {
            foreach ([$club->name, $club->short_name] as $name) {
                if (self::contains($words, NameNormalizer::normalize($name))) {
                    $notes[] = Text::get('dictation.notes.club_not_sellable', ['club' => $club->short_name]);
                    break;
                }
            }
        }

        return $notes;
    }

    private function tier(string $words, DictationCatalog $catalog): ?string
    {
        $best = null;
        $bestLength = 0;

        foreach ($catalog->clubs as $club) {
            foreach ($club['tiers'] as $code => $tier) {
                foreach ([self::normalize($tier['name']), str_replace('_', ' ', $code)] as $name) {
                    if (mb_strlen($name) > $bestLength && $this->tierMentioned($words, $name)) {
                        $best = $code;
                        $bestLength = mb_strlen($name);
                    }
                }
            }
        }

        return $best;
    }

    /** A package name counts unless it follows "posti" or "hospitality" (variant with the same name). */
    private function tierMentioned(string $words, string $name): bool
    {
        $offset = 0;

        while (($position = mb_strpos($words, ' '.$name.' ', $offset)) !== false) {
            $before = mb_substr($words, max(0, $position - 25), min(25, $position));

            if (! preg_match('/(POSTI|POSTO|HOSPITALITY)(\s+\S+)?\s*$/', $before)) {
                return true;
            }

            $offset = $position + 1;
        }

        return false;
    }

    /**
     * @return array{0: string|null, 1: int|null}
     */
    private function led(string $words, DictationCatalog $catalog): array
    {
        $format = null;

        foreach ($catalog->clubs as $club) {
            foreach ($club['formats'] as $code => $option) {
                $names = [self::normalize($option['name']), str_replace('_', ' ', $code), ...(self::FORMAT_WORDS[$code] ?? [])];

                foreach ($names as $name) {
                    if ($format === null && self::contains($words, $name)) {
                        $format = $code;
                    }
                }
            }
        }

        if ($format === null) {
            return [null, null];
        }

        $number = '(\d+(?:DEC\d+)?|'.implode('|', array_keys(self::NUMBERS)).')';
        $seconds = null;

        if (preg_match('/ MEZZO MINUTO /', $words)) {
            $seconds = 30;
        } elseif (preg_match('/ '.$number.' MINUT[OI]( E MEZZO)? /', $words, $match)) {
            $seconds = (int) round(self::number($match[1]) * 60) + (isset($match[2]) && $match[2] !== '' ? 30 : 0);
        } elseif (preg_match('/ '.$number.' SECONDI /', $words, $match)) {
            $seconds = (int) round(self::number($match[1]));
        }

        return [$format, $seconds ?? 60];
    }

    /**
     * @return list<array{variant: string, seats: int}>
     */
    private function seats(string $words, DictationCatalog $catalog): array
    {
        $number = '(\d+|'.implode('|', array_keys(self::NUMBERS)).')';

        if (! preg_match('/ '.$number.' POST[IO]((?: \S+){0,3}) /', $words, $match)) {
            return [];
        }

        $variants = [];

        foreach ($catalog->clubs as $club) {
            foreach ($club['variants'] as $code => $option) {
                $variants[$code] ??= self::normalize($option['name']);
            }
        }

        if ($variants === []) {
            return [];
        }

        $chosen = array_key_first($variants);
        $tail = ' '.trim($match[2]).' ';

        foreach ($variants as $code => $name) {
            if (self::contains($tail, $name) || preg_match('/ HOSPITALITY '.preg_quote($name, '/').' /', $words)) {
                $chosen = $code;
                break;
            }
        }

        return [['variant' => (string) $chosen, 'seats' => (int) self::number($match[1])]];
    }

    private static function number(string $token): float
    {
        return self::NUMBERS[$token] ?? (float) str_replace('DEC', '.', $token);
    }

    /**
     * "da ottobre", "fino a marzo", "a fine stagione": first and last day of the month in the season.
     *
     * @return array{0: string|null, 1: string|null}
     */
    private function period(string $words, DictationCatalog $catalog): array
    {
        $season = $catalog->season;

        if ($season === null) {
            return [null, null];
        }

        $months = implode('|', array_keys(self::MONTHS));
        $start = null;
        $end = null;

        if (preg_match('/ (?:DA|DAL MESE DI|A PARTIRE DA|DALL INIZIO DI) ('.$months.') /', $words, $match)) {
            $start = self::inSeason($season->starts_on, self::MONTHS[$match[1]])->startOfMonth()->toDateString();
        }

        if (preg_match('/ (?:FINO A|FINO AL MESE DI|A|AD) ('.$months.') /', $words, $match)) {
            $end = self::inSeason($season->starts_on, self::MONTHS[$match[1]])->endOfMonth()->toDateString();
        }

        if (preg_match('/ FINE (?:DELLA )?STAGIONE /', $words)) {
            $end = $season->ends_on->toDateString();
        }

        return [$start, $end];
    }

    /** The month of the season: from the starting month on in the first year, before it in the second. */
    private static function inSeason(Carbon $seasonStart, int $month): Carbon
    {
        $year = $month >= $seasonStart->month ? $seasonStart->year : $seasonStart->year + 1;

        return Carbon::create($year, $month, 1) ?? $seasonStart->copy();
    }
}
