{{-- resources/views/components/modal/correspondence.blade.php --}}
@props([
    'threads' => null,
    'users' => null,
    'characters' => [],
    'myCharacters' => [],
    'backdropClass' => '',
])

@php
    $resolvedThreads = $threads ?? collect();
    $resolvedUsers = $users ?? [];
    $resolvedCharacters = $characters ?? [];
    $resolvedMyCharacters = $myCharacters ?? [];
    $firstThreadId = count($resolvedThreads) > 0 ? 'thread-' . collect($resolvedThreads)->first()->id : 'new';
@endphp

<div x-data="{
    isOpen: false,
    activeTab: '{{ $firstThreadId }}',
    pmType: 'OOC',
    users: {{ Js::from($resolvedUsers) }},
    characters: {{ Js::from($resolvedCharacters) }},
    initRecipientSelect(el) {
        if (!window.Select) return;
        const ts = window.Select.init(el, {
            valueField: 'id',
            labelField: 'name',
            searchField: 'name',
            plugins: ['remove_button']
        });
        if (ts) {
            ts.clearOptions();
            ts.addOptions(this.pmType === 'IC' ? this.characters : this.users);
            ts.refreshOptions(false);
            this.$watch('pmType', (val) => {
                ts.clear(true);
                ts.clearOptions();
                ts.addOptions(val === 'IC' ? this.characters : this.users);
                ts.refreshOptions(false);
            });
        }
    }
}"
     @open-messenger.window="isOpen = true"
     @close-messenger.window="isOpen = false"
     @open-correspondence.window="isOpen = true"
     @close-correspondence.window="isOpen = false"
     @ajax-success.window="if (isOpen && window.updateDOM) { window.updateDOM($refs, ['messengerHub'], null, false); }"
     class="relative">

    <div class="fixed inset-0 z-100 backdrop-bg backdrop-blur flex items-center justify-center p-4 {{ $backdropClass }}" x-cloak x-show="isOpen">
        <div {{ $attributes->merge(['class' => 'bg-panel-body border-panel border-rounded shadow-lg w-full max-w-4xl max-h-90vh flex flex-col overflow-hidden']) }}
             @click.outside="isOpen = false">

            <div class="bg-panel-header text-h border-b-panel p-panel-header flex flex-row justify-between items-center gap-md">
                <div class="flex flex-row items-center gap-sm">
                    <i class="bi bi-envelope text-accent" aria-hidden="true"></i>
                    <span class="text-lg font-bold text-h">{{ lexicon('public_label_PrivateMessages', 'Private Messages') }}</span>
                </div>
                <button type="button"
                        @click="isOpen = false"
                        class="text-muted bg-transparent hover-text-h cursor-pointer border-none"
                        title="{{ lexicon('tooltip_common_CloseModal', 'Close Modal') }}"
                        aria-label="{{ lexicon('tooltip_common_CloseModal', 'Close Modal') }}">
                    <i class="bi bi-x-lg" aria-hidden="true"></i>
                </button>
            </div>

            <div x-ref="messengerHub" class="grid lg-grid-sidebar-left gap-md p-panel-body overflow-y-auto flex-grow">
                {{-- Left Column: Thread List --}}
                <div class="flex flex-col gap-md">
                    <div class="flex flex-row items-center justify-between">
                        <span class="text-xs font-bold text-muted uppercase text-wider">{{ lexicon('label_Correspondence_Conversations', 'Conversations') }}</span>
                        <x-button type="button"
                                  variant="primary"
                                  size="sm"
                                  icon="bi-plus-lg"
                                  :tooltip="lexicon('tooltip_Correspondence_NewMessage', 'Start a new conversation')"
                                  @click="activeTab = 'new'">
                            {{ lexicon('btn_Correspondence_NewMessage', 'New Message') }}
                        </x-button>
                    </div>

                    <div class="flex flex-col gap-sm overflow-y-auto max-h-64 pr-2" x-ref="threadsContainer">
                        @forelse($resolvedThreads as $t)
                            @php
                                $badgeLabel = $t->thread_mode ?? 'OOC';
                                $badgeVariant = $badgeLabel === 'IC' ? 'info' : 'muted';
                                $threadTitle = $t->thread_title ?: lexicon('label_Correspondence_DirectMessage', 'Direct Message');
                            @endphp
                            <button type="button"
                                    @click="activeTab = 'thread-{{ $t->id }}'"
                                    :class="activeTab === 'thread-{{ $t->id }}' ? 'border-accent bg-panel-header' : 'border-panel bg-panel-sub'"
                                    class="w-full text-left p-3 border-rounded transition-colors hover-bg-panel-hover cursor-pointer flex flex-col gap-xs">
                                <div class="flex flex-row items-center justify-between gap-xs">
                                    <x-badge :variant="$badgeVariant">{{ $badgeLabel }}</x-badge>
                                    <span class="text-xs text-muted">{{ $t->updated_at?->diffForHumans() }}</span>
                                </div>
                                <span class="font-bold text-sm text-h">{{ $threadTitle }}</span>
                            </button>
                        @empty
                            <x-empty type="collection"
                                     icon="bi-envelope-open"
                                     :message="lexicon('msg_Correspondence_NoMessages', 'No messages found.')" />
                        @endforelse
                    </div>
                </div>

                {{-- Right Column: Active Thread or New Conversation Form --}}
                <div class="flex flex-col gap-md">
                    <div x-show="activeTab === 'new'" x-cloak class="flex flex-col gap-md">
                        <span class="font-bold text-lg text-h">{{ lexicon('label_Correspondence_StartNewConversation', 'Start a New Conversation') }}</span>
                        <x-meta action="/correspondence/new"
                                method="POST"
                                :loadingTitle="lexicon('msg_Correspondence_Sending', 'Sending Message...')">
                            <div class="grid grid-cols-1 md-grid-cols-2 gap-md bg-panel-sub border-panel border-rounded p-3">
                                <x-metadata type="select"
                                            id="modal_pm_type"
                                            name="thread_mode"
                                            :label="lexicon('label_common_Context', 'Context')"
                                            :tooltip="lexicon('tooltip_Correspondence_ContextType', 'Choose Out-Of-Character (User) or In-Character (Character) message')"
                                            xModel="pmType"
                                            required>
                                    <option value="OOC">{{ lexicon('label_Correspondence_OocUser', 'Out-Of-Character (User to User)') }}</option>
                                    <option value="IC">{{ lexicon('label_Correspondence_IcChar', 'In-Character (Character to Character)') }}</option>
                                </x-metadata>

                                <div x-show="pmType === 'IC'" x-cloak>
                                    <x-metadata type="select"
                                                id="modal_sender_persona_id"
                                                name="sender_persona_id"
                                                :label="lexicon('label_Correspondence_SendingAs', 'Sending As')"
                                                :tooltip="lexicon('tooltip_Correspondence_SendingAs', 'Select which of your characters is sending this message')"
                                                x-bind:required="pmType === 'IC'">
                                        <option value="">{{ lexicon('label_common_SelectCharacter', '-- Select Character --') }}</option>
                                        @foreach($resolvedMyCharacters as $myChar)
                                            <option value="{{ $myChar->id }}">{{ $myChar->persona_name }}</option>
                                        @endforeach
                                    </x-metadata>
                                </div>
                            </div>

                            <x-metadata type="select"
                                        id="modal_recipients"
                                        name="recipients[]"
                                        :label="lexicon('label_Correspondence_ToMultiple', 'To: (Search and select multiple)')"
                                        multiple
                                        required
                                        x-init="initRecipientSelect($el)" />

                            <x-metadata type="text"
                                        id="modal_thread_title"
                                        name="thread_title"
                                        :label="lexicon('label_Correspondence_SubjectOptional', 'Subject / Group Name (Optional)')"
                                        :placeholder="lexicon('label_Correspondence_SubjectPlaceholder', 'e.g. Planning the weekend event...')" />

                            <x-metadata type="textarea"
                                        id="modal_correspondence_text"
                                        name="correspondence_text"
                                        :label="lexicon('label_common_Message', 'Message')"
                                        rows="3"
                                        x-init="window.Autosize && window.Autosize.init($el)"
                                        required />

                            <x-slot:bottom>
                                <x-button type="submit"
                                          variant="primary"
                                          :tooltip="lexicon('tooltip_Correspondence_SendMessage', 'Send this message')">
                                    {{ lexicon('btn_Correspondence_SendMessage', 'Send Message') }}
                                </x-button>
                            </x-slot:bottom>
                        </x-meta>
                    </div>

                    @foreach($resolvedThreads as $t)
                        @php
                            $threadEntries = $t->entries ?? collect();
                            $threadParticipants = $t->participants ?? collect();
                        @endphp
                        <div x-show="activeTab === 'thread-{{ $t->id }}'" x-cloak class="flex flex-col gap-md h-full">
                            <div class="p-3 bg-panel-header border-b-panel flex flex-row justify-between items-center border-rounded">
                                <span class="font-bold text-m text-h">{{ $t->thread_title ?: lexicon('label_Correspondence_DirectMessage', 'Direct Message') }}</span>
                                <span class="text-xs text-muted">
                                    {{ lexicon('label_common_Participants', 'Participants:') }}
                                    @foreach($threadParticipants as $p)
                                        {{ $p->persona ? $p->persona->persona_name : $p->user?->name }}@if(!$loop->last), @endif
                                    @endforeach
                                </span>
                            </div>

                            <div class="flex flex-col gap-md overflow-y-auto max-h-50vh flex-grow p-2">
                                @foreach($threadEntries as $msg)
                                    <div class="flex flex-col {{ $msg->user_id === auth()->id() ? 'items-end' : 'items-start' }}">
                                        <span class="text-xs text-muted mb-1">
                                            {{ $msg->persona ? $msg->persona->persona_name : $msg->user?->name }} - {{ $msg->created_at?->format('M d, H:i') }}
                                        </span>
                                        <div class="p-3 border-rounded max-w-75 {{ $msg->user_id === auth()->id() ? 'bg-panel-sub text-p border-panel' : 'bg-panel-header text-p border-panel' }}">
                                            <span class="whitespace-pre-wrap block text-sm">{{ $msg->correspondence_text }}</span>
                                        </div>
                                    </div>
                                @endforeach
                            </div>

                            <x-meta action="/correspondence/{{ $t->id }}/reply"
                                    method="POST"
                                    :loadingTitle="lexicon('msg_Correspondence_SendingReply', 'Sending Reply...')"
                                    class="bg-panel-sub border-t-actions p-4 flex flex-col gap-sm border-rounded">
                                @if($t->thread_mode === 'IC')
                                    <x-metadata type="select"
                                                name="sender_persona_id"
                                                :label="lexicon('label_Correspondence_SendingAs', 'Sending As')"
                                                :tooltip="lexicon('tooltip_Correspondence_SendingAs', 'Select which of your characters is replying')"
                                                required>
                                        <option value="">{{ lexicon('label_Correspondence_ReplyingAs', '-- Replying As --') }}</option>
                                        @foreach($resolvedMyCharacters as $myChar)
                                            <option value="{{ $myChar->id }}">{{ $myChar->persona_name }}</option>
                                        @endforeach
                                    </x-metadata>
                                @endif
                                <div class="flex flex-row gap-sm items-center">
                                    <div class="flex-grow">
                                        <x-metadata type="textarea"
                                                    name="correspondence_text"
                                                    rows="2"
                                                    :placeholder="lexicon('label_Correspondence_WriteReplyPlaceholder', 'Write a reply...')"
                                                    x-init="window.Autosize && window.Autosize.init($el)"
                                                    required />
                                    </div>
                                    <x-button type="submit"
                                              variant="primary"
                                              size="sm"
                                              :tooltip="lexicon('tooltip_Correspondence_SendReply', 'Send reply to thread')">
                                        {{ lexicon('btn_common_Send', 'Send') }}
                                    </x-button>
                                </div>
                            </x-meta>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
</div>