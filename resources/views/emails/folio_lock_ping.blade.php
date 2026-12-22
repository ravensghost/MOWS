{{-- resources/views/emails/folio_lock_ping.blade.php --}}
@php
    $target = $lockable ?? $folio ?? null;
    $requesterName = $requester->name ?? lexicon('label_common_AnotherWriter', 'Another writer');
    $resolvedType = $resourceType ?? ($target && method_exists($target, 'editLockResourceType') ? $target->editLockResourceType() : 'Folio');
    $resolvedLabel = $resourceLabel ?? ($target && method_exists($target, 'editLockDisplayLabel') ? $target->editLockDisplayLabel() : 'Draft');
    $isFolio = $target instanceof \App\Models\Folio;
    $location = $isFolio ? ($target->scene_location ?? lexicon('label_common_UnknownLocation', 'Unknown Location')) : null;
    $category = (! $isFolio && $target) ? ($target->article_category ?? null) : null;
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ lexicon('email_EditLockPing_Subject', 'Collaborative Edit Lock Request') }}</title>
</head>
<body class="bg-body text-p font-base p-6">
    <div class="max-w-lg mx-auto bg-panel-body border-panel border-rounded shadow-panel p-panel-body flex flex-col gap-md">
        <div class="border-b-panel pb-3 flex flex-row items-center justify-between">
            <span class="text-lg font-bold text-h">{{ lexicon('email_EditLockPing_Heading', 'Collaborative Edit Lock Ping') }}</span>
            <span class="text-xs text-muted">{{ config('app.name', 'MOWS') }}</span>
        </div>

        <div class="flex flex-col gap-sm text-sm text-p">
            <p class="m-0">
                <strong>{{ $requesterName }}</strong> {{ lexicon('email_EditLockPing_Body', 'is requesting access to edit a record that is currently locked under your session.') }}
            </p>

            <div class="bg-panel-sub border-panel border-rounded p-3 flex flex-col gap-xs">
                <div>
                    <strong class="text-h">{{ lexicon('label_EditLock_Resource', 'Locked Item') }}:</strong>
                    <span class="text-muted">{{ $resolvedLabel }} ({{ $resolvedType }})</span>
                </div>
                @if($isFolio && $location)
                    <div>
                        <strong class="text-h">{{ lexicon('label_Folio_Location', 'Scene Location') }}:</strong>
                        <span class="text-muted">{{ $location }}</span>
                    </div>
                @elseif($category)
                    <div>
                        <strong class="text-h">{{ lexicon('label_EncyclopediaCodex_Category', 'Category') }}:</strong>
                        <span class="text-muted">{{ $category }}</span>
                    </div>
                @endif
                @if(! empty($target?->locked_at))
                    <div>
                        <strong class="text-h">{{ lexicon('label_Folio_LockedSince', 'Locked Since') }}:</strong>
                        <span class="text-muted">{{ $target->locked_at->diffForHumans() }}</span>
                    </div>
                @endif
            </div>

            <p class="m-0 text-xs text-muted">
                {{ lexicon('email_EditLockPing_FooterNote', 'If you have finished your current edits, please save or close the editor so the editing lock is released for your collaborators.') }}
            </p>
        </div>

        <div class="border-t-actions pt-2 flex flex-row items-center justify-between">
            <a href="{{ url('/dashboard') }}" class="text-accent font-bold no-underline">
                {{ lexicon('btn_common_ReturnToDashboard', 'Return to Dashboard') }} &rarr;
            </a>
        </div>
    </div>
</body>
</html>