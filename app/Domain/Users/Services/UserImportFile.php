<?php

namespace App\Domain\Users\Services;

use App\Domain\Users\Data\UserImportRow;
use App\Domain\Users\Exceptions\UserActionNotAllowed;

/**
 * Reads the CSV of the users prepared by Antonio from the dump of the old system (D-229, D-529):
 * a header row with the columns nome, cognome, email, ruolo and the optional telefono, in any
 * order, separated by commas or semicolons, UTF-8 (a BOM is ignored). HTML entities of the old
 * texts are decoded ("Nicol&ograve;" → "Nicolò"). The file stays out of the repository (§7).
 */
final class UserImportFile
{
    public const array COLUMNS = ['nome', 'cognome', 'email', 'ruolo'];

    public const string PHONE = 'telefono';

    /**
     * @return list<UserImportRow>
     */
    public function read(string $path): array
    {
        $contents = is_file($path) ? file_get_contents($path) : false;

        if ($contents === false) {
            throw UserActionNotAllowed::importFileUnreadable($path);
        }

        $contents = (string) preg_replace('/^\xEF\xBB\xBF/', '', $contents);
        $lines = preg_split('/\r\n|\n|\r/', $contents) ?: [];
        $header = array_shift($lines) ?? '';
        $separator = substr_count($header, ';') > substr_count($header, ',') ? ';' : ',';
        $columns = array_map(fn (?string $name): string => strtolower(trim((string) $name)), str_getcsv($header, $separator, '"', ''));
        $positions = [];

        foreach (self::COLUMNS as $column) {
            $position = array_search($column, $columns, true);

            if ($position === false) {
                throw UserActionNotAllowed::importFileColumns(implode(', ', self::COLUMNS));
            }

            $positions[$column] = $position;
        }

        $phone = array_search(self::PHONE, $columns, true);
        $rows = [];

        foreach ($lines as $index => $line) {
            if (trim($line) === '') {
                continue;
            }

            $cells = str_getcsv($line, $separator, '"', '');
            $value = fn (int|false $position): string => $position === false ? '' : self::text($cells[$position] ?? '');

            $rows[] = new UserImportRow(
                line: $index + 2,
                firstName: $value($positions['nome']),
                lastName: $value($positions['cognome']),
                email: mb_strtolower($value($positions['email'])),
                role: mb_strtolower($value($positions['ruolo'])),
                phone: $value($phone),
            );
        }

        return $rows;
    }

    private static function text(?string $value): string
    {
        return trim(html_entity_decode((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}
