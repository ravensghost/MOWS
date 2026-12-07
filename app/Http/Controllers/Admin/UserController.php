<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\MultiChannelNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    public function index(): View
    {
        $this->authoriseAccess(
            'manage_users',
            'msg_Users_Unauthorised',
            'Unauthorised access to User Management.'
        );

        $systemBook = $this->loadSystemBook('/admin/users');

        $users = User::with(['roles', 'attributes'])->orderBy('name')->get();
        $roles = Role::orderBy('name')->get();

        return view('admin.users', compact('users', 'roles', 'systemBook'));
    }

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
            lexicon('msg_Users_RoleUpdated', 'Role updated successfully.') . " ({$user->name})",
            $user
        );
    }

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
            ? ' (' . implode(', ', $channelsDispatched) . ')'
            : ' (' . lexicon('msg_Users_NoNotificationChannels', 'All notification channels currently disabled in Global Configurations') . ')';

        return $this->jsonSuccess(
            lexicon('msg_Users_PingProcessed', 'Check-in ping processed for') . " {$user->name}{$channelSummary}.",
            $user
        );
    }
}