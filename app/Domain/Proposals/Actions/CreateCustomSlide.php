<?php

namespace App\Domain\Proposals\Actions;

use App\Domain\Audit\Data\AuditSubject;
use App\Domain\Audit\Services\AuditLog;
use App\Domain\Content\Services\CustomSlideContent;
use App\Domain\Proposals\Data\CustomSlideAuditValues;
use App\Domain\Proposals\Exceptions\ProposalsActionNotAllowed;
use App\Domain\Proposals\Services\GroupDocumentLock;
use App\Enums\AuditAction;
use App\Enums\CustomBlockType;
use App\Enums\CustomSlideLayout;
use App\Models\ProposalCustomSlide;
use App\Models\ProposalGroup;
use App\Models\SlideSection;
use App\Models\User;
use App\Support\Text;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * "Aggiungi slide personalizzata" in the step "Documento" or in the detail of the group (D-399;
 * DM-07): a new slide composed with blocks, at most three per group, ready to fill: "Slide
 * personalizzata N", one column, at the end of the section Brand exposure, right before the recap
 * (D-429), with an empty title and an empty text. Same permissions as the choice of the slides
 * (F10-02, D-534: fromSpecialRequest() makes it already filled with the special request of the agent)
 * (GroupDocumentLock); audit proposal.custom_slide_created on the first variant.
 */
final class CreateCustomSlide
{
    public function __construct(
        private readonly GroupDocumentLock $lock,
        private readonly AuditLog $audit,
    ) {}

    public function handle(ProposalGroup $group, User $actor): ProposalCustomSlide
    {
        return $this->create($group, $actor, null);
    }

    /**
     * "Crea una slide personalizzata dal testo" (F10-02, D-534): title "Richiesta speciale", an empty
     * title block for the client-facing title and the text of the agent in text blocks of at most
     * CustomSlideContent::MAX_TEXT_LENGTH characters, cut at the end of a line or a word.
     */
    public function fromSpecialRequest(ProposalGroup $group, User $actor): ProposalCustomSlide
    {
        return $this->create($group, $actor, function (ProposalGroup $locked): array {
            $text = trim((string) $locked->special_request);

            if (! $locked->has_special_request || $text === '') {
                throw ProposalsActionNotAllowed::noSpecialRequest();
            }

            $blocks = [CustomSlideContent::emptyBlock(CustomBlockType::Title, Str::lower(Str::random(8)))];

            foreach (self::chunks($text, CustomSlideContent::MAX_TEXT_LENGTH) as $chunk) {
                if (count($blocks) === CustomSlideContent::MAX_BLOCKS) {
                    break;
                }

                $blocks[] = CustomSlideContent::normalize([['key' => Str::lower(Str::random(8)), 'type' => CustomBlockType::Text->value, 'text' => $chunk]])[0];
            }

            return ['title' => Text::get('proposals.custom_slides.special_request_title'), 'blocks' => $blocks];
        });
    }

    /**
     * The text in pieces of at most $limit characters, cut after the last line break or space.
     *
     * @return list<string>
     */
    public static function chunks(string $text, int $limit): array
    {
        $chunks = [];
        $text = str_replace(["\r\n", "\r"], "\n", trim($text));

        while ($text !== '') {
            if (mb_strlen($text) <= $limit) {
                $chunks[] = $text;

                break;
            }

            $piece = mb_substr($text, 0, $limit);
            $cut = max((int) mb_strrpos($piece, "\n"), (int) mb_strrpos($piece, ' '));
            $cut = $cut > $limit / 2 ? $cut : $limit;
            $chunks[] = trim(mb_substr($text, 0, $cut));
            $text = trim(mb_substr($text, $cut));
        }

        return $chunks;
    }

    /**
     * @param  (callable(ProposalGroup): array{title: string, blocks: list<array<string, mixed>>})|null  $content
     */
    private function create(ProposalGroup $group, User $actor, ?callable $content): ProposalCustomSlide
    {
        return DB::transaction(function () use ($group, $actor, $content): ProposalCustomSlide {
            [$locked, $first] = $this->lock->lock($group, $actor);
            $filled = $content !== null ? $content($locked) : null;

            if ($locked->customSlides()->count() >= ProposalCustomSlide::MAX_PER_GROUP) {
                throw ProposalsActionNotAllowed::tooManyCustomSlides(ProposalCustomSlide::MAX_PER_GROUP);
            }

            $order = ((int) $locked->customSlides()->max('sort_order')) + 1;
            $slide = ProposalCustomSlide::query()->create([
                'proposal_group_id' => $locked->id,
                'sort_order' => $order,
                'title' => $filled['title'] ?? Text::get('proposals.custom_slides.default_title', ['number' => (string) $order]),
                'layout' => CustomSlideLayout::OneColumn,
                'slide_section_id' => SlideSection::query()->where('code', SlideSection::BRAND_EXPOSURE)->value('id'),
                'blocks' => $filled['blocks'] ?? [
                    CustomSlideContent::emptyBlock(CustomBlockType::Title, Str::lower(Str::random(8))),
                    CustomSlideContent::emptyBlock(CustomBlockType::Text, Str::lower(Str::random(8))),
                ],
            ]);

            $this->audit->record(
                AuditAction::ProposalCustomSlideCreated,
                $actor,
                AuditSubject::proposal($first),
                [],
                ['proposal_group_id' => $locked->id, ...CustomSlideAuditValues::of($slide)],
            );

            return $slide;
        });
    }
}
