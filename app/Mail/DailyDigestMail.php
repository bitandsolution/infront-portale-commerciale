<?php

namespace App\Mail;

use App\Enums\NotificationType;
use Illuminate\Mail\Mailables\Content;

/**
 * Daily digest of the proposals to admins and managers (D-541…D-543; RN-01), written by
 * App\Domain\Notifications\Services\DailyDigest from lang/it/mail.php: one table per section with
 * number, client, agent, a note and the link to the detail of each group. Never an amount (D-478).
 */
final class DailyDigestMail extends PortalMail
{
    /**
     * @param  list<array{title: string, rows: list<array{number: string, client: string, agent: string, note: string, url: string}>, more: string|null}>  $sections
     */
    public function __construct(
        public readonly string $subjectLine,
        public readonly string $greeting,
        public readonly string $intro,
        public readonly array $sections,
        public readonly string $action,
        public readonly string $url,
        public readonly string $note,
    ) {}

    public function notificationType(): NotificationType
    {
        return NotificationType::DailyDigest;
    }

    public function subjectText(): string
    {
        return $this->subjectLine;
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.daily-digest',
            with: [
                'greeting' => $this->greeting,
                'intro' => $this->intro,
                'sections' => $this->sections,
                'action' => $this->action,
                'url' => $this->url,
                'note' => $this->note,
                'columns' => [
                    __('mail.digest.columns.number'),
                    __('mail.digest.columns.client'),
                    __('mail.digest.columns.agent'),
                    __('mail.digest.columns.note'),
                ],
            ],
        );
    }
}
