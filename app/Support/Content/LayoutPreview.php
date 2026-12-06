<?php

namespace App\Support\Content;

use App\Domain\Content\Data\LayoutOptions;
use App\Domain\Content\Services\LayoutTexts;
use App\Domain\Documents\Data\LayoutPage;
use App\Domain\Documents\Data\NetworkRecap;
use App\Domain\Documents\Layouts\CampaignKpisLayout;
use App\Domain\Documents\Layouts\ClubKpisLayout;
use App\Domain\Documents\Layouts\CoverLayout;
use App\Domain\Documents\Layouts\DigitalClubLayout;
use App\Domain\Documents\Layouts\DigitalFiguresLayout;
use App\Domain\Documents\Layouts\InvolvedClubsLayout;
use App\Domain\Documents\Layouts\NetworkKpisLayout;
use App\Domain\Documents\Layouts\NetworkRecapLayout;
use App\Domain\Documents\Layouts\RecapStyle;
use App\Enums\DocumentLayout;
use App\Enums\DocumentType;
use App\Enums\LayoutTextKey;
use App\Enums\SlideDocumentType;
use App\Enums\SlideScope;
use App\Models\Club;
use App\Models\Slide;
use App\Support\Documents\SampleDeck;
use App\Support\Text;
use Illuminate\Support\Carbon;

/**
 * The page of a dynamic slide with sample data and the given options (D-512), drawn by the same
 * layouts as the documents: the cover with a sample logo of the client and today's date, the club
 * recap with a sample club recap, the network recap with three sample clubs and a discount, the clubs
 * involved and the network KPI with six sample clubs (F7-02), the campaign of a sample proposal and
 * the digital key figures of six sample clubs (F7-03), the KPI and digital figures of a sample club
 * (F7-04). Null for
 * a slide without options (static slides and the other layouts).
 */
final class LayoutPreview
{
    /**
     * @param  string  $backgroundPath  the image of the slide
     * @param  string  $folder  folder of the preview, where the sample logo is written
     */
    public static function page(Slide $slide, LayoutOptions $options, string $backgroundPath, string $folder): ?LayoutPage
    {
        return match ($slide->layout_code) {
            DocumentLayout::Cover => self::cover($slide, $options, $backgroundPath, $folder),
            DocumentLayout::ClubRecap => NetworkRecapLayout::pages(
                self::withTexts(SampleDeck::clubRecap(), false),
                $backgroundPath,
                self::clubStyle($slide, $options),
                Text::get('documents.recap.variant_title', ['letter' => 'A']),
            )[0],
            DocumentLayout::NetworkRecap => NetworkRecapLayout::pages(
                self::withTexts(SampleDeck::recap(3, SampleDeck::DISCOUNT_PERCENT), true),
                $backgroundPath,
                RecapStyle::network($options->textColor),
                Text::get('documents.recap.variant_title', ['letter' => 'A']),
            )[0],
            // F7-02: six sample clubs, the sums of the sample network KPI.
            DocumentLayout::InvolvedClubs => InvolvedClubsLayout::page($backgroundPath, SampleDeck::clubList(6, $folder), $options->textColor),
            DocumentLayout::NetworkKpis => NetworkKpisLayout::page(
                $backgroundPath,
                SampleDeck::clubList(6, $folder),
                SampleDeck::NETWORK_KPI_SUMS,
                app(LayoutTexts::class)->get(LayoutTextKey::MissingValue),
                $options->textColor,
            ),
            // F7-03: the campaign of a sample proposal, the digital key figures of six sample clubs.
            DocumentLayout::CampaignKpis => self::campaign($backgroundPath, $options),
            DocumentLayout::DigitalFigures => self::digital($backgroundPath, $options, $folder),
            // F7-04: the KPI and digital figures of a sample club, in the colour of the club of the slide.
            DocumentLayout::ClubKpis => ClubKpisLayout::page(
                $backgroundPath,
                SampleDeck::CLUB_KPI_VALUES,
                app(LayoutTexts::class)->render(LayoutTextKey::SourcesNote, ['{fonti}' => SampleDeck::CLUB_KPI_SOURCES]),
                app(LayoutTexts::class)->get(LayoutTextKey::MissingValue),
                $options->accentColor ?? self::clubColor($slide),
                $options->textColor,
            ),
            DocumentLayout::DigitalClub => DigitalClubLayout::page(
                $backgroundPath,
                SampleDeck::DIGITAL_CLUB_VALUES,
                app(LayoutTexts::class)->get(LayoutTextKey::MissingValue),
                $options->accentColor,
                $options->textColor,
            ),
            default => null,
        };
    }

    /**
     * Document type of the cover in the preview: the network for an Infront slide of the network or
     * of both documents, the club otherwise.
     */
    public static function coverType(Slide $slide): DocumentType
    {
        return $slide->document_type === SlideDocumentType::Club || $slide->scope === SlideScope::Club
            ? DocumentType::Club
            : DocumentType::Network;
    }

    private static function clubColor(Slide $slide): ?string
    {
        return $slide->club_id !== null ? Club::query()->find($slide->club_id)?->primary_color : null;
    }

    /** The sample recap with the texts of the layouts in force (D-518, F7-01), like the documents. */
    private static function withTexts(NetworkRecap $recap, bool $network): NetworkRecap
    {
        $texts = app(LayoutTexts::class);

        return new NetworkRecap(
            $recap->rows,
            $recap->totals,
            $network ? $texts->get(LayoutTextKey::RelegationNote) : null,
            $texts->get(LayoutTextKey::VatNote),
        );
    }

    private static function campaign(string $backgroundPath, LayoutOptions $options): LayoutPage
    {
        $texts = app(LayoutTexts::class);

        return CampaignKpisLayout::page(
            backgroundPath: $backgroundPath,
            months: 10,
            start: Carbon::parse('2027-08-01'),
            end: Carbon::parse('2028-05-01'),
            teams: 2,
            matches: 38,
            spots: 152,
            season: '2027-28',
            sentence: $texts->render(LayoutTextKey::TopMatchesSentence, ['{partite}' => '38', '{top}' => '10']),
            missing: $texts->get(LayoutTextKey::MissingValue),
            textColor: $options->textColor,
        );
    }

    private static function digital(string $backgroundPath, LayoutOptions $options, string $folder): LayoutPage
    {
        $clubs = SampleDeck::clubList(6, $folder);
        $rows = [];
        $totals = [0, 0, 0, 0, 0];

        foreach ($clubs as $index => $club) {
            $values = SampleDeck::digitalValues($index);
            $rows[] = $club + ['values' => $values];

            foreach ($values as $column => $value) {
                $totals[$column] += $value ?? 0;
            }
        }

        return DigitalFiguresLayout::pages($backgroundPath, $rows, array_values($totals), app(LayoutTexts::class)->get(LayoutTextKey::MissingValue), $options->textColor)[0];
    }

    private static function cover(Slide $slide, LayoutOptions $options, string $backgroundPath, string $folder): LayoutPage
    {
        $logoPath = $folder.'/logo.png';
        file_put_contents($logoPath, SampleDeck::clientLogo());

        return CoverLayout::page(
            $backgroundPath,
            self::coverType($slide),
            Carbon::now('Europe/Rome')->format('d/m/Y'),
            $logoPath,
            $options->logoBox,
            $options->dateColor,
        );
    }

    private static function clubStyle(Slide $slide, LayoutOptions $options): RecapStyle
    {
        $club = $slide->club_id !== null ? Club::query()->find($slide->club_id) : null;

        return RecapStyle::club(
            $options->accentColor ?? $club?->primary_color,
            $club !== null ? $club->name : Text::get('content.layout_options.sample_club'),
            $options->textColor,
        );
    }
}
