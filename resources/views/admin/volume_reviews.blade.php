{{-- resources/views/admin/volume_reviews.blade.php --}}
<x-grid-wrapper>
    <x-slot:content>
        <div x-data="volumeReview()">
            <x-modal show="modals.review.open" onClose="closeModal()" maxWidth="max-w-lg">
                <x-slot:top>
                    <div class="flex flex-col gap-xs">
                        <span class="text-lg font-bold text-h">{{ lexicon('modal_Publication_VolumeReviewTitle', 'End-of-Volume Service Record Citations') }}</span>
                        <span class="text-xs text-accent" x-text="modals.review.volumeTitle"></span>
                    </div>
                </x-slot:top>

                <div class="flex flex-col gap-md">
                    <template x-if="isLoading">
                        <div class="p-6 text-center text-muted font-italic">
                            <span>{{ lexicon('msg_common_Loading', 'Loading participating personae and co-writers...') }}</span>
                        </div>
                    </template>

                    <template x-if="!isLoading">
                        <x-meta type="modal"
                                :ajax="false"
                                xAction="modals.review.action"
                                xMethod="modals.review.method"
                                @submit.prevent="submitReview()">
                            <div class="grid grid-cols-1 md-grid-cols-2 gap-md">
                                <x-metadata type="select"
                                            name="register_event_mode"
                                            id="review-event-mode"
                                            xModel="modals.review.registerEventMode"
                                            :label="lexicon('label_Publication_RegisterEventMode', 'Citation Event Mode')"
                                            :tooltip="lexicon('tooltip_Publication_RegisterEventMode', 'Select the chronological register classification')">
                                    <option value="milestone">{{ lexicon('opt_Publication_EventMilestone', 'Major Campaign / Career Milestone') }}</option>
                                    <option value="assignment">{{ lexicon('opt_Publication_EventAssignment', 'Mission Assignment') }}</option>
                                    <option value="commendation">{{ lexicon('opt_Publication_EventCommendation', 'Official Commendation') }}</option>
                                    <option value="award">{{ lexicon('opt_Publication_EventAward', 'Award / Decoration') }}</option>
                                </x-metadata>

                                <x-metadata type="text"
                                            name="chronicle_text"
                                            id="review-chronicle-text"
                                            xModel="modals.review.chronicleText"
                                            :label="lexicon('label_Publication_ChronicleText', 'Citation / Chronicle Text')"
                                            :placeholder="lexicon('placeholder_Publication_ChronicleText', 'Defaults to volume synopsis or title...')"
                                            :tooltip="lexicon('tooltip_Publication_ChronicleText', 'Official citation recorded on each selected service record')" />
                            </div>

                            <div class="flex flex-col gap-xs">
                                <span class="text-xs font-bold text-input-muted uppercase text-wider">
                                    {{ lexicon('label_Publication_SelectRecipients', 'Participating Personae & Co-Writers') }}
                                </span>

                                <div class="bg-panel-sub border-panel border-rounded p-3 max-h-64 overflow-y-auto flex flex-col gap-sm">
                                    <template x-for="recipient in modals.review.recipients" :key="recipient.type + ':' + recipient.id">
                                        <div class="flex flex-row items-center gap-sm text-sm text-p">
                                            <x-metadata type="checkbox"
                                                        name="recipients[]"
                                                        x-bind:value="recipient.type + ':' + recipient.id"
                                                        xModel="modals.review.selectedRecipients" />
                                            <span x-text="recipient.name"></span>
                                        </div>
                                    </template>

                                    <template x-if="modals.review.recipients.length === 0">
                                        <div class="text-xs text-muted font-italic p-2 text-center">
                                            <span>{{ lexicon('msg_Publication_NoRecipientsFound', 'No participating personae or authors found in this volume.') }}</span>
                                        </div>
                                    </template>
                                </div>
                            </div>

                            <div class="border-t-actions pt-2 flex flex-row flex-wrap items-center justify-end gap-sm">
                                <x-button type="button"
                                          variant="secondary"
                                          :tooltip="lexicon('tooltip_common_Cancel', 'Cancel and close modal')"
                                          @click="closeModal()">
                                    {{ lexicon('btn_common_Cancel', 'Cancel') }}
                                </x-button>

                                <x-button type="submit"
                                          variant="success"
                                          icon="bi-check2-circle"
                                          :tooltip="lexicon('tooltip_Publication_IssueCitations', 'Bulk-issue chronological register citations')">
                                    {{ lexicon('btn_Publication_IssueCitations', 'Issue Citations') }}
                                </x-button>
                            </div>
                        </x-meta>
                    </template>
                </div>
            </x-modal>
        </div>
    </x-slot:content>
</x-grid-wrapper>