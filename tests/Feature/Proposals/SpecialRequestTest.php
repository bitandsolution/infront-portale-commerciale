<?php

use App\Domain\Proposals\Actions\CreateCustomSlide;
use App\Enums\AuditAction;
use App\Enums\CustomBlockType;
use App\Enums\NotificationType;
use App\Mail\ProposalMail;
use App\Models\Client;
use App\Models\Club;
use App\Models\ClubEnrollment;
use App\Models\CompetitionSeason;
use App\Models\InventoryPool;
use App\Models\LedFormat;
use App\Models\LedPrice;
use App\Models\PoolCapacity;
use App\Models\PriceList;
use App\Models\Proposal;
use App\Models\ProposalCustomSlide;
use App\Models\ProposalGroup;
use App\Models\Season;
use App\Models\StoredFile;
use App\Models\User;
use Database\Seeders\SystemDataSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

/*
| Special request of the agent (F10-02; D-532, D-533, D-534): tick and free text of the group, saved
| with the draft by the agent only, needed text at the sending, label in the lists of whoever approves,
| box in the detail, custom slide filled with the text, named (never copied) in the e-mail. The new
| route is in the route × role matrix (RouteMatrixTest).
*/

const SP_SPECIAL_TEXT = 'Il cliente vuole anche il naming del Family Day e un evento con i giocatori a fine stagione';

beforeEach(function () {
    Storage::fake(StoredFile::DISK);
    Mail::fake();
    $this->travelTo(Carbon::parse('2027-05-24 10:00', 'Europe/Rome'));
    $this->seed(SystemDataSeeder::class);

    $this->season = Season::query()->where('code', '2027-28')->first() ?? Season::factory()->forYear(2027)->create();
    $priceList = PriceList::factory()->published()->create(['season_id' => $this->season->id]);
    $league = CompetitionSeason::factory()->create(['season_id' => $this->season->id, 'standard_home_matches' => 19]);
    $this->format = LedFormat::query()->where('code', 'FILA_2')->firstOrFail();

    $this->club = Club::factory()->infront()->create(['name' => 'SS Lazio', 'code' => 'LAZIO']);
    ClubEnrollment::query()->create(['competition_season_id' => $league->id, 'club_id' => $this->club->id]);
    LedPrice::query()->create(['price_list_id' => $priceList->id, 'club_id' => $this->club->id, 'led_format_id' => $this->format->id, 'unit_price' => '1000.00']);
    PoolCapacity::query()->create(['season_id' => $this->season->id, 'club_id' => $this->club->id, 'inventory_pool_id' => InventoryPool::query()->where('code', 'FILA_2')->firstOrFail()->id, 'is_enabled' => true, 'seconds_per_match' => 600]);

    $this->agent = User::factory()->agent()->create();
    $this->admin = User::factory()->admin()->create();
    $this->manager = User::factory()->manager()->create();
    $client = Client::factory()->ownedBy($this->agent)->create();
    $this->actingAs($this->agent)->post(route('proposals.store'), ['client_id' => $client->id]);
    $this->proposal = Proposal::query()->where('client_id', $client->id)->sole();
});

/**
 * Saves the draft as the configurator does, with the club and the special request.
 *
 * @param  array{requested: bool, text: string}|null  $special
 */
function spSave(User $actor, Proposal $proposal, ?array $special, string $route = 'proposals.update'): TestResponse
{
    $proposal->refresh();
    $version = $proposal->workingVersion;
    $data = [
        'lock_version' => $proposal->lock_version,
        'client_id' => $proposal->client_id,
        'season_id' => $proposal->season_id,
        'starts_on' => $version?->starts_on?->toDateString(),
        'ends_on' => $version?->ends_on?->toDateString(),
        'clubs' => [['club_id' => test()->club->id, 'partnership_tier_id' => null, 'led_format_id' => test()->format->id, 'led_seconds' => 60, 'seats' => []]],
    ];

    if ($special !== null) {
        $data['special_request'] = $special;
    }

    return test()->actingAs($actor)->from(route('proposals.edit', ['proposal' => $proposal, 'passo' => 5]))->put(route($route, $proposal), $data);
}

function spGroup(Proposal $proposal): ProposalGroup
{
    return ProposalGroup::query()->findOrFail($proposal->proposal_group_id);
}

function spSubmit(object $test): TestResponse
{
    return test()->actingAs($test->agent)
        ->from(route('proposals.edit', ['proposal' => $test->proposal, 'passo' => 6]))
        ->post(route('proposals.groups.submit', $test->proposal->proposal_group_id));
}

it('D-532: the agent saves tick and text of the special request with the draft, in the audit', function () {
    spSave($this->agent, $this->proposal, ['requested' => true, 'text' => '  '.SP_SPECIAL_TEXT.' '])->assertSessionHasNoErrors();

    $group = spGroup($this->proposal);
    $event = auditEventsOf(AuditAction::ProposalDraftUpdated)->last();

    expect($group->has_special_request)->toBeTrue()
        ->and($group->special_request)->toBe(SP_SPECIAL_TEXT)
        ->and($group->specialRequest())->toBe(SP_SPECIAL_TEXT)
        ->and($event?->new_values)->toMatchArray(['has_special_request' => true, 'special_request' => SP_SPECIAL_TEXT]);

    // Without the tick the text stays, so ticking it again brings it back (D-532).
    spSave($this->agent, $this->proposal, ['requested' => false, 'text' => SP_SPECIAL_TEXT])->assertSessionHasNoErrors();
    expect(spGroup($this->proposal)->specialRequest())->toBeNull()
        ->and(spGroup($this->proposal)->special_request)->toBe(SP_SPECIAL_TEXT);

    $this->actingAs($this->agent)->get(route('proposals.edit', ['proposal' => $this->proposal, 'passo' => 2]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('draft.specialRequest', ['requested' => false, 'text' => SP_SPECIAL_TEXT, 'maxLength' => 2000, 'editable' => true]));
});

it('D-532: the text has at most 2.000 characters, and a save without it leaves the request as it is', function () {
    spSave($this->agent, $this->proposal, ['requested' => true, 'text' => str_repeat('a', 2001)])->assertSessionHasErrors('special_request.text');
    spSave($this->agent, $this->proposal, ['requested' => true, 'text' => SP_SPECIAL_TEXT])->assertSessionHasNoErrors();
    spSave($this->agent, $this->proposal, null)->assertSessionHasNoErrors();

    expect(spGroup($this->proposal)->specialRequest())->toBe(SP_SPECIAL_TEXT);
});

it('D-532: with the tick the text is needed to send the proposal', function () {
    spSave($this->agent, $this->proposal, ['requested' => true, 'text' => ''])->assertSessionHasNoErrors();

    spSubmit($this)->assertSessionHas('toast.message', 'Hai spuntato «Richiesta speciale»: scrivi la richiesta prima dell\'invio, oppure togli la spunta');
    expect($this->proposal->refresh()->status->value)->toBe('draft');

    spSave($this->agent, $this->proposal, ['requested' => true, 'text' => SP_SPECIAL_TEXT])->assertSessionHasNoErrors();
    spSubmit($this)->assertSessionHasNoErrors();
    expect($this->proposal->refresh()->status->value)->toBe('submitted');
});

it('D-534: the e-mail of the sending names the special request without its text', function () {
    spSave($this->agent, $this->proposal, ['requested' => true, 'text' => SP_SPECIAL_TEXT]);
    spSubmit($this);

    Mail::assertQueued(ProposalMail::class, function (ProposalMail $mail): bool {
        return $mail->type === NotificationType::ProposalSubmitted && $mail->hasTo($this->admin->email)
            && $mail->subjectText() === 'Nuova proposta da approvare: n. '.$this->proposal->number.' · richiesta speciale'
            && ($mail->details['Richiesta speciale'] ?? null) === 'Sì: leggila nel dettaglio della proposta'
            && ! str_contains((string) json_encode($mail->details), 'Family Day');
    });
});

it('D-534: whoever approves sees the label in the lists and the box in the detail; the agent reads it', function () {
    spSave($this->agent, $this->proposal, ['requested' => true, 'text' => SP_SPECIAL_TEXT]);
    spSubmit($this);
    $group = $this->proposal->proposal_group_id;

    $this->actingAs($this->manager)->get(route('pages.proposals_pending'))
        ->assertInertia(fn (Assert $page) => $page->where('groups.0.specialRequest', true));
    $this->actingAs($this->manager)->get(route('pages.proposals_all', ['speciale' => '1']))
        ->assertInertia(fn (Assert $page) => $page->where('special', true)->has('groups', 1));
    $this->actingAs($this->manager)->get(route('pages.dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('dashboard.pending.0.specialRequest', true));
    $this->actingAs($this->manager)->get(route('proposals.groups.show', $group))
        ->assertInertia(fn (Assert $page) => $page
            ->where('group.specialRequest', SP_SPECIAL_TEXT)
            ->where('group.specialRequestSlideUrl', route('proposals.groups.custom-slides.special-request', $group)));
    $this->actingAs($this->agent)->get(route('proposals.groups.show', $group))
        ->assertInertia(fn (Assert $page) => $page
            ->where('group.specialRequest', SP_SPECIAL_TEXT)
            ->where('group.specialRequestSlideUrl', null));

    // A group without the special request is not listed by the filter.
    spGroup($this->proposal)->update(['has_special_request' => false]);
    $this->actingAs($this->manager)->get(route('pages.proposals_all', ['speciale' => '1']))
        ->assertInertia(fn (Assert $page) => $page->has('groups', 0));
});

it('D-533: in review mode whoever approves does not change the special request', function () {
    spSave($this->agent, $this->proposal, ['requested' => true, 'text' => SP_SPECIAL_TEXT]);
    spSubmit($this);
    $this->actingAs($this->manager)->get(route('proposals.groups.show', $this->proposal->proposal_group_id));

    spSave($this->manager, $this->proposal, ['requested' => false, 'text' => 'Altro'], 'proposals.review.update')->assertSessionHasNoErrors();

    expect(spGroup($this->proposal)->specialRequest())->toBe(SP_SPECIAL_TEXT);
});

it('D-534: "Crea una slide personalizzata dal testo" fills a custom slide with the text, in pieces of 1.000 characters', function () {
    $long = trim(str_repeat('Naming del Family Day con evento in hospitality. ', 30));
    spSave($this->agent, $this->proposal, ['requested' => true, 'text' => $long]);
    spSubmit($this);
    $group = $this->proposal->proposal_group_id;
    $this->actingAs($this->manager)->get(route('proposals.groups.show', $group));

    $this->actingAs($this->manager)
        ->from(route('proposals.groups.show', $group))
        ->post(route('proposals.groups.custom-slides.special-request', $group))
        ->assertSessionHas('toast.message', 'Slide «Richiesta speciale» creata con il testo della richiesta speciale: rifiniscila nel documento');

    $slide = ProposalCustomSlide::query()->where('proposal_group_id', $group)->sole();
    $texts = collect($slide->blocks)->where('type', CustomBlockType::Text->value)->pluck('text');

    expect($slide->title)->toBe('Richiesta speciale')
        ->and($slide->blocks[0]['type'])->toBe(CustomBlockType::Title->value)
        ->and($texts)->toHaveCount(2)
        ->and($texts->every(fn (string $text): bool => mb_strlen($text) <= 1000))->toBeTrue()
        ->and($texts->implode(' '))->toBe($long)
        ->and(auditEventsOf(AuditAction::ProposalCustomSlideCreated))->toHaveCount(1);
});

it('D-534: without a special request the slide is not created', function () {
    spSave($this->agent, $this->proposal, ['requested' => false, 'text' => SP_SPECIAL_TEXT]);
    spSubmit($this);
    $group = $this->proposal->proposal_group_id;
    $this->actingAs($this->manager)->get(route('proposals.groups.show', $group));

    $this->actingAs($this->manager)
        ->from(route('proposals.groups.show', $group))
        ->post(route('proposals.groups.custom-slides.special-request', $group))
        ->assertSessionHas('toast.message', 'Questa proposta non ha una richiesta speciale da copiare nella slide');

    expect(ProposalCustomSlide::query()->where('proposal_group_id', $group)->exists())->toBeFalse();
});

it('cuts the text at the last line break or space', function () {
    expect(CreateCustomSlide::chunks("uno due\ntre", 8))->toBe(['uno due', 'tre'])
        ->and(CreateCustomSlide::chunks('abcdefghij', 4))->toBe(['abcd', 'efgh', 'ij']);
});
