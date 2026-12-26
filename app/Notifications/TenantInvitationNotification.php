<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TenantInvitationNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly string $tenantName,
        public readonly string $roleName,
        public readonly ?string $branchName,
        public readonly string $acceptUrl,
        public readonly string $expiresAt,
    ) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $scopeLine = $this->branchName === null
            ? "Role: {$this->roleName}"
            : "Role: {$this->roleName} · Cabang: {$this->branchName}";

        return (new MailMessage)
            ->subject("Undangan bergabung ke {$this->tenantName}")
            ->greeting('Halo,')
            ->line("Anda diundang untuk bergabung ke workspace {$this->tenantName} di RyuPOS.")
            ->line($scopeLine)
            ->action('Terima undangan', $this->acceptUrl)
            ->line("Undangan ini berlaku hingga {$this->expiresAt}.")
            ->line('Jika Anda tidak mengharapkan undangan ini, abaikan email ini.');
    }
}
