<?php

namespace App\Domain\Content\Services;

use App\Enums\SlideConditionType;
use App\Models\Slide;

/**
 * Which slides cover a partnership tier or a LED format (M08 F-09, §10; D-489, D-506; F6-04): a slide
 * covers a tier or a format when it has the explicit condition on it ("Livello" or "Format LED" with
 * that code). "Partnership presente" and "LED presente" are not enough, and the other conditions of the
 * slide do not count. The only implementation, used by the completeness check of the library
 * (ContentCompleteness) and by the composition of a group (DocumentComposer).
 */
final class SlideCoverage
{
    /**
     * The codes not covered by any of the slides, in the order given.
     *
     * @param  iterable<Slide>  $slides  with their conditions loaded
     * @param  SlideConditionType::PartnershipTier|SlideConditionType::LedFormat  $type
     * @param  list<string>  $codes
     * @return list<string>
     */
    public static function uncovered(iterable $slides, SlideConditionType $type, array $codes): array
    {
        $covered = [];

        foreach ($slides as $slide) {
            foreach ($slide->conditionValues()[$type->value] ?? [] as $code) {
                $covered[$code] = true;
            }
        }

        return array_values(array_unique(array_filter($codes, fn (string $code): bool => ! isset($covered[$code]))));
    }
}
