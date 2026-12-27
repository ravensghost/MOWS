<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\Configuration;
use App\Services\MultiChannelNotificationService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Unit tests verifying Demo Mode suppresses outbound Email, Discord, and PBEM
 * dispatches cleanly with zero Core edits required by Track 3 demo_sandbox.
 */
class DemoModeOutboundInterceptionTest extends TestCase
{
    use DatabaseTransactions;

    #[Test]
    public function demo_mode_suppresses_outbound_email_discord_and_pbem_dispatches(): void
    {
        config(['app.demo_mode' => true]);
        Mail::fake();
        Http::fake();

        Configuration::updateOrCreate(['configuration_token' => 'notifications_email_enabled'], ['configuration_payload' => '1']);
        Configuration::updateOrCreate(['configuration_token' => 'notifications_discord_enabled'], ['configuration_payload' => '1']);
        Configuration::updateOrCreate(['configuration_token' => 'notifications_pbem_group_enabled'], ['configuration_payload' => '1']);
        Configuration::updateOrCreate(['configuration_token' => 'discord_webhook_alerts'], ['configuration_payload' => 'https://discord.com/api/webhooks/1/demo']);
        Configuration::updateOrCreate(['configuration_token' => 'pbem_mailing_list_address'], ['configuration_payload' => 'list@example.test']);

        $this->assertTrue(MultiChannelNotificationService::isDemoMode());
        $this->assertFalse(MultiChannelNotificationService::sendEmail('member@example.test', 'Demo Test'));
        $this->assertFalse(MultiChannelNotificationService::sendDiscord('alerts', 'Demo Alert'));
        $this->assertFalse(MultiChannelNotificationService::sendPbemDispatch('Demo Subject', '<p>Body</p>'));

        Mail::assertNothingSent();
        Http::assertNothingSent();
    }
}
