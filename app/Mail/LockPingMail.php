<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\Configuration;
use App\Models\Folio;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Mail\Mailable;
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

    public function build(): self
    {
        $prefix = (string) (Configuration::where('configuration_token', 'email_subject_prefix')
            ->value('configuration_payload') ?? '[MOWS Engine]');

        $label = method_exists($this->lockable, 'editLockDisplayLabel')
            ? $this->lockable->editLockDisplayLabel()
            : class_basename($this->lockable) . ' #' . $this->lockable->getKey();

        $resourceType = method_exists($this->lockable, 'editLockResourceType')
            ? $this->lockable->editLockResourceType()
            : class_basename($this->lockable);

        $subject = trim($prefix . ' Edit Lock Ping: ' . $label);

        return $this->subject($subject)
            ->view('emails.folio_lock_ping')
            ->with([
                'lockable'      => $this->lockable,
                'folio'         => $this->folio,
                'requester'     => $this->requester,
                'resourceLabel' => $label,
                'resourceType'  => $resourceType,
                'chapter'       => $this->folio,
                'sender'        => $this->requester,
            ]);
    }
}