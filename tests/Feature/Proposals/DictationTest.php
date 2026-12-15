<?php

use App\Domain\Proposals\Dictation\ApplyDictation;
use App\Domain\Proposals\Dictation\ClaudeInterpreter;
use App\Domain\Proposals\Dictation\DictationCatalog;
use App\Domain\Proposals\Dictation\DictationResolver;
use App\Domain\Proposals\Dictation\InterpretDictation;
use App\Models\Client;
use App\Models\Club;
use App\Models\ClubEnrollment;
use App\Models\CompetitionSeason;
use App\Models\HospitalityCapacity;
use App\Models\HospitalityPrice;
use App\Models\HospitalityVariant;
use App\Models\InventoryPool;
use App\Models\LedFormat;
use App\Models\LedPrice;
use App\Models\PartnershipCapacity;
use App\Models\PartnershipPrice;
use App\Models\PartnershipTier;
use App\Models\PoolCapacity;
use App\Models\PriceList;
use App\Models\Proposal;
use App\Models\ProposalVersionClub;
use App\Models\Season;
use App\Models\StoredFile;
use App\Models\User;
use Database\Seeders\SystemDataSeeder;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/*
| Dictation of a new proposal (F10-01, D-531): without an API key the
| simulated interpreter answers; the result is checked against the sellable options and the draft is
| created with CreateDraft and SaveDraft. The routes answer only with AI_DICTATION=true (404
| otherwise); the route × role matrix runs with the dictation on.
*/

beforeEach(function () {
    Storage::fake(StoredFile::DISK);
    config(['dictation.api_key' => null]);
    $this->travelTo(Carbon::parse('2027-05-24 10:00', 'Europe/Rome'));
    $this->seed(SystemDataSeeder::class);

    $this->season = Season::query()->where('code', '2027-28')->first() ?? Season::factory()->forYear(2027)->create();
    $this->priceList = PriceList::factory()->published()->create(['season_id' => $this->season->id]);
    $this->league = CompetitionSeason::factory()->create(['season_id' => $this->season->id, 'standard_home_matches' => 19]);

    $this->udinese = dictClub($this, 'Udinese Calcio', 'Udinese', 'UDINESE');
    $this->lazio = dictClub($this, 'SS Lazio', 'Lazio', 'LAZIO');

    foreach ([$this->udinese, $this->lazio] as $club) {
        foreach (['JUMBO', 'FILA_1', 'FILA_2'] as $code) {
            LedPrice::query()->create(['price_list_id' => $this->priceList->id, 'club_id' => $club->id, 'led_format_id' => LedFormat::query()->where('code', $code)->firstOrFail()->id, 'unit_price' => '3000.00']);
        }

        foreach (['FILA_1', 'FILA_2'] as $pool) {
            PoolCapacity::query()->create(['season_id' => $this->season->id, 'club_id' => $club->id, 'inventory_pool_id' => InventoryPool::query()->where('code', $pool)->firstOrFail()->id, 'is_enabled' => true, 'seconds_per_match' => $club->is($this->lazio) ? 45 : 1800]);
        }

        $tier = PartnershipTier::query()->where('code', 'PREMIUM')->firstOrFail();
        PartnershipPrice::query()->create(['price_list_id' => $this->priceList->id, 'club_id' => $club->id, 'partnership_tier_id' => $tier->id, 'season_price' => '135000.00']);
        PartnershipCapacity::query()->create(['season_id' => $this->season->id, 'club_id' => $club->id, 'partnership_tier_id' => $tier->id, 'is_enabled' => true, 'quantity' => 4]);

        $variant = HospitalityVariant::query()->where('code', 'PREMIUM')->firstOrFail();
        HospitalityPrice::query()->create(['price_list_id' => $this->priceList->id, 'club_id' => $club->id, 'hospitality_variant_id' => $variant->id, 'seat_price' => '3500.00']);
        HospitalityCapacity::query()->create(['season_id' => $this->season->id, 'club_id' => $club->id, 'hospitality_variant_id' => $variant->id, 'is_enabled' => true, 'seats' => 60]);
    }

    $this->agent = User::factory()->agent()->create();
    $this->client = Client::factory()->ownedBy($this->agent)->create(['company_name' => 'Birra Aurora S.p.A.']);
    Client::factory()->ownedBy($this->agent)->create(['company_name' => 'Vela Assicurazioni S.p.A.']);
});

function dictClub(object $test, string $name, string $short, string $code): Club
{
    $club = Club::factory()->infront()->create(['name' => $name, 'short_name' => $short, 'code' => $code]);
    ClubEnrollment::query()->create(['competition_season_id' => $test->league->id, 'club_id' => $club->id]);

    return $club;
}

it('understands client, clubs, package, LED, seats and period without the AI', function () {
    $result = app(InterpretDictation::class)->handle(
        $this->agent,
        'Birra Aurora, Udinese, pacchetto Premium, LED Jumbo un minuto e 2 posti hospitality premium, da ottobre a fine stagione',
    );

    expect($result->source)->toBe('simulated')
        ->and($result->clientId)->toBe($this->client->id)
        ->and($result->startsOn)->toBe('2027-10-01')
        ->and($result->endsOn)->toBe($this->season->ends_on->toDateString())
        ->and($result->clubs)->toHaveCount(1)
        ->and($result->clubs[0]['clubId'])->toBe($this->udinese->id)
        ->and($result->clubs[0]['tierId'])->toBe(PartnershipTier::query()->where('code', 'PREMIUM')->value('id'))
        ->and($result->clubs[0]['ledFormatId'])->toBe(LedFormat::query()->where('code', 'JUMBO')->value('id'))
        ->and($result->clubs[0]['ledSeconds'])->toBe(60)
        ->and($result->clubs[0]['seats'])->toBe([HospitalityVariant::query()->where('code', 'PREMIUM')->value('id') => 2]);
});

it('reduces the LED to the residual and says so', function () {
    $result = app(InterpretDictation::class)->handle($this->agent, 'Vela, Lazio, prima fila un minuto');

    expect($result->clientId)->not->toBe($this->client->id)
        ->and($result->clubs[0]['ledSeconds'])->toBe(30)
        ->and($result->notes)->toContain('Lazio: LED ridotto a 0′30″ per il residuo disponibile.');
});

it('creates the draft with the dictated clubs, priced by the server', function () {
    $result = app(InterpretDictation::class)->handle($this->agent, 'Aurora: Udinese e Lazio, pacchetto Premium, 2 posti hospitality, da novembre a marzo');
    ['proposal' => $proposal, 'clubsSaved' => $saved] = app(ApplyDictation::class)->handle($this->agent, $result);

    $version = $proposal->workingVersion;
    $rows = ProposalVersionClub::query()->where('proposal_version_id', $version->id)->get();

    expect($saved)->toBeTrue()
        ->and($proposal->client_id)->toBe($this->client->id)
        ->and($version->starts_on->toDateString())->toBe('2027-11-01')
        ->and($version->ends_on->toDateString())->toBe('2028-03-31')
        ->and($rows)->toHaveCount(2)
        ->and((float) $version->list_total)->toBeGreaterThan(0.0);
});

it('needs a client of the agent to create the draft', function () {
    $result = app(InterpretDictation::class)->handle($this->agent, 'Udinese con LED prima fila');

    expect($result->canCreate())->toBeFalse()
        ->and($result->notes)->toContain('Nessun cliente riconosciuto tra i tuoi clienti.');
});

it('asks Claude with the catalog and a JSON schema, and checks its answer', function () {
    $answer = [
        'client_id' => $this->client->id,
        'starts_on' => '2027-10-01',
        'ends_on' => null,
        'clubs' => [['club_id' => $this->udinese->id, 'tier' => 'PREMIUM', 'led_format' => 'JUMBO', 'led_seconds' => 95, 'seats' => []]],
        'not_understood' => ['Inter non è tra i club vendibili'],
    ];
    $history = [];
    $handler = HandlerStack::create(new MockHandler([
        new Response(200, ['Content-Type' => 'application/json'], (string) json_encode([
            'id' => 'msg_test', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-5',
            'content' => [['type' => 'text', 'text' => json_encode($answer)]],
            'stop_reason' => 'end_turn', 'stop_sequence' => null, 'stop_details' => null, 'container' => null, 'diagnostics' => null,
            'usage' => ['input_tokens' => 10, 'output_tokens' => 10],
        ])),
    ]));
    $handler->push(Middleware::history($history));

    $catalog = DictationCatalog::for($this->agent);
    $interpreter = new ClaudeInterpreter('test-key', 'claude-opus-5-5', 'low', 10, new GuzzleHttp\Client(['handler' => $handler]));
    $raw = $interpreter->interpret('Aurora, Udinese, Premium, Jumbo, Inter', $catalog, '2026-12-12');
    $result = app(DictationResolver::class)->resolve('…', 'claude', $raw, $catalog);

    $body = json_decode((string) $history[0]['request']->getBody(), true);

    expect($body['model'])->toBe('claude-opus-5-5')
        ->and($body['output_config']['effort'])->toBe('low')
        ->and($body['output_config']['format']['type'])->toBe('json_schema')
        ->and($body['output_config']['format']['schema']['properties']['clubs']['items']['properties']['club_id']['enum'])->toContain($this->udinese->id)
        ->and($body['system'])->toContain('Udinese')
        ->and($result->clubs[0]['ledSeconds'])->toBe(90)
        ->and($result->endsOn)->toBe($this->season->ends_on->toDateString())
        ->and($result->notes)->toContain('Inter non è tra i club vendibili');
});

it('D-531: without AI_DICTATION the dictation does not exist', function () {
    config(['dictation.enabled' => false]);
    $this->actingAs($this->agent);

    $this->post(route('proposals.dictation.interpret'), ['text' => 'Aurora, Udinese'])->assertNotFound();
    $this->post(route('proposals.dictation.apply'))->assertNotFound();
    $this->get(route('pages.proposals_new'))->assertInertia(fn ($page) => $page->where('dictationPanel', null));
});

it('D-531: interprets and creates the draft through the routes of the portal', function () {
    config(['dictation.enabled' => true]);
    $this->actingAs($this->agent);

    $this->get(route('pages.proposals_new'))->assertInertia(fn ($page) => $page->where('dictationPanel.aiConfigured', false));
    $this->from(route('pages.proposals_new'))
        ->post(route('proposals.dictation.interpret'), ['text' => 'Birra Aurora, Udinese, pacchetto Premium'])
        ->assertRedirect(route('pages.proposals_new'))
        ->assertSessionHas('dictation', fn (array $outcome): bool => $outcome['client'] === 'Birra Aurora S.p.A.' && $outcome['canCreate'] === true);

    $response = $this->post(route('proposals.dictation.apply'));
    $proposal = Proposal::query()->where('agent_id', $this->agent->id)->sole();

    $response->assertRedirect(route('proposals.edit', ['proposal' => $proposal, 'passo' => 4]))
        ->assertSessionMissing('toast');
    expect($proposal->client_id)->toBe($this->client->id);

    // F10-03 (D-535): a fixed box in the configurator says where the draft is kept.
    $this->get(route('proposals.edit', ['proposal' => $proposal, 'passo' => 4]))
        ->assertInertia(fn ($page) => $page->where('dictated', [
            'title' => 'Bozza n. '.$proposal->number.' salvata',
            'help' => 'La ritrovi in Proposte › Le mie proposte, dove puoi riaprirla e modificarla quando vuoi. Ora controlla la configurazione.',
            'mineLabel' => 'Vai a Le mie proposte',
            'mineUrl' => route('pages.proposals_mine'),
            'warning' => null,
        ]));
    $this->get(route('proposals.edit', ['proposal' => $proposal, 'passo' => 4]))
        ->assertInertia(fn ($page) => $page->where('dictated', null));
});

it('D-532: the draft created from the dictation keeps the special request of the agent', function () {
    config(['dictation.enabled' => true]);
    $this->actingAs($this->agent);

    $this->from(route('pages.proposals_new'))
        ->post(route('proposals.dictation.interpret'), ['text' => 'Birra Aurora, Udinese, pacchetto Premium']);
    $this->post(route('proposals.dictation.apply'), ['special_request' => ['requested' => true, 'text' => ' Evento con i giocatori a fine stagione ']]);

    $proposal = Proposal::query()->where('agent_id', $this->agent->id)->sole();

    expect($proposal->group?->specialRequest())->toBe('Evento con i giocatori a fine stagione');
});

it('D-532: the draft created from the dictation keeps the special request of the agent', function () {
    config(['dictation.enabled' => true]);
    $this->actingAs($this->agent);

    $this->from(route('pages.proposals_new'))
        ->post(route('proposals.dictation.interpret'), ['text' => 'Birra Aurora, Udinese, pacchetto Premium']);
    $this->post(route('proposals.dictation.apply'), ['special_request' => ['requested' => true, 'text' => ' Evento con i giocatori a fine stagione ']]);

    $proposal = Proposal::query()->where('agent_id', $this->agent->id)->sole();

    expect($proposal->group?->specialRequest())->toBe('Evento con i giocatori a fine stagione');
});
