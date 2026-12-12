<?php

namespace App\Domain\Reels\Services;

use App\Domain\Content\Services\ClubKpis;
use App\Domain\Reels\Data\ReelClub;
use App\Domain\Reels\Data\ReelScript;
use App\Enums\ProposalStatus;
use App\Models\Proposal;
use App\Models\ProposalGroup;
use App\Models\ProposalVersion;
use App\Models\ProposalVersionClub;
use App\Models\StoredFile;
use Illuminate\Support\Facades\Storage;

/**
 * Script of the reel of an approved group (prototype): the variant chosen by the client, or the
 * first approved one, with the data frozen on its current version (D-198) and the network sums of
 * the KPI of its clubs in the season of the group (same service as the documents, D-501).
 */
final class ReelScriptBuilder
{
    public const NETWORK_KPIS = ['FANBASE_ITALY', 'HOME_AUDIENCE', 'ANNUAL_ATTENDANCE'];

    public function __construct(private readonly ClubKpis $kpis) {}

    /** The approved variant the reel shows, null when the group has none. */
    public function variant(ProposalGroup $group): ?Proposal
    {
        return $group->proposals()->get()
            ->first(fn (Proposal $proposal): bool => $proposal->status === ProposalStatus::Approved);
    }

    public function forGroup(ProposalGroup $group): ?ReelScript
    {
        $proposal = $this->variant($group);
        $version = $proposal?->currentVersion;

        if ($proposal === null || ! $version instanceof ProposalVersion || $group->season === null) {
            return null;
        }

        $rows = $version->clubs()->with(['club.homeStadium', 'partnershipTier', 'ledFormat', 'seats.variant'])->get();
        $clubs = [];

        foreach ($rows as $row) {
            $clubs[] = $this->club($row);
        }

        $set = $this->kpis->of($group->season, array_fill_keys($rows->pluck('club_id')->all(), null));
        $network = [];

        foreach ($set->network() as $code => $sum) {
            if (in_array($code, self::NETWORK_KPIS, true) && $sum->sum > 0) {
                $network[$code] = $sum->sum;
            }
        }

        return new ReelScript(
            groupId: $group->id,
            versionId: $version->id,
            number: (int) $proposal->number,
            letter: $group->proposals()->count() > 1 ? $proposal->variant_letter : null,
            clientName: (string) $version->client_name,
            clientLogoPath: $this->filePath($version->client_logo_file_id),
            seasonName: $group->season->name,
            clubs: $clubs,
            network: $network,
            months: (int) $version->campaign_months,
            matches: (int) $version->total_matches,
            spots: (int) $version->total_spots,
            topMatches: $version->top_matches,
            finalTotal: (string) ($version->final_total ?? $version->list_total),
        );
    }

    private function club(ProposalVersionClub $row): ReelClub
    {
        $seats = [];

        foreach ($row->seats as $seat) {
            if ($seat->seats > 0) {
                $seats[] = ['name' => $seat->variant->name, 'seats' => $seat->seats];
            }
        }

        $color = (string) $row->club->primary_color;

        return new ReelClub(
            name: $row->club->name,
            shortName: $row->club->short_name,
            stadium: $row->club->homeStadium?->name,
            logoPath: $this->filePath($row->club->logo_file_id),
            color: preg_match('/^#[0-9A-F]{6}$/i', $color) === 1 ? strtoupper($color) : '#CC0033',
            tier: $row->partnershipTier?->name,
            formatCode: $row->ledFormat?->code,
            formatName: $row->ledFormat?->name,
            ledSeconds: (int) $row->led_seconds_per_match,
            matches: (int) $row->home_matches,
            seats: $seats,
        );
    }

    private function filePath(?int $fileId): ?string
    {
        $file = $fileId === null ? null : StoredFile::query()->find($fileId);

        if ($file === null) {
            return null;
        }

        $path = Storage::disk(StoredFile::DISK)->path($file->path);

        return is_file($path) ? $path : null;
    }
}
