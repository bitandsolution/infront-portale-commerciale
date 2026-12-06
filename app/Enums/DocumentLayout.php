<?php

namespace App\Enums;

/**
 * Dynamic layouts of the slides (M08 §4.3, D-116, layout_code of slides). Position and style of the
 * data are defined in code (docs/layout-dinamici.md). Slice S1 built the network recap (D-309).
 *
 * DM-02 adds the codes of the system slides of the library (D-405), so admin and manager can upload
 * their backgrounds: cover and club recap are drawn by DM-04 (CoverLayout, NetworkRecapLayout with
 * the club RecapStyle), the LED simulation (a slide without image, one page per club and format with
 * the LED, D-423) by DM-06 (LedMockupLayout). DM-07 adds the background of the slides composed with
 * blocks by the agent (D-399, D-428): never a page by itself, the CustomBlocksLayout draws the blocks
 * of every composed slide of the group on it. Slice F7 adds the other KPI layouts: F7-02 the clubs
 * involved (InvolvedClubsLayout) and the network KPI (NetworkKpisLayout), both of the network
 * document, restricted to the clubs of the competition of their condition (D-251); F7-03 the KPI of
 * the campaign (CampaignKpisLayout, one page per variant) and the digital key figures
 * (DigitalFiguresLayout, continued on more pages beyond 12 clubs); F7-04 the KPI of the club
 * (ClubKpisLayout) and its digital figures (DigitalClubLayout), slides of the club for the club
 * document, drawn on the standard grid (D-516).
 */
enum DocumentLayout: string
{
    case Cover = 'cover';
    case NetworkRecap = 'network_recap';
    case ClubRecap = 'club_recap';
    case LedMockup = 'led_mockup';
    case CustomBlocks = 'custom_blocks';
    case InvolvedClubs = 'involved_clubs';
    case NetworkKpis = 'network_kpis';
    case CampaignKpis = 'campaign_kpis';
    case DigitalFigures = 'digital_figures';
    case ClubKpis = 'club_kpis';
    case DigitalClub = 'digital_club';

    /**
     * Blade view of the layout (resources/views/documents/layouts).
     */
    public function view(): string
    {
        return match ($this) {
            self::Cover, self::NetworkRecap, self::ClubRecap, self::InvolvedClubs, self::NetworkKpis, self::CampaignKpis, self::DigitalFigures, self::ClubKpis, self::DigitalClub => 'documents.layouts.positioned',
            self::LedMockup => 'documents.layouts.led-mockup',
            self::CustomBlocks => 'documents.layouts.custom-blocks',
        };
    }

    /** The recap of the proposal: mandatory and repeated for every variant (D-396, D-397). */
    public function isRecap(): bool
    {
        return $this === self::NetworkRecap || $this === self::ClubRecap;
    }

    /**
     * Layouts drawn once for every variant of the proposal (D-396): the recaps and, with F7-03, the KPI
     * of the campaign, which are those of each variant.
     */
    public function isPerVariant(): bool
    {
        return $this->isRecap() || $this === self::CampaignKpis;
    }

    /**
     * Rows of clubs on a page of the layouts continued on more pages (layout-dinamici §4.5): the
     * digital key figures; null for the others.
     */
    public function rowsPerPage(): ?int
    {
        return $this === self::DigitalFigures ? 12 : null;
    }

    /** Slides that cannot be excluded from the document (D-397): cover and recap. */
    public function isMandatory(): bool
    {
        return $this === self::Cover || $this->isRecap();
    }

    /**
     * The background of the slides composed with blocks (D-428): it never enters the document as a
     * slide of its own nor is listed in the step "Documento".
     */
    public function isCustomBackground(): bool
    {
        return $this === self::CustomBlocks;
    }

    /** The LED simulation has no image of its own: the photo of the field comes from DM-06 (D-405). */
    public function needsImage(): bool
    {
        return $this !== self::LedMockup;
    }

    /**
     * The only document type the layout belongs to (recaps), null when it fits both.
     */
    public function documentType(): ?DocumentType
    {
        return match ($this) {
            self::NetworkRecap, self::InvolvedClubs, self::NetworkKpis, self::CampaignKpis, self::DigitalFigures => DocumentType::Network,
            self::ClubRecap, self::ClubKpis, self::DigitalClub => DocumentType::Club,
            self::Cover, self::LedMockup, self::CustomBlocks => null,
        };
    }

    /**
     * The most clubs a page of the layout shows (layout-dinamici §4.2, §4.3): 16 in the grid of the
     * clubs involved, 12 in the list of the network KPI; beyond them the composition warns (M09 F-08).
     * Null for the layouts without a list of clubs.
     */
    public function clubCapacity(): ?int
    {
        return match ($this) {
            self::InvolvedClubs => 16,
            self::NetworkKpis => 12,
            default => null,
        };
    }

    /**
     * Italian label (lang/it/content.php).
     */
    public function label(): string
    {
        $label = __('content.layouts.'.$this->value);

        return is_string($label) ? $label : $this->value;
    }
}
