<?php

namespace App\Notifications;

use App\Models\Modules\Subscription\Models\SubscriptionInvoice;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SubscriptionInvoiceDueSoon extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public SubscriptionInvoice $invoice)
    {
        $this->afterCommit();
    }

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Pengingat invoice {$this->invoice->invoice_number}")
            ->greeting("Halo {$notifiable->name},")
            ->line("Invoice langganan {$this->invoice->invoice_number} akan jatuh tempo pada {$this->invoice->due_at?->format('d M Y')}.")
            ->line('Total yang perlu dibayar: Rp '.number_format($this->invoice->amount_idr, 0, ',', '.').'.')
            ->action('Lihat tagihan', route('tenant.billing.show', ['tenant' => $this->invoice->tenant->slug]))
            ->line('Jika invoice sudah dibayar, abaikan pengingat ini.');
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            //
        ];
    }
}
