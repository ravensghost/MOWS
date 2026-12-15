<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\CandidatePetition;
use App\Models\Configuration;
use App\Models\Metadata;
use App\Models\Persona;
use App\Services\MultiChannelNotificationService;
use Illuminate\Http\Request;

class CandidatePetitionSubmissionController extends Controller
{
    /**
     * Display the public petition submission form.
     */
    public function show($metaMode)
    {
        $fields = Metadata::where('meta_mode', $metaMode)
            ->orderBy('metadata_sort_order')
            ->get();

        if ($fields->isEmpty()) {
            abort(404, lexicon('msg_Metadata_FormNotFound', 'Form not found or has no active fields.'));
        }

        $slug = $metaMode === 'application' ? '/apply' : '/' . ltrim((string) $metaMode, '/');

        $systemBook = Book::forUrl($slug)
            ->publishedWithLayout()
            ->first();

        return view('petition_metadata', [
            'fields'     => $fields,
            'metaMode'   => $metaMode,
            'systemBook' => $systemBook,
        ]);
    }

    /**
     * Store a newly submitted candidate petition (alias for submit).
     */
    public function store(Request $request, $identifier = 'application')
    {
        return $this->submit($request, $identifier);
    }

    /**
     * Handle AJAX submission of a candidate petition.
     */
    public function submit(Request $request, $identifier)
    {
        if ($identifier === 'application' || (int) $identifier === 25) {
            if (! auth()->check()) {
                $authMessage = lexicon('msg_auth_RequiredForApp', 'Please log in or register an account before submitting a petition.');
                $minimumAge = max(13, (int) (Configuration::where('configuration_token', 'minimum_joining_age')
            ->value('configuration_payload') ?? 13));

            
                if ($request->wantsJson()) {
                    return response()->json([
                        'status'   => 'error',
                        'message'  => $authMessage,
                        'data'     => null,
                        'redirect' => null,
                    ], 401);
                }

                return back()->with('error', $authMessage);
            }

            // Check configuration token: character_limit_enforced
            $limitEnforcedRaw = Configuration::where('configuration_token', 'character_limit_enforced')
                ->value('configuration_payload');

            $isLimitEnforced = filter_var($limitEnforcedRaw ?? false, FILTER_VALIDATE_BOOLEAN)
                || in_array(strtolower((string) $limitEnforcedRaw), ['1', 'true', 'yes', 'enabled'], true);

            if ($isLimitEnforced) {
                $maxCharacters = max(1, (int) (Configuration::where('configuration_token', 'max_active_characters')
                    ->value('configuration_payload') ?? 3));

                $activePersonaCount = Persona::where('user_id', auth()->id())
                    ->whereIn('persona_status', ['active', 'loa', 'eloa'])
                    ->count();

                $pendingPetitionCount = CandidatePetition::where('user_id', auth()->id())
                    ->where('petition_status', 'Pending')
                    ->count();

                if (($activePersonaCount + $pendingPetitionCount) >= $maxCharacters) {
                    $limitMsg = lexicon(
                        'msg_Metadata_CharacterLimitReached',
                        'You have reached the maximum allowed number of active personae and pending petitions.'
                    );

                    if ($request->wantsJson()) {
                        return response()->json([
                            'status'   => 'error',
                            'message'  => $limitMsg,
                            'data'     => null,
                            'redirect' => null,
                        ], 422);
                    }

                    return back()->with('error', $limitMsg);
                }
            }
            $minimumAge = max(13, (int) (Configuration::where('configuration_token', 'minimum_joining_age')
                ->value('configuration_payload') ?? 13));

            $request->validate([
                'age_confirmed' => ['required', 'accepted'],
                'terms_accepted' => ['required', 'accepted'],
            ], [
                'age_confirmed.accepted' => lexicon(
                    'msg_Auth_AgeGateRequired',
                    "You must confirm that you are at least {$minimumAge} years old to submit a petition."
                ),
                'terms_accepted.accepted' => lexicon(
                    'msg_Auth_TermsRequired',
                    'You must accept the Terms of Service and Privacy Policy to submit a petition.'
                ),
            ]);

            $formData = $request->except(['_token']);
            $proposedPersonaName = trim(strip_tags((string) ($request->input('field_1') ?? ''))) ?: 'Unknown Persona';
            

            $petition = CandidatePetition::create([
                'user_id'               => auth()->id(),
                'proposed_persona_name' => $proposedPersonaName,
                'petition_status'       => 'Pending',
                'lodged_at'             => now(),
            ]);
            
            $user = auth()->user();
            if ($user && method_exists($user, 'setAttr')) {
                $now = now()->toDateTimeString();
                if (empty($user->getAttr('age_confirmed_at'))) {
                    $user->setAttr('age_confirmed_at', $now);
                    $user->setAttr('minimum_joining_age_at_signup', (string) $minimumAge);
                }
                if (empty($user->getAttr('terms_accepted_at'))) {
                    $user->setAttr('terms_accepted_at', $now);
                }
            }
            $fieldsById = Metadata::where('linked_metadata', '25')
                ->orWhere('meta_mode', 'application')
                ->get()
                ->keyBy('id');

            $allowedEvents = ['background', 'academy', 'assignment', 'commendation', 'milestone', 'incident'];

            foreach ($formData as $key => $value) {
                if (! str_starts_with((string) $key, 'field_')) {
                    continue;
                }

                $fieldId = (int) str_replace('field_', '', (string) $key);
                if ($fieldId <= 0) {
                    continue;
                }

                $fieldMeta = $fieldsById->get($fieldId);
                if (! $fieldMeta) {
                    continue;
                }

                $fieldMode = $fieldMeta->metadata_mode ?? 'text';

                if ($fieldMode === 'service_record' && is_array($value)) {
                    $cleanRecords = [];
                    foreach ($value as $record) {
                        if (! is_array($record)) {
                            continue;
                        }
                        $date = trim(strip_tags((string) ($record['in_universe_date'] ?? $record['date'] ?? '')));
                        $type = strtolower(trim(strip_tags((string) ($record['register_event_mode'] ?? $record['type'] ?? 'background'))));
                        $desc = trim(strip_tags((string) ($record['chronicle_text'] ?? $record['description'] ?? '')));

                        if ($desc === '') {
                            continue;
                        }
                        if (! in_array($type, $allowedEvents, true)) {
                            $type = 'background';
                        }

                        $cleanRecords[] = [
                            'in_universe_date'    => $date,
                            'register_event_mode' => $type,
                            'chronicle_text'      => $desc,
                        ];
                    }
                    $formattedAnswer = json_encode($cleanRecords, JSON_UNESCAPED_UNICODE);
                } elseif ($fieldMode === 'richtext') {
                    $formattedAnswer = function_exists('purify_html')
                        ? purify_html((string) $value)
                        : strip_tags((string) $value);
                } else {
                    $formattedAnswer = is_array($value)
                        ? implode(', ', array_map(fn ($item) => trim(strip_tags((string) $item)), $value))
                        : trim(strip_tags((string) $value));
                }

                $petition->entries()->create([
                    'metadata_id'     => $fieldId,
                    'petition_answer' => $formattedAnswer,
                ]);
            }

            $petition->load('entries');

            MultiChannelNotificationService::sendDiscord(
                'applications',
                "📋 **New Candidate Petition Lodged:** **{$proposedPersonaName}** submitted by **" . (auth()->user()?->name ?? 'Applicant') . "**."
            );

            if ($request->wantsJson()) {
                return response()->json([
                    'status'   => 'success',
                    'message'  => lexicon('msg_Metadata_ApplicationSuccess', 'Your candidate petition has been lodged for review!'),
                    'data'     => $petition,
                    'redirect' => null,
                ], 200);
            }

            return back()->with('notice', lexicon('msg_Metadata_ApplicationSuccess', 'Your candidate petition has been lodged for review!'));
        }

        abort(404);
    }
}