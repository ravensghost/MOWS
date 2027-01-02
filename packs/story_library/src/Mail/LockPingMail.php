<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\Configuration;
use App\Models\Folio;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Shared edit-lock ping email dispatched for any model using HasEditLock
 * (such as Folio or EncyclopediaCodex).
 */
class LockPingMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public Model $lockable;

    public ?Folio $folio;

    public User $requester;

    public function __construct(Model $lockable, User $requester)
    {
        $this->lockable = $lockable;
        $this->folio = $lockable instanceof Folio ? $lockable : null;
        $this->requester = $requester;
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        $prefix = (string) (Configuration::where('configuration_token', 'email_subject_prefix')
            ->value('configuration_payload') ?? '[MOWS Engine]');

        $label = $this->resolveResourceLabel();

        return new Envelope(
            subject: trim($prefix.' Edit Lock Ping: '.$label),
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        $label = $this->resolveResourceLabel();
        $resourceType = method_exists($this->lockable, 'editLockResourceType')
            ? $this->lockable->editLockResourceType()
            : class_basename($this->lockable);

        return new Content(
            view: 'emails.folio_lock_ping',
            with: [
                'lockable' => $this->lockable,
                'folio' => $this->folio,
                'requester' => $this->requester,
                'resourceLabel' => $label,
                'resourceType' => $resourceType,
                'chapter' => $this->folio,
                'sender' => $this->requester,
            ],
        );
    }

    /**
     * Resolve a human-readable display label for the locked record.
     */
    private function resolveResourceLabel(): string
    {
        return method_exists($this->lockable, 'editLockDisplayLabel')
            ? $this->lockable->editLockDisplayLabel()
            : class_basename($this->lockable).' #'.$this->lockable->getKey();
    }
}
