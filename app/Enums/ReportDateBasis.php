<?php

namespace App\Enums;

/**
 * Date the period filter of the reports applies to (M10 RB-R1, D-522): the creation of the proposal
 * or its approval. Address value: "creazione" or "approvazione".
 */
enum ReportDateBasis: string
{
    case Created = 'creazione';
    case Approved = 'approvazione';

    /**
     * Italian label (lang/it/ui.php).
     */
    public function label(): string
    {
        $label = __('ui.reports.filters.basis_'.$this->name);

        return is_string($label) ? $label : $this->value;
    }
}
