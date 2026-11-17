<?php

declare(strict_types=1);

namespace VmEngine\Authman\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class EmailChangeVerification extends Notification
{
    public function __construct(public readonly string $url) {}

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
            ->subject(__('authman::authman.email_change_mail_subject'))
            ->line(__('authman::authman.email_change_mail_line'))
            ->action(__('authman::authman.email_change_mail_action'), $this->url)
            ->line(__('authman::authman.email_change_mail_ignore'));
    }
}
