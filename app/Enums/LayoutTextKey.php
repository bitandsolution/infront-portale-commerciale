<?php

namespace App\Enums;

use App\Support\Text;

/**
 * The fixed texts of the layouts that admin and manager can change (D-202, D-518; F7-01). The value is
 * "<layout_code>.<key>" of the table layout_texts; label, help and default text come from
 * lang/it/documents.php ("layout_texts"). Placeholders in braces are replaced by the document: a text
 * that drops one of them is refused.
 */
enum LayoutTextKey: string
{
    // Recaps (layout-dinamici §4.8, §4.9, §4.10).
    case VatNote = 'recap.vat_note';
    case RelegationNote = 'network_recap.relegation_note';
    // KPI campagna (§4.4): the sentence written by the system, with and without the top matches.
    case MatchesSentence = 'campaign_kpis.matches_sentence';
    case TopMatchesSentence = 'campaign_kpis.top_matches_sentence';
    // KPI layouts (§4.3…§4.7): a missing value (M09 RB-10, D-520) and the note of the sources.
    case MissingValue = 'kpis.missing_value';
    case SourcesNote = 'club_kpis.sources_note';

    /** Language of the texts in release 1.0 (D-124). */
    public const LANGUAGE = 'it';

    public function layoutCode(): string
    {
        return explode('.', $this->value)[0];
    }

    public function key(): string
    {
        return explode('.', $this->value)[1];
    }

    /**
     * Placeholders the text must contain, e.g. "{partite}".
     *
     * @return list<string>
     */
    public function placeholders(): array
    {
        return match ($this) {
            self::MatchesSentence => ['{partite}'],
            self::TopMatchesSentence => ['{partite}', '{top}'],
            self::SourcesNote => ['{fonti}'],
            default => [],
        };
    }

    /** Maximum length of the text, the size of its box in the layout. */
    public function maxLength(): int
    {
        return match ($this) {
            self::MissingValue => 10,
            self::VatNote => 100,
            self::MatchesSentence, self::TopMatchesSentence => 160,
            self::RelegationNote, self::SourcesNote => 300,
        };
    }

    public function defaultText(): string
    {
        return Text::get('documents.layout_texts.'.$this->field().'.default');
    }

    public function label(): string
    {
        return Text::get('documents.layout_texts.'.$this->field().'.label');
    }

    public function help(): string
    {
        return Text::get('documents.layout_texts.'.$this->field().'.help');
    }

    /** Group of the page "Testi dei layout": the layout the text belongs to. */
    public function group(): string
    {
        return Text::get('documents.layout_texts.groups.'.$this->layoutCode());
    }

    /** Name of the text in lang and in the forms, e.g. "vat_note". */
    public function field(): string
    {
        return $this->key();
    }
}
