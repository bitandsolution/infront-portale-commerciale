<?php

use App\Domain\Content\Data\LayoutOptions;
use App\Domain\Documents\Contracts\RendersPdf;
use App\Domain\Documents\Data\LayoutPage;
use App\Domain\Documents\Layouts\RecapStyle;
use App\Enums\AuditAction;
use App\Enums\DocumentLayout;
use App\Enums\DocumentType;
use App\Enums\SlideDocumentType;
use App\Models\Club;
use App\Models\ClubEnrollment;
use App\Models\CompetitionSeason;
use App\Models\Season;
use App\Models\Slide;
use App\Models\SlideSection;
use App\Models\StoredFile;
use App\Models\User;
use App\Support\Files\SampleFiles;
use Database\Seeders\SystemDataSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Fakes\FakePdfRenderer;

/*
| Options of the layouts (D-250, D-487, D-509…D-513; slice F6, PR F6-05): the fields of the slide form
| for the cover and the recaps, the rules, the audit and the preview with sample data. The pages of
| the documents are in DocumentGenerationTest, the drawing in DocumentLayoutsTest; the permissions of
| the preview are in the route × role matrix.
*/

beforeEach(function () {
    Storage::fake(StoredFile::DISK);
    $this->seed(SystemDataSeeder::class);
    $this->season = Season::factory()->create();
    $this->admin = User::factory()->admin()->create();
    $this->manager = User::factory()->manager()->create();
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function loForm(array $overrides = []): array
{
    return array_merge([
        'title' => 'Copertina network',
        'scope' => 'infront',
        'club_id' => '',
        'document_type' => 'both',
        'slide_section_id' => (string) SlideSection::query()->where('code', 'INTRO')->value('id'),
        'sort_order' => '10',
        'layout' => 'cover',
        'is_active' => '1',
        'image' => UploadedFile::fake()->createWithContent('slide.png', SampleFiles::png(1920, 1080)),
        'conditions' => [],
        'layout_options' => [],
    ], $overrides);
}

function loClub(Season $season, ?string $color = '#87D8F7'): Club
{
    $club = Club::factory()->infront()->create(['name' => 'SS Lazio', 'primary_color' => $color]);
    ClubEnrollment::query()->create(['competition_season_id' => CompetitionSeason::factory()->for($season)->create()->id, 'club_id' => $club->id]);

    return $club;
}

function loRenderer(): FakePdfRenderer
{
    $renderer = app(RendersPdf::class);
    assert($renderer instanceof FakePdfRenderer);

    return $renderer;
}

it('D-509: the manager saves the box of the logo and the colour of the date of a cover; the audit records them', function () {
    $this->actingAs($this->manager)
        ->post(route('content.slides.store'), loForm(['layout_options' => [
            'logo_left' => '40', 'logo_top' => '500', 'logo_width' => '600', 'logo_height' => '200',
            'date_color' => '#003876',
            // Not an option of the cover: ignored (D-509).
            'text_color' => '#FF0000',
        ]]))
        ->assertSessionHasNoErrors();

    $slide = Slide::query()->sole();

    expect($slide->layout_options)->toBe(['logo_box' => [40, 500, 600, 200], 'date_color' => '#003876'])
        ->and($slide->layoutOptions()->logoBox)->toBe([40, 500, 600, 200])
        ->and(soleAuditEvent(AuditAction::SlideCreated)->new_values['layout_options'])->toBe('logo_box: 40, 500, 600×200; date_color: #003876');
});

it('D-509: empty options take the defaults and nothing is saved', function () {
    $this->actingAs($this->admin)
        ->post(route('content.slides.store'), loForm())
        ->assertSessionHasNoErrors();

    $slide = Slide::query()->sole();

    expect($slide->layout_options)->toBeNull()
        ->and($slide->layoutOptions())->toEqual(new LayoutOptions)
        ->and(soleAuditEvent(AuditAction::SlideCreated)->new_values['layout_options'])->toBeNull();
});

it('D-510: a club recap keeps accent and text colour, in capitals; the change is in the audit', function () {
    $club = loClub($this->season);
    $form = loForm([
        'title' => 'Recap Lazio',
        'scope' => 'club',
        'club_id' => (string) $club->id,
        'document_type' => 'club',
        'slide_section_id' => (string) SlideSection::query()->where('code', 'RECAP')->value('id'),
        'layout' => 'club_recap',
        'layout_options' => ['accent_color' => '#003876', 'logo_left' => '10'],
    ]);
    $this->actingAs($this->admin)->post(route('content.slides.store'), $form)->assertSessionHasNoErrors();
    $slide = Slide::query()->sole();

    $this->actingAs($this->admin)
        ->put(route('content.slides.update', $slide), array_merge($form, ['image' => null, 'layout_options' => ['accent_color' => '#003876', 'text_color' => '#1a1a1a']]))
        ->assertSessionHasNoErrors();

    $event = soleAuditEvent(AuditAction::SlideUpdated);

    expect($slide->refresh()->layout_options)->toBe(['accent_color' => '#003876', 'text_color' => '#1A1A1A'])
        ->and($event->old_values)->toBe(['layout_options' => 'accent_color: #003876'])
        ->and($event->new_values)->toBe(['layout_options' => 'accent_color: #003876; text_color: #1A1A1A']);
});

it('D-509: a static slide has no options, whatever the form sends', function () {
    $this->actingAs($this->admin)
        ->post(route('content.slides.store'), loForm(['layout' => 'static', 'layout_options' => ['date_color' => '#003876']]))
        ->assertSessionHasNoErrors();

    expect(Slide::query()->sole()->layout_options)->toBeNull();
});

it('D-509, D-513: the box of the logo is four numbers inside the slide, at least 50 px; colours are #RRGGBB', function (array $options, string $field, string $message) {
    $this->actingAs($this->admin)
        ->post(route('content.slides.store'), loForm(['layout_options' => $options]))
        ->assertSessionHasErrors([$field => $message]);

    expect(Slide::query()->count())->toBe(0);
})->with([
    'incomplete box' => [['logo_left' => '40', 'logo_top' => '500'], 'layout_options.logo_box', 'Indica tutti e quattro i valori del riquadro del logo, oppure lasciali tutti vuoti.'],
    'box outside' => [['logo_left' => '1500', 'logo_top' => '500', 'logo_width' => '600', 'logo_height' => '200'], 'layout_options.logo_box', 'Il riquadro del logo deve stare dentro la slide (1920×1080) ed essere almeno 50×50.'],
    'box too small' => [['logo_left' => '40', 'logo_top' => '500', 'logo_width' => '30', 'logo_height' => '200'], 'layout_options.logo_box', 'Il riquadro del logo deve stare dentro la slide (1920×1080) ed essere almeno 50×50.'],
    'not a number' => [['logo_left' => 'a', 'logo_top' => '500', 'logo_width' => '600', 'logo_height' => '200'], 'layout_options.logo_left', 'Il campo distanza da sinistra deve essere un numero intero.'],
    'colour' => [['date_color' => 'blu'], 'layout_options.date_color', 'Il formato del campo colore della data non è valido.'],
]);

it('D-512: the form shows the saved options, the defaults and the preview of a slide with its image', function () {
    $slide = Slide::factory()->forSeason($this->season)->layout(DocumentLayout::Cover)
        ->create(['layout_options' => ['logo_box' => [40, 500, 600, 200]]]);
    $static = Slide::factory()->forSeason($this->season)->create();

    $this->actingAs($this->manager)
        ->get(route('content.slides.edit', $slide))
        ->assertInertia(fn (Assert $page) => $page
            ->where('slide.layoutOptions', [
                'logo_left' => '40', 'logo_top' => '500', 'logo_width' => '600', 'logo_height' => '200',
                'date_color' => '', 'accent_color' => '', 'text_color' => '',
            ])
            ->where('options.layoutOptions.keys.cover', ['logo_box', 'date_color'])
            ->where('options.layoutOptions.keys.club_recap', ['accent_color', 'text_color'])
            ->where('options.layoutOptions.keys.network_recap', ['text_color'])
            ->where('options.layoutOptions.defaults.logoBoxes.club', [37, 536, 549, 181])
            ->where('options.layoutOptions.defaults.dateColor', '#FFFFFF')
            ->where('previewUrl', route('content.slides.preview', $slide)));

    $this->actingAs($this->manager)
        ->get(route('content.slides.edit', $static))
        ->assertInertia(fn (Assert $page) => $page->where('previewUrl', null));

    $this->actingAs($this->manager)
        ->get(route('content.slides.create'))
        ->assertInertia(fn (Assert $page) => $page->where('previewUrl', null));
});

it('D-512: the preview of a cover uses the values of the form, not saved, with a sample logo and today\'s date', function () {
    $this->travelTo(Carbon::parse('2027-05-24 10:00', 'Europe/Rome'));
    $slide = Slide::factory()->forSeason($this->season)->layout(DocumentLayout::Cover)
        ->create(['layout_options' => ['date_color' => '#000000']]);

    $response = $this->actingAs($this->manager)
        ->get(route('content.slides.preview', ['slide' => $slide, 'layout_options' => [
            'logo_left' => '40', 'logo_top' => '500', 'logo_width' => '600', 'logo_height' => '200', 'date_color' => '#003876',
        ]]))
        ->assertOk();

    $page = loRenderer()->screenshots[0];
    assert($page instanceof LayoutPage);

    expect($response->headers->get('Content-Type'))->toBe('image/png')
        ->and($page->layout)->toBe(DocumentLayout::Cover)
        ->and($page->backgroundPath)->toBeString()
        ->and($page->data['type'])->toBe(DocumentType::Network)
        ->and($page->data['date'])->toBe('24/05/2027')
        ->and($page->data['logo'])->toBeString()
        ->and($page->data['logoBox'])->toBe([40, 500, 600, 200])
        ->and($page->data['dateColor'])->toBe('#003876')
        // Nothing is saved by the preview.
        ->and($slide->refresh()->layout_options)->toBe(['date_color' => '#000000']);
});

it('D-512: the preview of a club recap takes the accent of the form, otherwise the colour of the club', function () {
    $club = loClub($this->season);
    $slide = Slide::factory()->forSeason($this->season)->forClub($club)->document(SlideDocumentType::Club)
        ->layout(DocumentLayout::ClubRecap)->create();

    $this->actingAs($this->admin)->get(route('content.slides.preview', ['slide' => $slide, 'layout_options' => ['text_color' => '#111111']]))->assertOk();
    $this->actingAs($this->admin)->get(route('content.slides.preview', ['slide' => $slide, 'layout_options' => ['accent_color' => '#003876']]))->assertOk();

    [$default, $accent] = loRenderer()->screenshots;
    assert($default instanceof LayoutPage && $accent instanceof LayoutPage);
    $defaultStyle = $default->data['style'];
    assert($defaultStyle instanceof RecapStyle);

    expect($default->layout)->toBe(DocumentLayout::ClubRecap)
        ->and($defaultStyle->headerBackground)->toBe('#87D8F7')
        ->and($defaultStyle->textColor)->toBe('#111111')
        ->and($defaultStyle->firstColumnTitle)->toBe('SS LAZIO')
        ->and($default->data['title'])->toBe('Proposta A')
        ->and($accent->data['style']->headerBackground)->toBe('#003876');
});

it('D-512: no preview for a slide without options, and none with wrong values', function () {
    $static = Slide::factory()->forSeason($this->season)->create();
    $cover = Slide::factory()->forSeason($this->season)->layout(DocumentLayout::Cover)->create();

    $this->actingAs($this->admin)->get(route('content.slides.preview', $static))->assertNotFound();

    $this->actingAs($this->admin)
        ->getJson(route('content.slides.preview', ['slide' => $cover, 'layout_options' => ['date_color' => 'blu']]))
        ->assertUnprocessable();

    expect(loRenderer()->screenshots)->toBe([]);
});
