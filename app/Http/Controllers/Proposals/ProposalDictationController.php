<?php

namespace App\Http\Controllers\Proposals;

use App\Domain\Proposals\Data\SpecialRequestData;
use App\Domain\Proposals\Dictation\ApplyDictation;
use App\Domain\Proposals\Dictation\DictationResult;
use App\Domain\Proposals\Dictation\InterpretDictation;
use App\Domain\Proposals\Services\ProposalPeriod;
use App\Http\Controllers\Controller;
use App\Models\Proposal;
use App\Models\User;
use App\Support\Text;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Dictation of a new proposal (D-531, only with AI_DICTATION=true: otherwise 404): "Interpreta"
 * shows what was understood on "Nuova proposta" (flash "dictation"), "Crea la bozza" creates the
 * draft from the last result kept in the session and opens the configurator at the configuration
 * step, to be checked by the agent.
 */
class ProposalDictationController extends Controller
{
    private const SESSION_KEY = 'dictation_pending';

    public function interpret(Request $request, InterpretDictation $interpret): RedirectResponse
    {
        Gate::authorize('create', Proposal::class);
        self::ensureEnabled();
        $validated = $request->validate([
            'text' => ['required', 'string', 'max:'.(int) config('dictation.max_length')],
        ], [], ['text' => Text::get('dictation.ui.field')]);

        $result = $interpret->handle($this->actor($request), trim((string) $validated['text']));
        $request->session()->put(self::SESSION_KEY, $result->toArray());

        return back()->with('dictation', self::present($result));
    }

    public function apply(Request $request, ApplyDictation $apply): RedirectResponse
    {
        Gate::authorize('create', Proposal::class);
        self::ensureEnabled();
        $stored = $request->session()->pull(self::SESSION_KEY);

        if (! is_array($stored)) {
            return back()->with('toast', Toast::error(Text::get('dictation.toasts.expired')));
        }

        // F10-02 (D-532): the special request written in the panel goes with the draft.
        $request->validate([
            'special_request' => ['sometimes', 'array'],
            'special_request.requested' => ['required_with:special_request', 'boolean'],
            'special_request.text' => ['nullable', 'string', 'max:'.SpecialRequestData::MAX_LENGTH],
        ], [], ['special_request.text' => Text::get('ui.proposals.special_request.field')]);
        $special = $request->boolean('special_request.requested') || trim($request->string('special_request.text')->toString()) !== ''
            ? new SpecialRequestData($request->boolean('special_request.requested'), trim($request->string('special_request.text')->toString()))
            : null;

        /** @var array<string, mixed> $stored */
        $result = DictationResult::fromArray($stored);
        ['proposal' => $proposal, 'clubsSaved' => $clubsSaved] = $apply->handle($this->actor($request), $result, $special);

        // F10-03 (D-535): a fixed box in the configurator instead of a toast that goes away.
        return redirect()
            ->route('proposals.edit', ['proposal' => $proposal, 'passo' => $clubsSaved && $result->clubs !== [] ? 4 : 3])
            ->with('proposal_dictated', [
                'title' => Text::get('dictation.saved.title', ['number' => (string) $proposal->number]),
                'help' => Text::get('dictation.saved.help'),
                'mineLabel' => Text::get('dictation.saved.mine'),
                'mineUrl' => route('pages.proposals_mine'),
                'warning' => $clubsSaved ? null : Text::get('dictation.saved.clubs_not_saved'),
            ]);
    }

    /**
     * What the panel shows.
     *
     * @return array<string, mixed>
     */
    private static function present(DictationResult $result): array
    {
        return [
            'text' => $result->text,
            'source' => Text::get('dictation.sources.'.$result->source),
            'isAi' => $result->source === 'claude',
            'client' => $result->clientName,
            'season' => $result->seasonLabel,
            'period' => $result->startsOn !== null && $result->endsOn !== null
                ? Text::get('dictation.lines.period', [
                    'from' => ProposalPeriod::italian($result->startsOn),
                    'to' => ProposalPeriod::italian($result->endsOn),
                ])
                : null,
            'clubs' => array_map(fn (array $club): array => ['name' => $club['name'], 'lines' => $club['lines']], $result->clubs),
            'notes' => $result->notes,
            'canCreate' => $result->canCreate(),
        ];
    }

    /** Without AI_DICTATION=true the dictation does not exist (D-531). */
    private static function ensureEnabled(): void
    {
        abort_unless(config('dictation.enabled') === true, 404);
    }

    private function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
