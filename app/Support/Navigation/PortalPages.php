<?php

namespace App\Support\Navigation;

use App\Enums\Ability;
use App\Http\Controllers\Audit\AuditController;
use App\Http\Controllers\Catalog\CatalogValueController;
use App\Http\Controllers\Catalog\PriceListController;
use App\Http\Controllers\Clients\ClientController;
use App\Http\Controllers\Clients\CommoditySectorController;
use App\Http\Controllers\Content\KpiController;
use App\Http\Controllers\Content\LayoutTextController;
use App\Http\Controllers\Content\LedMockupController;
use App\Http\Controllers\Content\SimulatorController;
use App\Http\Controllers\Content\SlideController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Inventory\AvailabilityController;
use App\Http\Controllers\Inventory\CapacityController;
use App\Http\Controllers\Proposals\ProposalController;
use App\Http\Controllers\Proposals\ProposalGroupController;
use App\Http\Controllers\Reports\AccessReportController;
use App\Http\Controllers\Reports\InventoryReportController;
use App\Http\Controllers\Reports\ProposalReportController;
use App\Http\Controllers\Settings\SettingsController;
use App\Http\Controllers\Sports\CalendarController;
use App\Http\Controllers\Sports\CalendarImportController;
use App\Http\Controllers\Sports\ClubController;
use App\Http\Controllers\Sports\CompetitionController;
use App\Http\Controllers\Sports\MatchController;
use App\Http\Controllers\Sports\SeasonController;
use App\Http\Controllers\Sports\StadiumController;
use App\Http\Controllers\Users\ProfileController;
use App\Http\Controllers\Users\UserController;

/**
 * One route per page of the side menu, protected by its area Gate (PR-02, D-269).
 *
 * Until each function arrives the route shows the "coming soon" empty state; the slice that
 * builds the page replaces only the controller (CONTROLLERS) and keeps the URL, the Gate and its
 * row in the route × role matrix test (D-215).
 *
 * "profile" is not in the side menu: every role reaches it from the user menu of the top bar (D-267).
 */
final class PortalPages
{
    /**
     * Page key (NavigationMenu) → [path, area permission].
     *
     * @var array<string, array{string, Ability}>
     */
    public const PAGES = [
        'dashboard' => ['dashboard', Ability::Dashboard],
        'profile' => ['profilo', Ability::Profile],

        'proposals_new' => ['proposte/nuova', Ability::ProposalsOwn],
        'proposals_mine' => ['proposte/mie', Ability::ProposalsOwn],
        'proposals_pending' => ['proposte/da-approvare', Ability::ProposalsReview],
        'proposals_all' => ['proposte', Ability::ProposalsViewAll],

        'clients_mine' => ['clienti/miei', Ability::ClientsOwn],
        'clients' => ['clienti', Ability::ClientsViewAll],
        'clients_sectors' => ['clienti/settori', Ability::CommoditySectorsManage],

        'catalog_led' => ['catalogo/led', Ability::CatalogView],
        'catalog_partnership' => ['catalogo/partnership', Ability::CatalogView],
        'catalog_hospitality' => ['catalogo/hospitality', Ability::CatalogView],
        'catalog_values' => ['catalogo/valori', Ability::CatalogManage],

        'inventory_availability' => ['magazzino/disponibilita', Ability::InventoryView],
        'inventory_capacity' => ['magazzino/capacita', Ability::InventoryCapacityManage],

        'content_slides' => ['contenuti/slide', Ability::ContentManage],
        'content_led_mockups' => ['contenuti/simulazioni-led', Ability::ContentManage],
        'content_simulator' => ['contenuti/simulatore', Ability::ContentManage],
        'content_kpi' => ['contenuti/kpi', Ability::ContentManage],
        'content_layout_texts' => ['contenuti/testi-layout', Ability::ContentManage],

        'sports_calendars' => ['anagrafiche/calendari', Ability::SportsCalendarsManage],
        'sports_import' => ['anagrafiche/import', Ability::SportsCalendarsManage],
        'sports_matches' => ['anagrafiche/partite', Ability::SportsCalendarsManage],
        'sports_stadiums' => ['anagrafiche/stadi', Ability::SportsCalendarsManage],
        'sports_seasons' => ['anagrafiche/stagioni', Ability::SportsStructureManage],
        'sports_competitions' => ['anagrafiche/competizioni', Ability::SportsStructureManage],
        'sports_clubs' => ['anagrafiche/club', Ability::SportsStructureManage],

        'reports_proposals' => ['report/proposte', Ability::ReportsView],
        'reports_agents' => ['report/agenti', Ability::ReportsView],
        'reports_clubs' => ['report/club', Ability::ReportsView],
        'reports_inventory' => ['report/magazzino', Ability::ReportsView],
        'reports_sectors' => ['report/settori', Ability::ReportsView],
        'reports_access' => ['report/accessi', Ability::AuditView],

        'audit' => ['audit', Ability::AuditView],
        'users' => ['utenti', Ability::UsersManage],
        'settings' => ['impostazioni', Ability::SettingsManage],
    ];

    /**
     * Pages already built: page key → controller action. The others show "Funzione in arrivo".
     *
     * @var array<string, array{class-string, string}>
     */
    public const CONTROLLERS = [
        'dashboard' => [DashboardController::class, 'index'],
        'profile' => [ProfileController::class, 'show'],
        'users' => [UserController::class, 'index'],
        'settings' => [SettingsController::class, 'index'],
        'sports_seasons' => [SeasonController::class, 'index'],
        'sports_competitions' => [CompetitionController::class, 'index'],
        'sports_clubs' => [ClubController::class, 'index'],
        'sports_stadiums' => [StadiumController::class, 'index'],
        'sports_calendars' => [CalendarController::class, 'index'],
        'sports_import' => [CalendarImportController::class, 'index'],
        'sports_matches' => [MatchController::class, 'index'],
        'catalog_values' => [CatalogValueController::class, 'index'],
        'catalog_led' => [PriceListController::class, 'led'],
        'catalog_partnership' => [PriceListController::class, 'partnership'],
        'catalog_hospitality' => [PriceListController::class, 'hospitality'],
        'inventory_availability' => [AvailabilityController::class, 'index'],
        'inventory_capacity' => [CapacityController::class, 'index'],
        'clients_sectors' => [CommoditySectorController::class, 'index'],
        'clients_mine' => [ClientController::class, 'mine'],
        'clients' => [ClientController::class, 'index'],
        'proposals_new' => [ProposalController::class, 'create'],
        'proposals_mine' => [ProposalController::class, 'mine'],
        'proposals_pending' => [ProposalGroupController::class, 'pending'],
        'proposals_all' => [ProposalGroupController::class, 'all'],
        'content_slides' => [SlideController::class, 'index'],
        'content_led_mockups' => [LedMockupController::class, 'index'],
        'content_simulator' => [SimulatorController::class, 'index'],
        'content_kpi' => [KpiController::class, 'index'],
        'content_layout_texts' => [LayoutTextController::class, 'index'],
        'reports_inventory' => [InventoryReportController::class, 'index'],
        'reports_access' => [AccessReportController::class, 'index'],
        'audit' => [AuditController::class, 'index'],
        'reports_proposals' => [ProposalReportController::class, 'proposals'],
        'reports_agents' => [ProposalReportController::class, 'agents'],
        'reports_clubs' => [ProposalReportController::class, 'clubs'],
        'reports_sectors' => [ProposalReportController::class, 'sectors'],
    ];

    /**
     * Pages reached from the user menu of the top bar instead of the side menu (D-267).
     *
     * @var list<string>
     */
    public const USER_MENU_PAGES = ['profile'];

    public static function routeName(string $key): string
    {
        return 'pages.'.$key;
    }

    public static function url(string $key): string
    {
        return route(self::routeName($key));
    }
}
