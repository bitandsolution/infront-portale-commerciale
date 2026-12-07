<?php

namespace App\Enums;

/**
 * Status of a proposal (M07 §4; D-095, D-376), stored in proposals.status (C8).
 *
 * - draft: built by the agent in the configurator, editable and deletable (M07 RB-08);
 * - submitted: waiting for approval (F5);
 * - approved: approved, with frozen versions and commitments (F5);
 * - rejected: rejected, the agent corrects and resubmits it (D-099, F5);
 * - cancelled: approved and then cancelled by the admin, commitments released (D-095, F5);
 * - not_chosen: approved variant of a group that the client did not choose, commitments released
 *   (D-396, D-410; DM-03b).
 *
 * No "historical": nothing is migrated (D-227, D-376).
 */
enum ProposalStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';
    case NotChosen = 'not_chosen';

    /**
     * Italian label (lang/it/proposals.php).
     */
    public function label(): string
    {
        $label = __('proposals.statuses.'.$this->value);

        return is_string($label) ? $label : $this->value;
    }

    /**
     * Status of a group of variants (D-396, D-473): the common status when the variants agree;
     * otherwise a cancelled variant makes the group cancelled, then approved (the others not chosen),
     * then rejected, else draft. Used by the pages of the proposals and by the reports (F8).
     *
     * @param  iterable<self>  $statuses
     */
    public static function ofGroup(iterable $statuses): self
    {
        $unique = [];

        foreach ($statuses as $status) {
            $unique[$status->value] = $status;
        }

        if (count($unique) === 1) {
            return array_values($unique)[0];
        }

        return match (true) {
            isset($unique[self::Cancelled->value]) => self::Cancelled,
            isset($unique[self::Approved->value]) => self::Approved,
            isset($unique[self::Rejected->value]) => self::Rejected,
            default => self::Draft,
        };
    }
}
