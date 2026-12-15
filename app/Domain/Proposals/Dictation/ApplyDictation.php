<?php

namespace App\Domain\Proposals\Dictation;

use App\Domain\Proposals\Actions\CreateDraft;
use App\Domain\Proposals\Actions\SaveDraft;
use App\Domain\Proposals\Data\DraftData;
use App\Domain\Proposals\Data\SpecialRequestData;
use App\Domain\Proposals\Exceptions\ProposalsActionNotAllowed;
use App\Models\Client;
use App\Models\Proposal;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * "Crea la bozza" from a dictation (D-531): the draft is born with CreateDraft and filled
 * with SaveDraft, so ownership, period, sellable options, residuals and audit are the ones of the
 * configurator. When SaveDraft refuses the clubs, the draft stays with client and period and the
 * agent goes on from the club step.
 */
final class ApplyDictation
{
    public function __construct(
        private readonly CreateDraft $createDraft,
        private readonly SaveDraft $saveDraft,
    ) {}

    /**
     * @return array{proposal: Proposal, clubsSaved: bool}
     */
    public function handle(User $agent, DictationResult $result, ?SpecialRequestData $specialRequest = null): array
    {
        $client = $result->clientId !== null ? Client::query()->find($result->clientId) : null;

        if ($client === null) {
            throw ProposalsActionNotAllowed::clientNotSelectable();
        }

        $proposal = $this->createDraft->handle($agent, $client);
        $data = $result->draftData($specialRequest);

        try {
            $this->saveDraft->handle($proposal, $data, $proposal->refresh()->lock_version, $agent);
            $clubsSaved = true;
        } catch (ValidationException|ProposalsActionNotAllowed) {
            $this->saveDraft->handle($proposal->refresh(), new DraftData(
                clientId: $data->clientId,
                seasonId: $data->seasonId,
                startsOn: $data->startsOn,
                endsOn: $data->endsOn,
                specialRequest: $specialRequest,
            ), $proposal->lock_version, $agent);
            $clubsSaved = false;
        }

        return ['proposal' => $proposal->refresh(), 'clubsSaved' => $clubsSaved];
    }
}
