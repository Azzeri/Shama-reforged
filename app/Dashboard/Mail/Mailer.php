<?php

declare(strict_types=1);

namespace App\Dashboard\Mail;

use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

/**
 * Sends the module's e-mails (the daily deal report) with the app's own mail
 * setup. The recipient comes from DASHBOARD_MAIL_TO; without it nothing is sent.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class Mailer
{
    /**
     * Constructor
     */
    public function __construct(private ?string $to) {}

    public function configured(): bool
    {
        return $this->to !== null && $this->to !== '';
    }

    public function send(string $subject, string $html, string $text, ?string $to = null): void
    {
        if (! $this->configured()) {
            throw new RuntimeException('Brak adresu do raportu okazji (DASHBOARD_MAIL_TO w .env)');
        }
        $recipients = array_map('trim', explode(',', $to ?? (string) $this->to));

        Mail::send([], [], static function (Message $message) use ($recipients, $subject, $html, $text): void {
            $message->to($recipients)->subject($subject)->html($html)->text($text);
        });
    }
}
