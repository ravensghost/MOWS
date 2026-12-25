<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * Generic notification Mailable dispatched by MultiChannelNotificationService
 * with a dynamic subject, Blade view, and template payload.
 */
class MowsNotificationMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    /**
     * @param  array<string, mixed>  $viewData
     */
    public function __construct(
        public string $customSubject,
        public string $viewName,
        array $viewData = []
    ) {
        $this->viewData = $viewData;
    }

    /**
     * Build the message with the configured subject, view, and payload.
     */
    public function build(): self
    {
        return $this->subject($this->customSubject)
            ->view($this->viewName)
            ->with($this->viewData);
    }
}
