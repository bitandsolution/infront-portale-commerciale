<?php

use App\Domain\Content\Actions\UpdateLayoutTexts;
use App\Domain\Content\Exceptions\ContentActionNotAllowed;
use App\Domain\Content\Services\LayoutTexts;
use App\Enums\AuditAction;
use App\Enums\LayoutTextKey;
use App\Models\AuditEvent;
use App\Models\LayoutText;
use App\Models\User;
use App\Support\Navigation\PortalPages;
use Database\Seeders\ContentSystemDataSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

/*
| Fixed texts of the layouts (D-124, D-202, D-518, D-520; slice F7-01): system data, page, save with
| the placeholders, audit, defaults while the row is missing, database constraints. The texts in the
| documents are checked in DocumentGenerationTest; permissions in RouteMatrixTest.
*/

/**
 * The form of the page with every text in force, and the given changes (name → text).
 *
 * @param  array<string, string>  $changes
 * @return array{texts: array<string, string>}
 */
function layoutTextsForm(array $changes = []): array
{
    $texts = [];

    foreach (LayoutTextKey::cases() as $key) {
        $texts[$key->field()] = app(LayoutTexts::class)->get($key);
    }

    return ['texts' => array_merge($texts, $changes)];
}

it('D-518: the seeder creates the texts with their defaults, and leaves a changed text unchanged', function () {
    (new ContentSystemDataSeeder)->run();

    expect(LayoutText::query()->count())->toBe(count(LayoutTextKey::cases()))
        ->and(LayoutText::query()->where('layout_code', 'recap')->where('key', 'vat_note')->value('body'))->toBe('Importi IVA esclusa')
        ->and(LayoutText::query()->where('layout_code', 'kpis')->where('key', 'missing_value')->value('body'))->toBe('n.d.');

    LayoutText::query()->where('key', 'vat_note')->update(['body' => 'Importi al netto di IVA']);
    (new ContentSystemDataSeeder)->run();

    expect(LayoutText::query()->count())->toBe(count(LayoutTextKey::cases()))
        ->and(LayoutText::query()->where('key', 'vat_note')->value('body'))->toBe('Importi al netto di IVA');
});

it('D-518, D-520: without rows the documents use the defaults, "n.d." for a missing value', function () {
    $texts = new LayoutTexts;

    expect($texts->get(LayoutTextKey::VatNote))->toBe('Importi IVA esclusa')
        ->and($texts->get(LayoutTextKey::MissingValue))->toBe('n.d.')
        ->and($texts->render(LayoutTextKey::TopMatchesSentence, ['{partite}' => '38', '{top}' => '4']))
        ->toBe('38 partite casalinghe di campionato, di cui 4 top match*');
});

it('D-518: admin and manager see the texts grouped by layout, with placeholders and defaults', function (string $role) {
    (new ContentSystemDataSeeder)->run();

    $this->actingAs(User::factory()->{$role}()->create())
        ->get(PortalPages::url('content_layout_texts'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Content/LayoutTexts/Index')
            ->has('groups', 5)
            ->where('groups.0.label', 'Recap economico')
            ->where('groups.0.texts.0.name', 'vat_note')
            ->where('groups.0.texts.0.body', 'Importi IVA esclusa')
            ->where('groups.0.texts.0.updatedAt', null)
            ->where('groups.2.texts.1.placeholders', ['{partite}', '{top}'])
            ->where('saveUrl', route('content.layout-texts.update')));
})->with(['admin', 'manager']);

it('D-518: the manager saves a changed text; one audit event with the text before and after', function () {
    (new ContentSystemDataSeeder)->run();
    $manager = User::factory()->manager()->create();

    $this->actingAs($manager)
        ->from(PortalPages::url('content_layout_texts'))
        ->put(route('content.layout-texts.update'), layoutTextsForm(['vat_note' => '  Importi al netto di IVA  ']))
        ->assertRedirect(PortalPages::url('content_layout_texts'))
        ->assertSessionHas('toast.message', 'Testi dei layout salvati (1 modificati)');

    $text = LayoutText::query()->where('key', 'vat_note')->sole();
    $event = AuditEvent::query()->where('action', AuditAction::LayoutTextUpdated->value)->sole();

    expect($text->body)->toBe('Importi al netto di IVA')
        ->and($text->updated_by)->toBe($manager->id)
        ->and((new LayoutTexts)->get(LayoutTextKey::VatNote))->toBe('Importi al netto di IVA')
        ->and($event->object_type)->toBe('layout_text')
        ->and($event->object_label)->toBe('Recap economico · Nota IVA')
        ->and($event->old_values)->toBe(['body' => 'Importi IVA esclusa'])
        ->and($event->new_values)->toBe(['body' => 'Importi al netto di IVA']);

    $this->actingAs($manager)
        ->put(route('content.layout-texts.update'), layoutTextsForm())
        ->assertSessionHas('toast.message', 'Nessuna modifica da salvare');

    expect(AuditEvent::query()->where('action', AuditAction::LayoutTextUpdated->value)->count())->toBe(1);
});

it('D-518: a text changed before the seeder creates its row, with the default as the text before', function () {
    $admin = User::factory()->admin()->create();

    $changed = app(UpdateLayoutTexts::class)->handle([LayoutTextKey::MissingValue->value => 'N/D'], $admin);

    expect($changed)->toBe(1)
        ->and(LayoutText::query()->where('key', 'missing_value')->value('body'))->toBe('N/D')
        ->and(AuditEvent::query()->where('action', AuditAction::LayoutTextUpdated->value)->sole()->old_values)->toBe(['body' => 'n.d.']);
});

it('D-518: an empty text, a text too long or without its placeholders is refused under the field', function () {
    (new ContentSystemDataSeeder)->run();
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->from(PortalPages::url('content_layout_texts'))
        ->put(route('content.layout-texts.update'), layoutTextsForm([
            'vat_note' => '   ',
            'missing_value' => 'non disponibile',
            'top_matches_sentence' => '{partite} partite casalinghe',
        ]))
        ->assertSessionHasErrors([
            'texts.vat_note' => 'Scrivi il testo: non può restare vuoto.',
            'texts.missing_value' => 'Il testo può avere al massimo 10 caratteri.',
            'texts.top_matches_sentence' => 'Il testo deve contenere {top}.',
        ]);

    expect(LayoutText::query()->where('key', 'vat_note')->value('body'))->toBe('Importi IVA esclusa')
        ->and(AuditEvent::query()->where('action', AuditAction::LayoutTextUpdated->value)->exists())->toBeFalse();
});

it('D-518: the Action refuses an unknown or invalid text and writes nothing', function () {
    $admin = User::factory()->admin()->create();

    expect(fn () => app(UpdateLayoutTexts::class)->handle(['recap.unknown' => 'Testo'], $admin))
        ->toThrow(ContentActionNotAllowed::class)
        ->and(fn () => app(UpdateLayoutTexts::class)->handle([LayoutTextKey::SourcesNote->value => 'Fonti varie'], $admin))
        ->toThrow(ContentActionNotAllowed::class, 'Il testo «Nota delle fonti» non è valido');

    expect(LayoutText::query()->count())->toBe(0);
});

it('the database refuses an empty text and a second row for the same layout, key and language', function () {
    expect(fn () => DB::table('layout_texts')->insert(['layout_code' => 'recap', 'key' => 'vat_note', 'language' => 'it', 'body' => '  ', 'created_at' => now(), 'updated_at' => now()]))
        ->toThrow(QueryException::class);

    DB::table('layout_texts')->insert(['layout_code' => 'recap', 'key' => 'vat_note', 'language' => 'it', 'body' => 'Testo', 'created_at' => now(), 'updated_at' => now()]);

    expect(fn () => DB::table('layout_texts')->insert(['layout_code' => 'recap', 'key' => 'vat_note', 'language' => 'it', 'body' => 'Altro', 'created_at' => now(), 'updated_at' => now()]))
        ->toThrow(QueryException::class);
});
