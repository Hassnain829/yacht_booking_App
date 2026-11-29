<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To the business: the nightly payments check found something a person should look at (PLAN 5.5). */
class ReconcileProblems extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array{mismatched_bookings: list<string>, failed_webhooks: int, errors: list<string>}  $report
     */
    public function __construct(public array $report) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject('Payments check: something needs a look')
            ->line('Tonight\'s check of payments and refunds against Stripe found:');
        if ($this->report['mismatched_bookings'] !== []) {
            $mail->line('Bookings whose refunded total doesn\'t match their refunds: '.implode(', ', array_slice($this->report['mismatched_bookings'], 0, 20)).'.');
        }
        if ($this->report['failed_webhooks'] > 0) {
            $mail->line("Stripe webhook events that failed and weren't handled after an hour: {$this->report['failed_webhooks']}. Check the log and Stripe's webhook page.");
        }
        foreach (array_slice($this->report['errors'], 0, 10) as $error) {
            $mail->line('Error: '.$error);
        }

        return $mail->action('Open Payments', route('admin.payments.index'));
    }
}
