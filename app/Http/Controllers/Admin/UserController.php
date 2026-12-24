<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\EmergencyAccessService;
use App\Services\MultiChannelNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;

/**
 * Manages member accounts, Spatie role assignments, staff-triggered LOA updates,
 * inactivity check-in pings, and audited password recovery actions.
 */
class UserController extends Controller
{
    /**
     * Display the User Management hub.
     */
    public function index(Request $request, EmergencyAccessService $emergencyAccessService): View
    {
        $this->authoriseAccess(
            'manage_users',
            'msg_Users_Unauthorised',
            'Unauthorised access to User Management.'
        );

        $systemBook = $this->loadSystemBook('/admin/users');

        $users = User::with(['roles', 'attributes'])->orderBy('name')->get();
        $roles = Role::orderBy('name')->get();

        $actor = $request->user();
        $isDemoMode = $emergencyAccessService->isDemoMode();
        $actorIsWebmaster = $actor instanceof User && (
            $actor->role === 'webmaster'
            || $actor->hasRole('webmaster')
            || $emergencyAccessService->hasActiveSession($request, $actor)
        );

        return view('admin.users', compact(
            'users',
            'roles',
            'systemBook',
            'isDemoMode',
            'actorIsWebmaster'
        ));
    }

    /**
     * Synchronise a member's assigned Spatie role (self-modification is blocked).
     */
    public function updateRole(Request $request, User $user): JsonResponse
    {
        $this->authoriseAccess(
            'manage_users',
            'msg_Users_Unauthorised',
            'Unauthorised access to User Management.'
        );

        $validated = $request->validate([
            'role' => [
                'required',
                'string',
                'max:255',
                Rule::exists('roles', 'name')->where('guard_name', 'web'),
            ],
        ]);

        if ((int) $user->id === (int) auth()->id()) {
            return $this->jsonError(
                lexicon('msg_Users_CannotChangeOwnRole', 'You cannot change your own role.'),
                422
            );
        }

        $user->syncRoles([$validated['role']]);
        $user->load('roles');

        return $this->jsonSuccess(
            lexicon('msg_Users_RoleUpdated', 'Role updated successfully.')." ({$user->name})",
            $user
        );
    }

    /**
     * Update a member's Leave of Absence (LOA / ELOA) status on their behalf.
     */
    public function updateLoa(Request $request, User $user): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_users', 'access_admin'],
            'msg_Users_Unauthorised',
            'Unauthorised access to User Management.'
        );

        $validated = $request->validate([
            'is_on_loa' => 'required|boolean',
            'loa_return_date' => 'nullable|required_if:is_on_loa,1,true|date',
            'reason' => 'nullable|string|max:255',
        ]);

        $isOnLoa = (bool) $validated['is_on_loa'];

        $statusLabel = $user->syncLoaStatus(
            $isOnLoa,
            $validated['loa_return_date'] ?? null,
            $validated['reason'] ?? lexicon('msg_Users_UpdatedByAdmin', 'Updated by Administrator'),
            auth()->id()
        );

        $user->load('attributes');

        return $this->jsonSuccess(
            "{$user->name}: {$statusLabel}.",
            $user
        );
    }

    /**
     * Send an administrative check-in ping to a member regarding inactivity or expired LOA.
     */
    public function pingPlayer(Request $request, User $user): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_users', 'access_admin'],
            'msg_Users_Unauthorised',
            'Unauthorised access to User Management.'
        );

        $validated = $request->validate([
            'context' => 'nullable|string|in:loa,inactivity',
            'note' => 'nullable|string|max:500',
        ]);

        $context = $validated['context'] ?? 'inactivity';
        $customNote = trim((string) ($validated['note'] ?? ''));

        $subject = $context === 'loa'
            ? lexicon('msg_AdminDashboard_LoaPingSubject', 'Leave of Absence Status Check-In')
            : lexicon('msg_AdminDashboard_ActivityPingSubject', 'Member Activity Check-In');

        $defaultBody = $context === 'loa'
            ? lexicon(
                'msg_Users_LoaPingBody',
                "Hello {$user->name}, this is a friendly check-in from Staff regarding your Leave of Absence status. When you are ready, please update your expected return date or return to Active status on your dashboard."
            )
            : lexicon(
                'msg_Users_ActivityPingBody',
                "Hello {$user->name}, this is a friendly check-in from Staff! We noticed you have not logged in recently and wanted to check on your availability."
            );

        $notePrefix = lexicon('label_Users_StaffNotePrefix', 'Note from Staff:');
        $body = $customNote !== '' ? "{$defaultBody}\n\n{$notePrefix} {$customNote}" : $defaultBody;

        $channelsDispatched = [];

        if (MultiChannelNotificationService::sendPm(auth()->user(), [$user], $body, $subject)) {
            $channelsDispatched[] = 'PM';
        }

        if (! empty($user->email) && MultiChannelNotificationService::sendEmail($user->email, $subject, 'emails.notification', [
            'title' => $subject,
            'content' => $body,
            'url' => url('/dashboard'),
        ])) {
            $channelsDispatched[] = 'Email';
        }

        $discordMention = $user->discord_id ? "<@{$user->discord_id}> " : "**{$user->name}**: ";
        if (MultiChannelNotificationService::sendDiscord('alerts', "🔔 **{$subject}** — {$discordMention}{$body}")) {
            $channelsDispatched[] = 'Discord';
        }

        $channelSummary = ! empty($channelsDispatched)
            ? ' ('.implode(', ', $channelsDispatched).')'
            : ' ('.lexicon('msg_Users_NoNotificationChannels', 'All notification channels currently disabled in Global Configurations').')';

        return $this->jsonSuccess(
            lexicon('msg_Users_PingProcessed', 'Check-in ping processed for')." {$user->name}{$channelSummary}.",
            $user
        );
    }

    /**
     * Issue a one-time staff-generated temporary password and flag `force_password_change`
     * in `user_attributes` so the member must rotate it upon signing in.
     */
    public function issueTemporaryPassword(
        Request $request,
        User $user,
        AuditLogService $auditLogService,
        EmergencyAccessService $emergencyAccessService
    ): JsonResponse {
        $this->authoriseAccess(
            'manage_users',
            'msg_Users_Unauthorised',
            'Unauthorised access to User Management.'
        );

        if ($guardError = $this->guardRecoveryAction($request, $user, $emergencyAccessService)) {
            return $guardError;
        }

        $temporaryPassword = Str::password(14, letters: true, numbers: true, symbols: true, spaces: false);

        $user->forceFill([
            'password' => Hash::make($temporaryPassword),
            'remember_token' => Str::random(60),
        ])->save();

        $user->markForcePasswordChange();

        $auditLogService->record(
            $request->user(),
            'user.temporary_password_issued',
            $user,
            [
                'target_email' => $user->email,
                'force_password_change' => true,
            ],
            $request->ip()
        );

        return $this->jsonSuccess(
            lexicon('msg_Users_TemporaryPasswordIssued', 'Temporary password generated. Share it privately with the member; they will be required to change it on login.'),
            [
                'mode' => 'temporary_password',
                'user_id' => $user->id,
                'user_name' => $user->name,
                'temporary_password' => $temporaryPassword,
                'force_password_change' => true,
            ]
        );
    }

    /**
     * Generate a single-use password reset link for a verified member using
     * Laravel's native password broker (no plaintext password stored or emailed).
     */
    public function generateResetLink(
        Request $request,
        User $user,
        AuditLogService $auditLogService,
        EmergencyAccessService $emergencyAccessService
    ): JsonResponse {
        $this->authoriseAccess(
            'manage_users',
            'msg_Users_Unauthorised',
            'Unauthorised access to User Management.'
        );

        if ($guardError = $this->guardRecoveryAction($request, $user, $emergencyAccessService)) {
            return $guardError;
        }

        $brokerName = (string) config('auth.defaults.passwords', 'users');
        $expiresMinutes = (int) config("auth.passwords.{$brokerName}.expire", 60);

        $token = Password::broker($brokerName)->createToken($user);
        $resetUrl = url(route('password.reset', [
            'token' => $token,
            'email' => $user->email,
        ], false));

        $auditLogService->record(
            $request->user(),
            'user.reset_link_generated',
            $user,
            [
                'target_email' => $user->email,
                'expires_minutes' => $expiresMinutes,
            ],
            $request->ip()
        );

        return $this->jsonSuccess(
            lexicon('msg_Users_ResetLinkGenerated', 'One-time password reset link generated. Share it privately with the verified member.'),
            [
                'mode' => 'reset_link',
                'user_id' => $user->id,
                'user_name' => $user->name,
                'reset_url' => $resetUrl,
                'expires_minutes' => $expiresMinutes,
            ]
        );
    }

    /**
     * Enforce Demo Mode, self-action, and Webmaster-protection guardrails for staff recovery actions.
     */
    protected function guardRecoveryAction(
        Request $request,
        User $targetUser,
        EmergencyAccessService $emergencyAccessService
    ): ?JsonResponse {
        if ($emergencyAccessService->isDemoMode()) {
            return $this->jsonError(
                lexicon('msg_Users_RecoveryDisabledDemo', 'Staff password recovery actions are disabled in Demo Mode.'),
                403
            );
        }

        $actor = $request->user();
        if (! $actor instanceof User) {
            return $this->jsonError(
                lexicon('msg_Users_Unauthorised', 'Unauthorised access to User Management.'),
                403
            );
        }

        if ((int) $targetUser->id === (int) $actor->id) {
            return $this->jsonError(
                lexicon('msg_Users_CannotRecoverSelf', 'You cannot issue a recovery password or reset link for your own account. Please update your password from your Dashboard.'),
                422
            );
        }

        $targetIsWebmaster = $targetUser->role === 'webmaster' || $targetUser->hasRole('webmaster');
        $actorIsWebmaster = $actor->role === 'webmaster'
            || $actor->hasRole('webmaster')
            || $emergencyAccessService->hasActiveSession($request, $actor);

        if ($targetIsWebmaster && ! $actorIsWebmaster) {
            return $this->jsonError(
                lexicon('msg_Users_CannotRecoverWebmaster', 'Only a Webmaster may perform password recovery actions on a Webmaster account.'),
                403
            );
        }

        return null;
    }
}
