<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Mail\LockPingMail;
use App\Mail\NotificationMail;
use App\Models\Folio;
use App\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Zero-database unit tests verifying the shared table-based, inline-styled
 * email layout (6-digit #RRGGBB hex colours) and Laravel 13 Envelope/Content Mailables.
 */
class EmailLayoutAndMailablesTest extends TestCase
{
    protected bool $seedMowsEnvironment = false;

    #[Test]
    public function notification_mailable_uses_envelope_content_and_renders_email_safe_table_layout(): void
    {
        $mailable = new NotificationMail(
            '[Test] Diagnostic Notice',
            'emails.notification',
            [
                'title' => 'Diagnostic Notice',
                'body' => 'All outbound mail checks passed.',
                'actionUrl' => 'https://example.test/dashboard',
                'actionText' => 'Open Dashboard',
            ]
        );

        $this->assertSame('[Test] Diagnostic Notice', $mailable->envelope()->subject);
        $this->assertSame('emails.notification', $mailable->content()->view);

        $html = $mailable->render();

        $this->assertStringContainsString('role="presentation"', $html);
        $this->assertStringContainsString('Diagnostic Notice', $html);
        $this->assertStringContainsString('All outbound mail checks passed.', $html);
        $this->assertStringContainsString('https://example.test/dashboard', $html);
        $this->assertStringNotContainsString('bg-panel-body', $html);
        $this->assertStringNotContainsString('var(--theme-', $html);
        $this->assertDoesNotMatchRegularExpression('/#[0-9a-fA-F]{8}\b/', $html);
    }

    #[Test]
    public function lock_ping_mailable_renders_email_safe_metadata_table(): void
    {
        $folio = new Folio([
            'scene_location' => 'Main Bridge',
        ]);
        $folio->id = 42;

        $requester = new User([
            'name' => 'Commander Vance',
        ]);

        $mailable = new LockPingMail($folio, $requester);

        $this->assertSame('emails.folio_lock_ping', $mailable->content()->view);

        $html = $mailable->render();

        $this->assertStringContainsString('role="presentation"', $html);
        $this->assertStringContainsString('Commander Vance', $html);
        $this->assertStringContainsString('Main Bridge', $html);
        $this->assertStringNotContainsString('bg-panel-body', $html);
        $this->assertDoesNotMatchRegularExpression('/#[0-9a-fA-F]{8}\b/', $html);
    }

    #[Test]
    public function folio_published_view_renders_through_shared_email_safe_layout(): void
    {
        $folio = (object) [
            'id' => 99,
            'scene_location' => 'Engineering Deck',
            'ic_day' => 4,
            'ic_time' => '1430',
            'content_tier_l' => 1,
            'content_tier_s' => 0,
            'content_tier_v' => 2,
            'folio_text' => '<p>Warp core diagnostics completed cleanly.</p>',
            'activePersona' => (object) ['persona_name' => 'Lt. Toral'],
            'volume' => (object) ['volume_title' => 'Episode One'],
        ];

        $html = view('emails.folio_published', ['folio' => $folio])->render();

        $this->assertStringContainsString('role="presentation"', $html);
        $this->assertStringContainsString('Episode One', $html);
        $this->assertStringContainsString('Lt. Toral', $html);
        $this->assertStringContainsString('Engineering Deck', $html);
        $this->assertStringContainsString('Warp core diagnostics completed cleanly.', $html);
        $this->assertStringNotContainsString('bg-panel-body', $html);
        $this->assertDoesNotMatchRegularExpression('/#[0-9a-fA-F]{8}\b/', $html);
    }
}
