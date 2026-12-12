<?php

use App\Domain\Reels\Services\ReelScriptBuilder;
use App\Enums\ProposalStatus;
use App\Models\Proposal;
use App\Models\ProposalVersion;
use App\Models\StoredFile;
use App\Models\User;
use Database\Seeders\DevelopmentUsersSeeder;
use Database\Seeders\SystemDataSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

/*
| Prototype of the reel (demo of 14/12/2026): the script reads the frozen version of the approved
| variant and never the working one; a group without an approved variant has no reel.
*/

beforeEach(function () {
    Storage::fake(StoredFile::DISK);
    Queue::fake();
    $this->travelTo(Carbon::parse('2026-12-04 10:00', 'Europe/Rome'));
    $this->seed(SystemDataSeeder::class);
    $this->seed(DevelopmentUsersSeeder::class);
    User::factory()->admin()->create();
    config(['documents.demo_assets_path' => null]);
    Artisan::call('demo:prepare');
});

it('reel: the script of the approved Udinese proposal comes from its frozen version', function () {
    $proposal = Proposal::query()->where('status', ProposalStatus::Approved->value)->firstOrFail();
    /** @var ProposalVersion $version */
    $version = $proposal->currentVersion;
    $script = app(ReelScriptBuilder::class)->forGroup($proposal->group);

    expect($script)->not->toBeNull()
        ->and($script->versionId)->toBe($version->id)
        ->and($script->number)->toBe((int) $proposal->number)
        ->and($script->letter)->toBeNull()
        ->and($script->clientName)->toBe($version->client_name)
        ->and($script->finalTotal)->toBe((string) $version->final_total)
        ->and($script->clubs)->toHaveCount(1)
        ->and($script->clubs[0]->formatCode)->toBe('JUMBO')
        ->and($script->clubs[0]->ledSeconds)->toBe(60)
        ->and($script->clubs[0]->spotsPerMatch())->toBe(4)
        ->and($script->clubs[0]->seatCount())->toBe(4)
        ->and(array_keys($script->formats()))->toBe(['JUMBO'])
        ->and(array_keys($script->network))->each->toBeIn(ReelScriptBuilder::NETWORK_KPIS);
});

it('reel: a group still waiting for approval has no reel', function () {
    $proposal = Proposal::query()->where('status', ProposalStatus::Submitted->value)->firstOrFail();

    expect(app(ReelScriptBuilder::class)->forGroup($proposal->group))->toBeNull();
});
