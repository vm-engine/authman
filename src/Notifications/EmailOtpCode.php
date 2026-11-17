<?php

declare(strict_types=1);

namespace VmEngine\Authman\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent synchronously on purpose: a login waits for this code.
 */
final class EmailOtpCode extends Notification
{
    public function __construct(public readonly string $code, public readonly int $minutes) {}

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
            ->subject(__('authman::authman.otp_mail_subject'))
            ->line(__('authman::authman.otp_mail_line', ['code' => $this->code]))
            ->line(__('authman::authman.otp_mail_expiry', ['minutes' => $this->minutes]));
    }
}
