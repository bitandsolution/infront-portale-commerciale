/** Shapes of the props sent by the server (app/Http/Middleware/HandleInertiaRequests.php and controllers). */

export type ToastType = 'error' | 'success' | 'info';

export interface Toast {
    id: string;
    type: ToastType;
    message: string;
    /** Support code of a system error (D-265); absent when the server did not answer. */
    code?: string | null;
}

/** Nested interface texts from lang/it/ui.php. */
export interface Translations {
    [key: string]: string | Translations;
}

export interface NavChild {
    key: string;
    label: string;
    href: string;
    active: boolean;
}

export interface NavItem {
    key: string;
    label: string;
    icon: string;
    href: string | null;
    active: boolean;
    children: NavChild[];
}

export interface LayoutData {
    title: string;
    navigation: NavItem[];
    user: {
        name: string;
        initials: string;
        role: string;
        profileUrl: string;
        logoutUrl: string;
    };
    /** Season selector of the top bar (D-317). */
    season: {
        label: string;
        enabled: boolean;
        current: number | null;
        options: Option[];
        selectUrl: string;
    };
}

/** Account status of a user (UserPresenter::status on the server). */
export type UserStatus = 'active' | 'pending' | 'inactive';

/** Colour of a status pill (StatusPill.vue); the status is always written as text too. */
export type StatusTone = 'success' | 'notice' | 'muted';

export interface Option {
    value: string;
    label: string;
}

/** One row of the Users page (UserPresenter::row). */
export interface UserRow {
    id: number;
    name: string;
    email: string;
    role: string;
    roleLabel: string;
    status: UserStatus;
    twoFactor: boolean;
    lastLogin: string | null;
    url: string;
}

/** Clients of an agent on the Users page (M01-CA4, D-360). */
export interface AgentClients {
    count: number;
    owners: Option[];
    listUrl: string;
}

export interface UserDetail extends UserRow {
    firstName: string;
    lastName: string;
    phone: string;
    createdAt: string | null;
    activatedAt: string | null;
    deactivatedAt: string | null;
    deactivatedBy: string | null;
}

/** One row of the Seasons page (SportsPresenter::seasonRow). */
export interface SeasonRow {
    id: number;
    code: string;
    name: string;
    startsOn: string;
    endsOn: string;
    status: string;
    statusLabel: string;
    competitions: number;
    url: string;
}

/** Season being edited (SeasonController::edit), dates as YYYY-MM-DD. */
export interface SeasonDetail {
    id: number;
    code: string;
    name: string;
    startsOn: string;
    endsOn: string;
    status: string;
    readOnly: boolean;
}

/** Competition of a season with its standard number of home matches (SportsPresenter::editionRow). */
export interface EditionRow {
    id: number;
    competitionCode: string;
    competitionName: string;
    competitionActive: boolean;
    standardHomeMatches: number;
    calendarLoadedAt: string | null;
    enrollments: number;
    showUrl: string;
    updateUrl: string;
    destroyUrl: string;
}

/** One row of the Competitions page (SportsPresenter::competitionRow). */
export interface CompetitionRow {
    id: number;
    code: string;
    name: string;
    shortName: string;
    type: string;
    typeLabel: string;
    tier: number;
    hasTopMatchKpi: boolean;
    isActive: boolean;
    sortOrder: number;
    seasons: number;
    url: string;
}

/** A value of the catalogue the admin changes (CatalogPresenter::valueRow; D-331). */
export interface CatalogValueRow {
    id: number;
    kind: 'led_format' | 'partnership_tier' | 'hospitality_variant' | 'benefit_category';
    code: string;
    name: string;
    /** Only LED formats have a description. */
    description: string | null;
    /** Benefit categories have no active flag. */
    isActive: boolean | null;
    sortOrder: number;
    /** Fixed facts from the system data: pools consumed, free package. */
    notes: string[];
    url: string;
}

/** A value of the system data shown read-only on the page "Catalogo › Valori" (D-331). */
export interface CatalogSystemValue {
    code: string;
    name: string;
    isActive: boolean;
    /** Only for the pools. */
    visibilityType?: string;
}

/** One row of the Stadiums page (SportsPresenter::stadiumRow). */
export interface StadiumRow {
    id: number;
    name: string;
    city: string;
    capacity: number | null;
    isActive: boolean;
    clubs: number;
    url: string;
}

/** One row of the Sectors page (ClientsPresenter::sectorRow). */
export interface CommoditySectorRow {
    id: number;
    code: string;
    name: string;
    requiresFreeText: boolean;
    isActive: boolean;
    sortOrder: number;
    url: string;
}

/** One row of the client lists (ClientsPresenter::clientRow); the owner only for the back office. */
export interface ClientRow {
    id: number;
    companyName: string;
    vatNumber: string | null;
    email: string;
    sector: string;
    contactName: string | null;
    owner: string | null;
    /** Back office only (filters of D-360). */
    ownerId: number | null;
    ownerActive: boolean | null;
    isActive: boolean;
    status: ClientStatus;
    /** Back office only: the client a merged client went into (D-359). */
    mergedInto: string | null;
    logoUrl: string;
    url: string;
}

/** Status of a client: active, not active, merged into another client (D-359). */
export type ClientStatus = 'active' | 'inactive' | 'merged';

/** Admin actions on a client (ClientsPresenter::management; D-082, D-359). */
export interface ClientManagement {
    reassignUrl: string | null;
    deactivateUrl: string | null;
    reactivateUrl: string | null;
    mergeUrl: string | null;
    owners: Option[];
    /** Clients that can stay, with their agent (F5-07, D-483). */
    mergeTargets: (Option & { ownerId: string })[];
    /** F5-07 (D-480, D-483): groups of proposals that move with the merge and their agents. */
    mergeGroups: number;
    mergeAgentIds: string[];
}

/** The fields of the client form (ClientsPresenter::clientForm). */
export interface ClientForm {
    id: number;
    companyName: string;
    vatNumber: string;
    email: string;
    sectorId: number;
    sectorFreeText: string;
    contactName: string;
    owner: string;
    ownerActive: boolean;
    isActive: boolean;
    status: ClientStatus;
    /** Back office only (D-359). */
    mergedInto: { name: string; url: string } | null;
    logoUrl: string;
}

/** A sector of the client form, with the free-text flag (RB-04). */
export interface SectorOption extends Option {
    requiresFreeText: boolean;
}

/** One row of the Clubs page (SportsPresenter::clubRow). */
export interface ClubRow {
    id: number;
    code: string;
    name: string;
    shortName: string;
    homeStadiumId: number | null;
    homeStadium: string | null;
    primaryColor: string | null;
    secondaryColor: string | null;
    isInfront: boolean;
    isTopMatchOpponent: boolean;
    isActive: boolean;
    logoUrl: string | null;
    url: string;
}

/** Alias of a club (SportsPresenter::aliasRow). */
export interface ClubAliasRow {
    id: number;
    alias: string;
    source: string;
    sourceLabel: string;
    destroyUrl: string;
}

/** One match of the Matches page (SportsPresenter::matchRow). */
export interface MatchRow {
    id: number;
    stage: string;
    stageLabel: string;
    matchday: number;
    date: string;
    kickoff: string | null;
    homeClub: string;
    awayClub: string;
    stadium: string | null;
    status: string;
    statusLabel: string;
    source: string;
    editUrl: string;
    cancelUrl: string;
    restoreUrl: string;
}

/** A calendar import in the list and in its page (SportsPresenter::importRow). */
export interface ImportRow {
    id: number;
    edition: string;
    competition: string;
    fileName: string;
    fileUrl: string;
    uploadedBy: string;
    uploadedAt: string | null;
    status: 'preview' | 'confirmed' | 'discarded';
    statusLabel: string;
    statusTone: StatusTone;
    inserted: number;
    updated: number;
    unchanged: number;
    discarded: number;
    confirmedAt: string | null;
    showUrl: string;
}

export type ImportOutcome = 'new' | 'update' | 'unchanged' | 'error';

/** A row of the preview of an import (SportsPresenter::importPreviewRow). */
export interface ImportPreviewRow {
    line: number;
    matchday: number | null;
    date: string | null;
    time: string | null;
    home: string;
    away: string;
    stadium: string;
    outcome: ImportOutcome;
    unknown: boolean;
    errors: string[];
    warnings: string[];
    changes: string[];
}

export interface SharedProps {
    app: {
        name: string;
        locale: string;
    };
    ui: Translations;
    toast: Toast | null;
    [key: string]: unknown;
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: SharedProps;
    }
}

/** Price list grids (F2-02, F2-03; PriceListPresenter on the server). */
export interface PriceCell {
    value: string;
    display: string;
    /** Indicative seasonal price of a LED cell (D-340), computed by the server; null elsewhere. */
    seasonal?: { display: string; matches: number; fromCalendar: boolean } | null;
}

export interface PriceRow {
    clubId: number;
    name: string;
    competitionIds: number[];
    prices: Record<string, PriceCell | null>;
    benefitsUrl: string | null;
}

export interface PriceColumn {
    id: number;
    code: string;
    name: string;
}

export interface PriceListInfo {
    id: number;
    status: string;
    statusLabel: string;
    isPublished: boolean;
    publishedAt: string | null;
    publishedBy: string | null;
    updateUrl: string;
    publishUrl: string;
}

/** On-top texts of a price list, general or of a club (F2-03). */
export interface OnTopItem {
    id: number;
    title: string;
    body: string;
    updateUrl: string;
    removeUrl: string;
}

export interface OnTopData {
    items: OnTopItem[];
    createUrl: string;
    clubId: number | null;
}

/** A client the agent can choose at step 1 of the configurator (ProposalsPresenter::clientOptions). */
export interface ProposalClientOption extends Option {
    vatNumber: string | null;
    sector: string;
}

/** A season of step 2 with its limits and the defaults of the period, "Y-m-d" (D-375). */
export interface ProposalSeasonOption extends Option {
    startsOn: string;
    endsOn: string;
    range: string;
    defaultStartsOn: string;
    defaultEndsOn: string;
}

/** F5-02 (D-454): the configurator in review mode (ProposalsPresenter::reviewMode). */
export interface ProposalReviewMode {
    agent: string;
    groupUrl: string | null;
}

/** F5-04 (D-467): the box "Nuova versione" of an approved variant (ProposalVersionsPresenter::revision). */
export interface ProposalRevisionMode {
    versionNumber: number;
    nextNumber: number;
    groupUrl: string | null;
    current: { listTotal: string; discount: string; finalTotal: string };
    discountType: string;
    discountValue: string;
    discountError: string | null;
    listTotal: string;
    preview: { discount: string; finalTotal: string } | null;
    changes: string[];
    problems: string[];
    blocking: string[];
    forceable: boolean;
    canForce: boolean;
    forceNeeds: ProposalForceNeed[];
    forcedReasonMin: number;
    saveUrl: string;
    discardUrl: string;
}

/** F5-04 (D-468): a frozen version of a variant in the detail of its group. */
export interface ProposalVersionEntry {
    id: number;
    number: number;
    title: string;
    at: string | null;
    author: string | null;
    current: boolean;
    forced: boolean;
    listTotal: string;
    /** Admin and manager only (D-417). */
    discount: string | null;
    finalTotal: string | null;
    changes: string[];
    draft: ProposalDraft | null;
}

/** A draft open in the configurator (ProposalsPresenter::draft). */
export interface ProposalSpecialRequest {
    requested: boolean;
    text: string;
    maxLength: number;
    editable: boolean;
}

export interface ProposalDraft {
    id: number;
    number: number;
    title: string;
    lockVersion: number;
    savedAt: string;
    clientId: string;
    client: {
        name: string;
        vatNumber: string | null;
        sector: string;
        selectable: boolean;
    } | null;
    seasonId: string;
    startsOn: string;
    endsOn: string;
    /** "Dal 01/07/2027 al 30/06/2028", null without a period. */
    periodLabel: string | null;
    listTotal: string;
    clubs: ProposalDraftClub[];
    hasErrors: boolean;
    /** D-373: no club, or a club without elements: the summary (step 5) is not available. */
    blocksSummary: boolean;
    campaign: ProposalCampaign | null;
    warnings: ProposalWarning[];
    saveUrl: string;
    /** Null in review mode (F5-02): a variant waiting for approval is not deleted. */
    deleteUrl: string | null;
    newClientUrl: string;
    /** "Copia su altri club" (F4-05). */
    copyUrl: string;
    /** D-396 (DM-01): the variants of the group of the draft. */
    variantLetter: string | null;
    variants: ProposalVariantLink[];
    sharedHeader: boolean;
    canAddVariant: boolean;
    maxVariants: number;
    addVariantUrl: string;
    /** DM-03a: "Invia in approvazione" of the group (D-395) and the last rejection (D-412). */
    submitUrl: string | null;
    rejection: { at: string; by: string | null; reason: string | null } | null;
    // F10-02 (D-532): special request of the group.
    specialRequest: ProposalSpecialRequest;
}

/** An option of a club at step 4 (ProposalsPresenter::clubOptions): shown only when available or sold out. */
export interface ProposalClubOptionValue {
    id: number;
    name: string;
    status: 'available' | 'sold_out';
    statusLabel: string;
    /** Residual of the server: seconds per match, contracts or seats; null for "Libera". */
    remaining: number | null;
}

/** A selectable club of the season (step 3) with the options of step 4. */
export interface ProposalClubOption {
    id: number;
    name: string;
    initials: string;
    competition: string | null;
    tiers: Array<ProposalClubOptionValue & { isFree: boolean; price: string | null }>;
    formats: Array<ProposalClubOptionValue & { remainingLabel: string | null }>;
    variants: Array<ProposalClubOptionValue & { price: string | null }>;
}

/** A club of the draft as evaluated by the server (DraftEvaluator), with its errors by field. */
export interface ProposalDraftClub {
    clubId: number;
    name: string;
    initials: string;
    competition: string | null;
    selectable: boolean;
    tierId: number | null;
    ledFormatId: number | null;
    ledSeconds: number;
    seats: Array<{ variantId: number; seats: number }>;
    matches: number | null;
    matchesLabel: string | null;
    spots: number | null;
    spotsPerMatch: number | null;
    tierName: string | null;
    formatName: string | null;
    ledLabel: string | null;
    hospitalityLabel: string | null;
    price: string | null;
    errors: Record<string, string>;
}

/** KPI of the campaign calculated by the server (ProposalsPresenter::campaign; M06 §6, D-093). */
export interface ProposalCampaign {
    clubs: number;
    totalMatches: number;
    ledMatches: number;
    totalSpots: number;
    months: number;
    range: string | null;
    topMatchesApplicable: boolean;
    /** A number, "n.d." when a calendar is missing, null when not applicable. */
    topMatches: string | null;
    fromCalendar: boolean;
}

/** A warning of the summary: an error of a saved choice, or information (standard number, top matches). */
export interface ProposalWarning {
    kind: 'error' | 'info';
    text: string;
}

/** Prices recalculated at the reopening of a draft (ProposalsPresenter::repricing; RB-12). */
export interface ProposalRepricing {
    clubs: Array<{ name: string; text: string }>;
    total: string;
}

/** Outcome of "Copia su altri club" (ProposalsPresenter::copied, F4-05). */
export interface ProposalCopied {
    changed: boolean;
    title: string;
    copied: string | null;
    skipped: Array<{ club: string; items: string[] }>;
}

/** A draft just made by "Duplica proposta" (ProposalsPresenter::duplicated, F4-05). */
/** F10-03 (D-535): the fixed box of a draft just created by the dictation. */
export interface ProposalDictatedNotice {
    title: string;
    help: string;
    mineLabel: string;
    mineUrl: string;
    warning: string | null;
}

export interface ProposalDuplicatedNotice {
    title: string;
    prices: ProposalRepricing | null;
    invalidClubs: string | null;
}

/** A club of the draft as the agent edits it (sent with the automatic save). */
export interface ProposalClubFields {
    club_id: number;
    partnership_tier_id: number | null;
    led_format_id: number | null;
    led_seconds: number;
    seats: Array<{ variant_id: number; seats: number }>;
}

/** One draft of "Le mie proposte" (ProposalsPresenter::draftRow). */
export interface ProposalVariantLink {
    id: number;
    letter: string;
    number: number;
    url: string;
    current: boolean;
}

export interface ProposalDraftRow {
    id: number;
    number: number;
    /** D-396: letter of the variant, only in a group of more variants. */
    variant: string | null;
    groupSize: number;
    client: string | null;
    season: string | null;
    period: string | null;
    listTotal: string;
    updatedAt: string;
    clientId: string;
    /** DM-03a: status of the variant; drafts and rejected open in the configurator (editUrl), the others in the group (D-411). */
    status: string;
    statusLabel: string;
    statusTone: StatusTone;
    editable: boolean;
    editUrl: string | null;
    groupUrl: string | null;
    deleteUrl: string;
    duplicateUrl: string;
}

/** Season of the slide library (ContentPresenter::season). */
export interface ContentSeason {
    code: string;
    name: string;
    closed: boolean;
}

/** Panel "Completezza" of the slide library (CompletenessPresenter, F6-04; D-504…D-508). */
export interface ContentCompleteness {
    hasPriceList: boolean;
    complete: number;
    total: number;
    rows: Array<{
        key: string;
        name: string;
        isNetwork: boolean;
        complete: boolean;
        kpiTotal: number;
        missingKpis: string[];
        staleKpis: string[];
        missingSlides: string[];
        uncoveredTiers: string[];
        uncoveredFormats: string[];
        kpiUrl: string | null;
    }>;
}

/** One row of the slide library (ContentPresenter::rows, DM-02). */
export interface SlideRow {
    id: number;
    title: string;
    scope: 'infront' | 'club';
    clubId: number | null;
    clubName: string | null;
    documentType: 'network' | 'club' | 'both';
    documentTypeLabel: string;
    sectionId: number;
    sectionName: string;
    sortOrder: number;
    kindLabel: string;
    isDynamic: boolean;
    imageUrl: string | null;
    isActive: boolean;
    conditions: string[];
    duplicateOrder: boolean;
    url: string;
}

/** Values of a slide for the form (ContentPresenter::form). */
export interface SlideFormData {
    id: number;
    title: string;
    scope: string;
    clubId: number | null;
    documentType: string;
    sectionId: number;
    sortOrder: number;
    layout: string;
    imageUrl: string | null;
    isActive: boolean;
    conditions: Record<string, string[]>;
    /** Fields of the options of the layout, empty for a default (D-509…D-513). */
    layoutOptions: LayoutOptionValues;
}

/** Fields of the options of a layout in the slide form (ContentPresenter::layoutOptionValues). */
export interface LayoutOptionValues {
    logo_left: string;
    logo_top: string;
    logo_width: string;
    logo_height: string;
    date_color: string;
    accent_color: string;
    text_color: string;
}

/** Options of the slide form (ContentPresenter::options). */
export interface SlideFormOptions {
    scopes: Option[];
    clubs: Option[];
    documentTypes: Option[];
    sections: Option[];
    /** Id of the closing section, kept in the "summary only" document (D-397). */
    closingSection: string;
    layouts: Option[];
    imageLess: string[];
    conditions: {
        type: string;
        label: string;
        boolean: boolean;
        values: Option[];
    }[];
    /** Options of each layout and their defaults (D-250, D-509…D-513). */
    layoutOptions: {
        keys: Record<string, string[]>;
        defaults: {
            logoBoxes: Record<'club' | 'network', [number, number, number, number]>;
            dateColor: string;
            textColor: string;
            accentColor: string;
        };
        slide: { width: number; height: number; minBox: number };
    };
}

/** A group in the queue "Da approvare" (ProposalGroupsPresenter::queue; DM-03a, M07 F-01). */
export interface ProposalPendingGroup {
    id: number;
    number: number;
    title: string;
    submittedAt: string | null;
    client: string | null;
    agent: string;
    variants: number;
    clubs: string;
    /** One total per variant; the letter only with more variants. */
    totals: Array<{ letter: string | null; total: string }>;
    /** Variants with clubs to check on the current list and residuals. */
    problems: string[];
    /** Who holds the lock of the work (F5-01, D-446). */
    lockedBy: string | null;
    /** F10-02 (D-534): the group has a special request of the agent. */
    specialRequest: boolean;
    url: string;
}

/** The discount of a variant for admin and manager (ProposalGroupsPresenter::discount; D-408). */
export interface ProposalVariantDiscount {
    /** "percent", "amount" or "" (no discount). */
    type: string;
    /** As typed, in Italian notation. */
    value: string;
    hasDiscount: boolean;
    listTotal: string;
    amount: string;
    percent: string;
    finalTotal: string;
    label: string | null;
    editable: boolean;
    error: string | null;
}

/** F5-03: a resource beyond the residual in the confirmation of "Forza e approva". */
export interface ProposalForceNeed {
    club: string;
    resource: string;
    requested: string;
    remaining: string;
    after: string;
}

/** A variant in the detail of its group: the summary before the approval, the frozen version after it. */
export interface ProposalGroupVariant {
    id: number;
    letter: string | null;
    number: number;
    status: string;
    statusLabel: string;
    draft: ProposalDraft | null;
    editUrl: string | null;
    /** F5-02 (D-445): the configurator in review mode, for who holds the lock of the work. */
    reviewUrl: string | null;
    /** F5-03 (D-461): the reason of a forced approval (admin and manager). */
    forcedReason: string | null;
    /** F5-04 (D-466): "Modifica" of an approved variant (admin), or the changes in progress. */
    revisionStartUrl: string | null;
    revisionUrl: string | null;
    underRevision: boolean;
    /** F5-04 (D-468): the frozen versions, the most recent first. */
    versions: ProposalVersionEntry[];
    /** D-409: prices changed since the sending (admin and manager). */
    repricing: ProposalRepricing | null;
    /** Admin and manager only (D-011). */
    discount: ProposalVariantDiscount | null;
}

/** What the variants of a group ask together of one resource (ProposalGroupsPresenter::need; D-216). */
export interface ProposalGroupNeed {
    club: string;
    resource: string;
    requested: string;
    remaining: string;
    letters: string | null;
    covered: boolean;
}

/** The detail of a group of variants (ProposalGroupsPresenter::group; DM-03a, DM-03b, D-411). */
export interface ProposalGroupDetail {
    /** F10-02 (D-534): the special request of the agent (null without the tick). */
    specialRequest: string | null;
    /** "Crea una slide personalizzata dal testo", for whoever approves while the group waits. */
    specialRequestSlideUrl: string | null;
    id: number;
    number: number;
    title: string;
    client: string | null;
    season: string | null;
    agent: string;
    status: string;
    statusLabel: string;
    statusTone: StatusTone;
    documentLabel: string | null;
    submittedAt: string | null;
    decidedAt: string | null;
    decidedBy: string | null;
    rejectionReason: string | null;
    chosenLetter: string | null;
    variants: ProposalGroupVariant[];
    /** Admin and manager, while the group waits; null otherwise. */
    availability: ProposalGroupNeed[] | null;
    problems: string[];
    history: Array<{ at: string | null; variant: string | null; label: string; user: string; notes: string | null }>;
    /** Admin only (RB-A4, D-524): the audit page filtered on the variants of the group. */
    auditUrl: string | null;
    /** PDF document of the group (DM-04); null before the approval. */
    document: GroupDocument | null;
    /** Admin and manager, while the group waits: what the document would miss (D-416). */
    documentWarnings: string[];
    /** Admin and manager, while the group waits: clubs without KPI (D-502, D-503). */
    documentKpiWarnings: string[];
    /** Admin and manager, while the group waits: tiers and formats without a slide (D-508). */
    documentCoverageWarnings: string[];
    canSubmit: boolean;
    submitUrl: string;
    /** Lock of the work while the group waits (F5-01, D-446): holder, last action, held by the viewer. */
    reviewLock: { holder: string; since: string | null; mine: boolean } | null;
    canTakeOver: boolean;
    takeOverUrl: string;
    canRelease: boolean;
    releaseUrl: string;
    /** The agent withdraws the group (D-100); blocked while it is worked (M07 §9). */
    canWithdraw: boolean;
    withdrawBlocked: boolean;
    withdrawUrl: string;
    canReject: boolean;
    rejectUrl: string;
    canApprove: boolean;
    approveUrl: string;
    /** F5-03 (D-459): only quantities beyond the residual block the approval. */
    forceable: boolean;
    /** Only the admin (D-070). */
    canForce: boolean;
    forceUrl: string;
    forceNeeds: ProposalForceNeed[];
    forcedReasonMin: number;
    canChoose: boolean;
    /** F5-05 (D-095, D-447, D-469…D-473): cancellation by the admin and its reason. */
    canCancel: boolean;
    cancelUrl: string;
    cancelDiscardsRevision: boolean;
    cancellation: { at: string | null; by: string | null; reason: string | null } | null;
    chooseUrl: string;
    backUrl: string;
    backLabel: string;
}

/** A generated document of a group (ProposalGroupsPresenter::documentEntry; DM-04). */
export interface GroupDocumentEntry {
    id: number;
    status: 'queued' | 'generating' | 'ready' | 'failed';
    statusLabel: string;
    statusTone: StatusTone;
    type: string;
    /** Reason of a failure, for admin and manager only. */
    error: string | null;
    fileName: string | null;
    pages: number | null;
    size: string | null;
    at: string | null;
    downloadUrl: string | null;
    /** D-519: "Versione n · superata", or replaced by a regeneration (admin only); null for the current one. */
    archiveLabel: string | null;
}

export interface GroupDocument {
    current: GroupDocumentEntry | null;
    pending: boolean;
    canRegenerate: boolean;
    /** F5-05 (D-470): the group is cancelled, the PDF stays as it was. */
    cancelled: boolean;
    regenerateUrl: string;
    /** Documents of superseded versions for everybody who sees the group (D-519); those replaced by a regeneration for the admin only (D-205). */
    previous: GroupDocumentEntry[];
}

/** A row of "Proposte › Tutte" (ProposalGroupsPresenter::list; DM-03b). */
export interface ProposalGroupRow {
    id: number;
    number: number;
    status: string;
    statusLabel: string;
    statusTone: StatusTone;
    client: string | null;
    agent: string;
    season: string | null;
    variants: number;
    clubs: string;
    /** One per variant: list total, final total only after an approval with discount. */
    totals: Array<{ letter: string | null; status: string | null; total: string; final: string | null }>;
    updatedAt: string | null;
    specialRequest: boolean;
    url: string;
}

/** A slide of the document of a group (DocumentSlidesPresenter; DM-05, D-397). */
export interface DocumentSlide {
    id: number;
    /** A slide composed with blocks of the group (DM-07): its tick is saved on the slide itself. */
    custom: boolean;
    title: string;
    kind: 'static' | 'cover' | 'recap' | 'led' | 'custom' | 'kpi';
    note: string | null;
    mandatory: boolean;
    inSummary: boolean;
    included: boolean;
    excluded: boolean;
    /** The tick cannot change: cover and recap, or the slides out of "Solo riepilogo". */
    locked: boolean;
    pages: number;
    pagesLabel: string | null;
    thumbnailUrl: string | null;
}

/** The slides of the document of a group, by section (DocumentSlidesPresenter; D-418, D-419). */
export interface DocumentSlides {
    mode: 'complete' | 'summary';
    modes: Array<{ value: 'complete' | 'summary'; label: string; description: string }>;
    documentLabel: string | null;
    editable: boolean;
    frozen: boolean;
    saveUrl: string;
    sections: Array<{ name: string; slides: DocumentSlide[] }>;
    includedSlides: number;
    totalSlides: number;
    pages: number;
    /** Missing system slides, for admin and manager. */
    warnings: string[];
    /** Clubs without KPI, for admin and manager (D-502, D-503). */
    kpiWarnings: string[];
    /** Tiers and formats without a slide, for admin and manager (D-508). */
    coverageWarnings: string[];
    /** Neutral note for the agent when the library lacks a system slide. */
    note: string | null;
    /** Editor of the slides composed with blocks (DM-07). */
    custom: CustomSlides;
}

export type CustomBlockType = 'title' | 'text' | 'table' | 'image' | 'image_text';

/** A block of a slide composed with blocks (CustomSlideContent; D-399, D-430). */
export interface CustomBlock {
    key: string;
    type: CustomBlockType;
    column: 'left' | 'right';
    text?: string;
    rows?: string[][];
    file_id?: number | null;
    /** Thumbnail of the image, from the server. */
    imageUrl?: string | null;
}

/** A slide composed with blocks of a group (CustomSlidesPresenter; DM-07). */
export interface CustomSlideData {
    id: number;
    title: string;
    layout: 'one_column' | 'two_columns' | 'image_text';
    section: string;
    included: boolean;
    imageFileId: number | null;
    imageUrl: string | null;
    blocks: CustomBlock[];
    /** Null when the slide cannot be changed (read only, frozen). */
    updateUrl: string | null;
    deleteUrl: string | null;
    uploadUrl: string | null;
    previewUrl: string;
    /** D-431: the content does not fit even at 70% and is cut. */
    warning: string | null;
    /** D-431: the content is reduced to fit. */
    reduced: string | null;
}

/** The editor of the slides composed with blocks of a group (CustomSlidesPresenter; DM-07). */
export interface CustomSlides {
    editable: boolean;
    max: number;
    canAdd: boolean;
    storeUrl: string;
    limits: {
        blocks: number;
        images: number;
        rows: number;
        columns: number;
        title: number;
        text: number;
        cell: number;
        slideTitle: number;
    };
    layouts: Option[];
    blockTypes: Option[];
    sections: Option[];
    /** The background of the library is missing: the slides do not enter the document yet. */
    noBackground: string | null;
    slides: CustomSlideData[];
}

/** A kind of photo of the LED simulation in "Contenuti › Simulazioni LED" (DM-06, D-398). */
export interface LedMockupKindCell {
    kind: 'row_1' | 'row_2' | 'both_rows';
    label: string;
    configured: boolean;
    thumbnailUrl: string | null;
    editUrl: string;
}

/** The generic configuration of Infront or an Infront club, three kinds of photo (DM-06). */
export interface LedMockupRow {
    scope: string;
    name: string;
    generic: boolean;
    kinds: LedMockupKindCell[];
}

/** Editor of one configuration of the LED simulation (LedMockupsPresenter::editor). */
export interface LedMockupEditor {
    name: string;
    kind: 'row_1' | 'row_2' | 'both_rows';
    kindLabel: string;
    areaCount: number;
    photo: { url: string; width: number; height: number } | null;
    /** Areas of four [x, y] points in pixels of the photo, from the top left clockwise. */
    areas: Array<Array<[number, number]>>;
    logoHeightPercent: number;
    spacing: number;
    formats: Option[];
    canEdit: boolean;
    saveUrl: string;
    previewUrl: string | null;
    indexUrl: string;
}

/** Filters of the audit page as typed in the address (AuditPresenter::filters, D-524). */
export interface AuditFilterValues {
    dal: string;
    al: string;
    utente: string;
    area: string;
    azione: string;
    oggetto: string;
    id: string;
    gruppo: string;
}

/** Options of the filters of the audit page (AuditPresenter::options). */
export interface AuditFilterOptions {
    users: Option[];
    areas: Option[];
    actions: Array<Option & { area: string }>;
    objects: Option[];
}

/** One event of the audit page (AuditPresenter::row). */
export interface AuditEventRow {
    id: number;
    at: string;
    user: string;
    area: string;
    action: string;
    actionCode: string;
    objectType: string | null;
    objectId: number | null;
    object: string | null;
    objectUrl: string | null;
    changes: Array<{ field: string; before: string | null; after: string | null }>;
    reason: string | null;
    ip: string | null;
    request: string | null;
}

/** One page of events (AuditPresenter::page). */
export interface AuditPage {
    rows: AuditEventRow[];
    total: number;
    page: number;
    lastPage: number;
    from: number | null;
    to: number | null;
}

/** Common filters of the reports as typed in the address (ReportFiltersInput, D-522). */
export interface ReportFilterValues {
    dal: string;
    al: string;
    data: string;
    club: string;
    agente: string;
    stato: string;
    annullate: string;
}

/** Options of the common filters of the reports (ReportFiltersInput::options). */
export interface ReportFilterOptions {
    clubs: Option[];
    agents: Option[];
    statuses: Option[];
    bases: Option[];
}

/** R-01 Dashboard proposte (ProposalReportsPresenter::summaryData). */
export interface ProposalsSummaryData {
    total: number;
    counts: Array<{ status: string; label: string; count: number }>;
    sold: { count: number; list: string; final: string; discount: string | null };
    awaitingChoice: { count: number; max: string };
    approvalRate: string | null;
    cancelled: { count: number; final: string } | null;
}

/** One row of R-02 Proposte per agente (ProposalReportsPresenter::agents). */
export interface AgentReportRowData {
    id: number;
    name: string;
    active: boolean;
    total: number;
    drafts: number;
    submitted: number;
    approved: number;
    rejected: number;
    cancelled: number | null;
    sold: string;
    approvalRate: string | null;
    url: string;
}

export interface ClubReportRowData {
    id: number;
    name: string;
    proposals: number;
    value: string;
    led: string | null;
    tiers: number[];
    seats: number[];
    url: string;
}

export interface ClubReportData {
    tiers: Array<{ id: number; name: string }>;
    variants: Array<{ id: number; name: string }>;
    rows: ClubReportRowData[];
    total: { value: string; led: string | null; tiers: number[]; seats: number[] } | null;
}

export interface SectorReportRowData {
    id: number | null;
    name: string;
    active: boolean;
    clients: number;
    proposals: number;
    approved: number;
    sold: number;
    soldFinal: string;
    share: string | null;
}
