<?php

namespace App\Notifications\Channels;

use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;

/**
 * Slot for SMS notifications. Off until SMS_DRIVER is set in .env.
 *
 * Drivers:
 *   null  off (default)
 *   log   writes the message to the Laravel log, for testing
 *
 * To add a provider (Termii, BulkSMS Nigeria, ...): add a case below that
 * calls its API with config('services.sms.key'), then set SMS_DRIVER.
 */
class SmsChannel
{
    public static function enabled(): bool
    {
        return filled(config('services.sms.driver'));
    }

    public function send(object $notifiable, Notification $notification): void
    {
        $phone = $notifiable->routeNotificationFor(static::class, $notification);

        if (! static::enabled() || blank($phone) || ! method_exists($notification, 'toSms')) {
            return;
        }

        $message = $notification->toSms($notifiable);

        match (config('services.sms.driver')) {
            'log' => Log::info('SMS to '.$phone.': '.$message),
            default => Log::warning('SMS driver "'.config('services.sms.driver').'" is not implemented; message not sent.'),
        };
    }
}
