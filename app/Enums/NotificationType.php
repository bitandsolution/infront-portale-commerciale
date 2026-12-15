<?php

namespace App\Enums;

/**
 * Kind of e-mail sent by the portal (M01 §7; D-209), stored in notification_logs.type (C8).
 *
 * Stable names: the register of the e-mails is filtered on them.
 */
enum NotificationType: string
{
    // Access links (D-277…D-280; PR-08 self-service reset)
    case Activation = 'activation';
    case TwoFactorReset = 'two_factor_reset';
    case PasswordReset = 'password_reset';
    case PasswordForgotten = 'password_forgotten';

    // Lock after 5 failed attempts (M01 §7, D-274): to the user and to the admins
    case LoginLocked = 'login_locked';
    case LoginLockedAdmin = 'login_locked_admin';

    // Operations alerts to the admins (progettazione-tecnica §5.2.7; D-298; PR-09)
    case JobFailed = 'job_failed';
    case QueueStalled = 'queue_stalled';

    // Proposals (M01 §7, M07 F-08; D-105, D-221, D-474…D-478; F5-06)
    case ProposalSubmitted = 'proposal_submitted';
    case ProposalApproved = 'proposal_approved';
    case ProposalRejected = 'proposal_rejected';
    case ProposalNewVersion = 'proposal_new_version';
    case ProposalCancelled = 'proposal_cancelled';
    case ProposalDocumentReady = 'proposal_document_ready';
    case ProposalDocumentFailed = 'proposal_document_failed';

    // Daily digest of the proposals to admins and managers (D-541…D-543; RN-01)
    case DailyDigest = 'daily_digest';

    public static function forAccessLink(AccessLinkType $type): self
    {
        return match ($type) {
            AccessLinkType::Activation => self::Activation,
            AccessLinkType::TwoFactorReset => self::TwoFactorReset,
            AccessLinkType::PasswordReset => self::PasswordReset,
            AccessLinkType::PasswordForgotten => self::PasswordForgotten,
        };
    }

    /**
     * Italian label (lang/it/mail.php).
     */
    public function label(): string
    {
        $label = __('mail.types.'.$this->value);

        return is_string($label) ? $label : $this->value;
    }
}
