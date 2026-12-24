<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Configuration;
use App\Models\User;
use App\Models\UserAttribute;
use App\Services\AuditLogService;
use App\Services\EmergencyAccessService;
use App\Services\MultiChannelNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Handles password reset link requests and optional Discord-assisted staff
 * password recovery requests, returning generic responses to prevent account
 * enumeration.
 */
class PasswordResetLinkController extends Controller
{
    /**
     * Handle an incoming password reset link request.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $request->validate([
            'email' => ['required', 'email'],
        ]);

        // Dispatch the reset email when a matching account exists without
        // revealing account existence in the HTTP response.
        Password::sendResetLink($request->only('email'));

        $genericMessage = lexicon(
            'msg_auth_ResetLinkGenericSuccess',
            'If an account exists for that email address, a password reset link has been sent.'
        );

        if ($request->expectsJson() || $request->ajax()) {
            return $this->jsonSuccess($genericMessage);
        }

        return back()->with('status', $genericMessage);
    }

    /**
     * Handle a rate-limited Discord-assisted password recovery request by pinging
     * staff holding `manage_users` with their verified Discord IDs.
     */
    public function requestDiscordRecovery(
        Request $request,
        AuditLogService $auditLogService,
        EmergencyAccessService $emergencyAccessService
    ): RedirectResponse|JsonResponse {
        if ($emergencyAccessService->isDemoMode()) {
            $disabledMsg = lexicon(
                'msg_auth_DiscordRecoveryDisabled',
                'Discord-assisted password recovery is currently disabled.'
            );

            return ($request->expectsJson() || $request->ajax())
                ? $this->jsonError($disabledMsg, 403)
                : back()->with('error', $disabledMsg);
        }

        $isEnabledRaw = Configuration::where('configuration_token', 'discord_password_recovery_enabled')
            ->value('configuration_payload');
        $isEnabled = in_array(strtolower(trim((string) $isEnabledRaw)), ['1', 'true', 'yes', 'enabled', 'on'], true);

        if (! $isEnabled) {
            $disabledMsg = lexicon(
                'msg_auth_DiscordRecoveryDisabled',
                'Discord-assisted password recovery is currently disabled.'
            );

            return ($request->expectsJson() || $request->ajax())
                ? $this->jsonError($disabledMsg, 403)
                : back()->with('error', $disabledMsg);
        }

        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'discord_handle' => ['nullable', 'string', 'max:100'],
        ]);

        $email = strtolower(trim((string) $validated['email']));
        $discordHandle = trim((string) ($validated['discord_handle'] ?? ''));

        $targetUser = User::whereRaw('LOWER(email) = ?', [$email])->first();

        if ($targetUser instanceof User) {
            $staffMentions = $this->resolveStaffDiscordMentions();
            $handleNote = $discordHandle !== '' ? " (Discord: **{$discordHandle}**)" : '';
            $usersUrl = url('/admin/users');

            $alertText = sprintf(
                '🔐 **Discord-Assisted Password Recovery Request:** %s — **%s** (`%s`)%s has requested manual password recovery. Verify their identity before issuing a Temporary Password or One-Time Reset Link in [User Management](%s).',
                $staffMentions,
                $targetUser->name,
                $targetUser->email,
                $handleNote,
                $usersUrl
            );

            try {
                MultiChannelNotificationService::sendDiscord('alerts', $alertText);
            } catch (Throwable) {
                // Keep response generic even if webhook delivery fails
            }

            try {
                $auditLogService->record(
                    null,
                    'auth.discord_recovery_requested',
                    $targetUser,
                    [
                        'email' => $targetUser->email,
                        'discord_handle' => $discordHandle !== '' ? $discordHandle : null,
                    ],
                    $request->ip()
                );
            } catch (Throwable) {
                // Non-blocking audit write
            }
        }

        $genericMessage = lexicon(
            'msg_auth_DiscordRecoveryGenericSuccess',
            'If a matching account exists, staff have been notified via Discord to assist with your recovery.'
        );

        if ($request->expectsJson() || $request->ajax()) {
            return $this->jsonSuccess($genericMessage);
        }

        return back()->with('status', $genericMessage);
    }

    /**
     * Build a mention string for staff members holding `manage_users` (or the `webmaster` role),
     * falling back to the configured staff mention token.
     */
    protected function resolveStaffDiscordMentions(): string
    {
        try {
            $staffIds = User::query()
                ->where(function ($query): void {
                    $query->whereHas('roles', fn ($q) => $q->where('name', 'webmaster'))
                        ->orWhereHas('permissions', fn ($q) => $q->where('name', 'manage_users'))
                        ->orWhereHas('roles.permissions', fn ($q) => $q->where('name', 'manage_users'));
                })
                ->pluck('id');

            $discordIds = $staffIds->isNotEmpty()
                ? UserAttribute::whereIn('user_id', $staffIds)
                    ->where('attribute_key', 'discord_id')
                    ->whereNotNull('attribute_value')
                    ->pluck('attribute_value')
                    ->map(static fn ($id): string => trim((string) $id))
                    ->filter(static fn (string $id): bool => $id !== '')
                    ->unique()
                    ->map(static fn (string $id): string => "<@{$id}>")
                    ->values()
                    ->all()
                : [];

            if (! empty($discordIds)) {
                return implode(' ', $discordIds);
            }
        } catch (Throwable) {
            // Fall through to configured fallback mention
        }

        $fallbackMention = trim((string) (Configuration::where('configuration_token', 'discord_recovery_staff_mention')
            ->value('configuration_payload') ?? ''));

        if ($fallbackMention !== '' && ctype_digit($fallbackMention)) {
            $fallbackMention = "<@&{$fallbackMention}>";
        }

        return $fallbackMention !== '' ? $fallbackMention : '@Staff';
    }
}
