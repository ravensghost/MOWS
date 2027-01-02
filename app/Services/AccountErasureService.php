<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;

/**
 * Coordinates GDPR-compliant self-service account erasure, PII scrubbing,
 * departed/NPC Persona lifecycle transitions, and zero-PII audit logging.
 */
class AccountErasureService
{
    /**
     * Living Persona statuses that transition to unowned active NPCs on member departure.
     *
     * @var array<int, string>
     */
    private const LIVING_PERSONA_STATUSES = [
        'active',
        'loa',
        'eloa',
    ];

    public function __construct(
        protected AuditLogService $auditLogService
    ) {}

    /**
     * Determine whether the given user is the sole remaining Webmaster account.
     * Prevents a site from accidentally locking itself out of Webmaster clearance.
     */
    public function isSoleWebmaster(User $user): bool
    {
        if (! $user->hasRole('webmaster')) {
            return false;
        }

        $webmasterRole = Role::where('name', 'webmaster')
            ->where('guard_name', 'web')
            ->first();

        if (! $webmasterRole) {
            return false;
        }

        $webmasterCount = DB::table('model_has_roles')
            ->where('role_id', $webmasterRole->id)
            ->where('model_type', User::class)
            ->count();

        return $webmasterCount <= 1;
    }

    /**
     * Permanently erase a member account, scrub PII, passkeys, MFA secrets, and OAuth/attribute links,
     * detach co-written content via nullOnDelete(), and transition active Personae to NPCs.
     *
     * @return array{
     *     erased_user_id: int,
     *     transitioned_personae: int
     * }
     */
    public function eraseAccount(User $user, ?string $ipAddress = null): array
    {
        $userId = (int) $user->id;
        $userEmail = strtolower(trim((string) $user->email));
        $transitionedPersonae = 0;

        DB::transaction(function () use ($user, $userId, $userEmail, &$transitionedPersonae): void {
            // 1. Release any active edit locks cleanly (clearing locked_at alongside locked_by_user_id)
            $this->releaseUserEditLocks($userId);

            // 2. Route owned Personae through the departed/NPC lifecycle routine
            $transitionedPersonae = $this->transitionOwnedPersonae($userId);

            // 3. Scrub legacy user_attributes table if still present
            if (Schema::hasTable('user_attributes')) {
                DB::table('user_attributes')
                    ->where('user_id', $userId)
                    ->delete();
            }

            // 4. Explicitly scrub registered WebAuthn passkeys before deleting the user row
            if (Schema::hasTable('user_passkeys')) {
                DB::table('user_passkeys')
                    ->where('user_id', $userId)
                    ->delete();
            }

            // 5. Scrub password reset tokens tied to the erased email address
            if ($userEmail !== '' && Schema::hasTable('password_reset_tokens')) {
                DB::table('password_reset_tokens')
                    ->whereRaw('LOWER(email) = ?', [$userEmail])
                    ->delete();
            }

            // 6. Remove private correspondence participant links (shared entries remain under [Deleted Member])
            if (Schema::hasTable('correspondence_participants')) {
                DB::table('correspondence_participants')
                    ->where('user_id', $userId)
                    ->delete();
            }

            // 7. Scrub AI conversation logs belonging to this member
            $this->scrubAgentConversations($userId);

            // 8. Revoke Sanctum API tokens
            $user->tokens()->delete();

            // [FUTURE: Track 1 | OAuthService] Delete rows from any dedicated user_oauth_identities table here once added.
            // [FUTURE: Track 2 | PackBridgeService] Dispatch registered AccountErasureProvider hooks here.

            // 9. Clear Spatie roles and direct permissions before deleting the account
            $user->syncRoles([]);
            $user->syncPermissions([]);

            // 10. Delete the core users row (triggers ON DELETE SET NULL on folios, author_ledgers,
            // correspondence_entries, bulletins, encyclopedia_codex, chronological_registers,
            // content_reports, and audit_logs)
            $user->delete();
        });

        // 11. Flush roster caches if any Personae were transitioned
        if ($transitionedPersonae > 0) {
            Cache::forget('module_personae_table_divisions');
            Cache::forget('module_division_synopses_divisions');
            Cache::forget('roster_divisions');
        }

        // 12. Record a zero-PII audit trail entry (no name, email, or handles stored)
        $this->auditLogService->record(
            null,
            'user.gdpr_erased',
            null,
            "Member account #{$userId} permanently erased via self-service GDPR deletion ({$transitionedPersonae} persona(e) transitioned to NPC).",
            $ipAddress
        );

        return [
            'erased_user_id' => $userId,
            'transitioned_personae' => $transitionedPersonae,
        ];
    }

    /**
     * Clear any active edit locks held by the departing user so collaborators are not blocked.
     */
    protected function releaseUserEditLocks(int $userId): void
    {
        if (Schema::hasTable('folios') && Schema::hasColumn('folios', 'locked_by_user_id')) {
            DB::table('folios')
                ->where('locked_by_user_id', $userId)
                ->update([
                    'locked_by_user_id' => null,
                    'locked_at' => null,
                ]);
        }

        if (Schema::hasTable('encyclopedia_codex') && Schema::hasColumn('encyclopedia_codex', 'locked_by_user_id')) {
            DB::table('encyclopedia_codex')
                ->where('locked_by_user_id', $userId)
                ->update([
                    'locked_by_user_id' => null,
                    'locked_at' => null,
                ]);
        }
    }

    /**
     * Transition a departing member's Personae cleanly into unowned NPCs via schema-safe DB queries.
     *
     * [FUTURE: Track 2 | rpg_simming & chronology_timelines] Delegate to AccountErasureProvider
     * registered by the RPG Simming pack once mounted.
     */
    protected function transitionOwnedPersonae(int $userId): int
    {
        if (! Schema::hasTable('personae')) {
            return 0;
        }

        $personae = DB::table('personae')
            ->where('user_id', $userId)
            ->select('id', 'persona_status')
            ->get();

        $transitionedCount = 0;
        $hasChronologicalRegisters = Schema::hasTable('chronological_registers');
        $now = now();

        foreach ($personae as $persona) {
            $isLiving = in_array((string) ($persona->persona_status ?? ''), self::LIVING_PERSONA_STATUSES, true);

            if ($isLiving) {
                DB::table('personae')
                    ->where('id', $persona->id)
                    ->update([
                        'user_id' => null,
                        'persona_mode' => 'NPC',
                        'persona_status' => 'active',
                        'assignment_id' => null,
                        'updated_at' => $now,
                    ]);

                if ($hasChronologicalRegisters) {
                    DB::table('chronological_registers')->insert([
                        'user_id' => null,
                        'persona_id' => $persona->id,
                        'register_event_mode' => 'status_change',
                        'chronicle_text' => 'Controlling member departed; persona transitioned to unowned NPC and released from active assignment.',
                        'authorising_user_id' => null,
                        'scope_target' => 'BOTH',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            } else {
                // Preserve honoured_dead / memorial status while detaching ownership
                DB::table('personae')
                    ->where('id', $persona->id)
                    ->update([
                        'user_id' => null,
                        'persona_mode' => 'NPC',
                        'updated_at' => $now,
                    ]);
            }

            $transitionedCount++;
        }

        return $transitionedCount;
    }

    /**
     * Remove Laravel AI SDK conversation logs linked to the erased user.
     */
    protected function scrubAgentConversations(int $userId): void
    {
        if (Schema::hasTable('agent_conversation_messages')) {
            DB::table('agent_conversation_messages')
                ->where('participant_type', User::class)
                ->where('participant_id', $userId)
                ->delete();
        }

        if (Schema::hasTable('agent_conversations')) {
            DB::table('agent_conversations')
                ->where('participant_type', User::class)
                ->where('participant_id', $userId)
                ->delete();
        }
    }
}
