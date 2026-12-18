<?php

namespace App\Notifications;

use App\Models\Consignment;
use App\Notifications\Channels\SmsChannel;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a consignee their cargo reached a new stage. Sent straight away
 * (not queued): production has no queue worker.
 */
class ConsignmentUpdate extends Notification
{
    public function __construct(
        public Consignment $consignment,
        public string $headline,
        public ?string $note = null,
    ) {
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        $routes = $notifiable instanceof AnonymousNotifiable ? $notifiable->routes : [];
        $channels = [];

        if (filled($routes['mail'] ?? null)) {
            $channels[] = 'mail';
        }

        if (SmsChannel::enabled() && filled($routes[SmsChannel::class] ?? null)) {
            $channels[] = SmsChannel::class;
        }

        return $channels;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $shipment = $this->consignment->shipment;

        $message = (new MailMessage)
            ->subject("{$this->headline}: {$this->consignment->house_bl_number}")
            ->greeting("Hello {$this->consignment->consignee_name},")
            ->line("Update on your cargo, house bill of lading **{$this->consignment->house_bl_number}**:")
            ->line("**{$this->headline}**");

        if ($this->note) {
            $message->line($this->note);
        }

        if ($shipment?->rotation_number) {
            $message->line("Rotation number: {$shipment->rotation_number}");
        }

        return $message
            ->action('Track your cargo', route('tracking.index'))
            ->line("Enter your bill of lading number {$this->consignment->house_bl_number} on the tracking page for the full timeline.");
    }

    public function toSms(object $notifiable): string
    {
        return "APMDC: {$this->headline} for BL {$this->consignment->house_bl_number}. Track at "
            .route('tracking.index');
    }
}
