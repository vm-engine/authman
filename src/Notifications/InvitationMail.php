<?php

declare(strict_types=1);

namespace VmEngine\Authman\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class InvitationMail extends Notification
{
    public function __construct(public readonly string $url, public readonly int $hours) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('authman::authman.invitation_mail_subject', ['app' => (string) config('app.name')]))
            ->line(__('authman::authman.invitation_mail_line'))
            ->action(__('authman::authman.invitation_mail_action'), $this->url)
            ->line(__('authman::authman.invitation_mail_expiry', ['hours' => $this->hours]));
    }
}
