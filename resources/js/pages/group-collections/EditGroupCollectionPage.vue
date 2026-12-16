<script setup lang="ts">
import { isAxiosError } from 'axios';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';
import { attachWordGroup, detachWordGroups, fetchGroupCollection, updateGroupCollection } from '@/api/groupCollections';
import AppIcon from '@/components/AppIcon.vue';
import AccessManagement from '@/components/AccessManagement.vue';
import AppLayout from '@/components/AppLayout.vue';
import DeleteButton from '@/components/DeleteButton.vue';
import LoadError from '@/components/LoadError.vue';
import NameVisibilityForm, { type NameVisibilityPayload } from '@/components/NameVisibilityForm.vue';
import ShareButton from '@/components/ShareButton.vue';
import WordGroupCard from '@/components/WordGroupCard.vue';
import WordGroupPickerDialog from '@/components/WordGroupPickerDialog.vue';
import { usePageTitle } from '@/composables/usePageTitle';
import { useToasts } from '@/composables/useToasts';
import { itemCrumb, useBreadcrumb } from '@/lib/breadcrumb';
import { secondaryButtonClass } from '@/lib/buttons';
import { cardGridItemClass } from '@/lib/cards';
import { inactiveSharingReason, isShareable, restrictsContributionsToMembers } from '@/lib/contributions';
import { intlLocale } from '@/lib/i18n';
import { listPanelClass, listPanelHeaderClass } from '@/lib/sections';
import { currentSiteVersion, moveToSiteVersionOf } from '@/lib/siteVersion';
import { useAuthStore } from '@/stores/auth';
import type { ValidationErrorResponse } from '@/types/api';
import type { AccessPurpose, GroupCollectionDetail, WordGroup } from '@/types/models';

/**
 * Edit page of a collection. The creator ("Manage") finds its settings, its groups, its sharing and its deletion; a
 * contributor ("Contribute") only adding groups and the groups they added (the others are on the collection page,
 * they cannot remove them), unless the creator gave them a full sharing: they then find every group. Groups are added
 * and removed from a dialog like the Explorer (`WordGroupPickerDialog`): one by one or from another collection, and
 * taken out again by clicking them, for the groups the user may remove.
 */
const route = useRoute();
const router = useRouter();
const { t } = useI18n();
const { showToast } = useToasts();
const auth = useAuthStore();

const groupCollectionId = computed(() => String(route.params.id));

const groupCollection = ref<GroupCollectionDetail | null>(null);
const status = ref<'loading' | 'loaded' | 'not-found' | 'failed'>('loading');
const isSavingGroups = ref(false);

const isCreator = computed(() => groupCollection.value?.can.update ?? false);
/** The creator and the members with a full sharing manage every group; other contributors only those they added. */
const managesEveryGroup = computed(() => groupCollection.value?.can.manage_contributions ?? false);
const canEdit = computed(
    () => groupCollection.value !== null && (groupCollection.value.can.update || groupCollection.value.can.add_word_group),
);
const title = computed(() => (isCreator.value ? t('groupCollections.edit.title.manage') : t('groupCollections.edit.title.contribute')));
useBreadcrumb(
    () => (groupCollection.value ? title.value : null),
    () => (groupCollection.value ? itemCrumb('group-collections.show', groupCollection.value.id, groupCollection.value.name) : null),
);
usePageTitle(() =>
    groupCollection.value ? t('groupCollections.edit.pageTitle', { title: title.value, name: groupCollection.value.name }) : null,
);

/** Every visible group is offered to the creator and full members, only the ones they added to a contributor. */
const listedWordGroups = computed(() => {
    const wordGroups = groupCollection.value?.word_groups ?? [];

    return managesEveryGroup.value ? wordGroups : wordGroups.filter((wordGroup) => wordGroup.added_by?.id === auth.user?.id);
});

/** Groups already in the collection, shown as added in the dialog. */
const wordGroupIds = computed(() => groupCollection.value?.word_groups.map((wordGroup) => wordGroup.id) ?? []);

const accessPurpose = computed<AccessPurpose>(() =>
    groupCollection.value && restrictsContributionsToMembers(groupCollection.value) ? 'contribution' : 'access',
);

async function loadGroupCollection(): Promise<void> {
    try {
        groupCollection.value = await fetchGroupCollection(groupCollectionId.value);
        await moveToSiteVersionOf(router, groupCollection.value.language);
        status.value = 'loaded';
    } catch (error) {
        status.value = isAxiosError(error) && error.response?.status === 404 ? 'not-found' : 'failed';
    }
}

/** Settings being edited, saved or not: the "Sharing" section follows them before they are saved. */
const settingsDraft = ref<NameVisibilityPayload | null>(null);
const currentSettings = computed(() => settingsDraft.value ?? groupCollection.value);

/**
 * Whether the settings keep the collection shareable (private, or public and open to contributions from its members only):
 * "Invite" is offered. Making it public and open to everyone, or closed, hides it at once, even before saving.
 */
const isInvitationOffered = computed(
    () => (groupCollection.value?.can.share ?? false) && currentSettings.value !== null && isShareable(currentSettings.value),
);

/** Number of members, once `AccessManagement` loaded them: "Invite" is highlighted while there is none. */
const membersCount = ref<number | null>(null);

/**
 * "Sharing" is shown to the creator while the collection is shareable, and otherwise as long as it has members, to manage
 * (or revoke) them. `AccessManagement` stays mounted meanwhile, to count them.
 */
const isSharingShown = computed(() => isInvitationOffered.value || (membersCount.value ?? 0) > 0);

/** When the new settings make the collection shareable, the confirmation invites to send the invitation link. */
async function saveGroupCollection(payload: NameVisibilityPayload): Promise<string | void> {
    const couldShare = groupCollection.value?.can.share ?? false;
    await updateGroupCollection(groupCollectionId.value, payload);
    await loadGroupCollection();

    return !couldShare && groupCollection.value?.can.share ? t('editing.doneInvite.groupCollection') : undefined;
}

/** Error of a 422 response, or a generic message. */
function groupChangeErrorMessage(error: unknown): string {
    return isAxiosError<ValidationErrorResponse>(error) && error.response?.status === 422
        ? error.response.data.message
        : t('common.unexpectedError');
}

const isPickerOpen = ref(false);
/** Draft selection edited inside the dialog until the user clicks "Save". */
const draftWordGroups = ref<WordGroup[]>([]);
const draftWordGroupIds = computed(() => draftWordGroups.value.map((wordGroup) => wordGroup.id));
/** Groups of the collection the user may not remove, shown as added but locked in the dialog. */
const lockedWordGroupIds = computed(
    () => groupCollection.value?.word_groups.filter((wordGroup) => !wordGroup.can.remove_from_collection).map((wordGroup) => wordGroup.id) ?? [],
);
const pickerSummary = computed(() => {
    const count = draftWordGroups.value.length;

    return t('wordGroups.count', { n: new Intl.NumberFormat(intlLocale()).format(count) }, count);
});

watch(isPickerOpen, (open) => {
    if (open) {
        draftWordGroups.value = [...(groupCollection.value?.word_groups ?? [])];
    }
});

/** Selects or unselects a group in the draft without saving it to the collection yet. */
function toggleDraftWordGroup(wordGroup: WordGroup): void {
    if (draftWordGroupIds.value.includes(wordGroup.id)) {
        draftWordGroups.value = draftWordGroups.value.filter((item) => item.id !== wordGroup.id);
    } else {
        draftWordGroups.value = [...draftWordGroups.value, wordGroup];
    }
}

/** Selects all missing groups from an opened collection in the draft without saving them yet. */
function addDraftWordGroups(wordGroups: WordGroup[]): void {
    const toAdd = wordGroups.filter((wordGroup) => !draftWordGroupIds.value.includes(wordGroup.id));
    if (toAdd.length === 0) {
        return;
    }
    draftWordGroups.value = [...draftWordGroups.value, ...toAdd];
}

/**
 * Applies the draft additions and removals to the collection, reloads it once, and closes the dialog on success.
 */
async function saveWordGroupChanges(): Promise<void> {
    if (isSavingGroups.value) {
        return;
    }
    const initialIds = wordGroupIds.value;
    const toAdd = draftWordGroups.value.filter((wordGroup) => !initialIds.includes(wordGroup.id));
    const toRemoveIds = initialIds.filter((id) => !draftWordGroupIds.value.includes(id));

    if (toAdd.length === 0 && toRemoveIds.length === 0) {
        isPickerOpen.value = false;
        return;
    }

    isSavingGroups.value = true;
    let addedCount = 0;
    let removedCount = 0;
    let hasError = false;

    try {
        if (toRemoveIds.length > 0) {
            await detachWordGroups(groupCollectionId.value, toRemoveIds);
            removedCount = toRemoveIds.length;
        }
        for (const wordGroup of toAdd) {
            await attachWordGroup(groupCollectionId.value, wordGroup.id);
            addedCount++;
        }
    } catch (error) {
        hasError = true;
        showToast(groupChangeErrorMessage(error), 'error', 6000);
    } finally {
        await loadGroupCollection();
        isSavingGroups.value = false;
    }

    if (removedCount > 0) {
        showToast(t('groupCollections.show.removal.done', removedCount));
    }
    if (addedCount === 1 && toAdd.length === 1) {
        const [wordGroup] = toAdd as [WordGroup];
        showToast(
            t(wordGroup.visibility === 'private' ? 'groupCollections.show.addition.donePrivate' : 'groupCollections.show.addition.done', {
                name: wordGroup.name,
            }),
        );
    } else if (addedCount > 0) {
        showToast(t('groupCollections.edit.groupsAdded', { n: addedCount }, addedCount));
    }

    if (!hasError) {
        isPickerOpen.value = false;
    }
}

watch(
    [groupCollectionId, currentSiteVersion],
    () => {
        status.value = 'loading';
        void loadGroupCollection();
    },
    { immediate: true },
);

const sectionClass = `mt-6 ${listPanelClass}`;
const headingClass = 'text-lg font-semibold';
</script>

<template>
    <AppLayout>

        <p v-if="status === 'loading'" class="mt-4 text-zinc-500 dark:text-zinc-400">{{ $t('common.loading') }}</p>

        <div v-else-if="status === 'not-found'" class="mt-4">
            <h1 class="text-2xl font-semibold">{{ $t('groupCollections.show.notFound.title') }}</h1>
            <p class="mt-2 text-zinc-500 dark:text-zinc-400">{{ $t('groupCollections.show.notFound.description') }}</p>
        </div>

        <LoadError v-else-if="status === 'failed'" class="mt-4" :message="$t('groupCollections.show.loadFailed')" @retry="loadGroupCollection" />

        <template v-else-if="groupCollection">
            <h1 class="text-2xl font-semibold">{{ title }}</h1>

            <p v-if="!canEdit" class="mt-4 text-zinc-500 dark:text-zinc-400">{{ $t('groupCollections.edit.forbidden') }}</p>

            <template v-else>
                <section v-if="isCreator" :class="sectionClass" aria-labelledby="settings-heading">
                    <div :class="listPanelHeaderClass">
                        <h2 id="settings-heading" :class="headingClass">{{ $t('groupCollections.edit.sections.settings') }}</h2>
                    </div>
                    <NameVisibilityForm
                        :key="groupCollection.id"
                        class="mt-4"
                        :initial="{
                            name: groupCollection.name,
                            visibility: groupCollection.visibility,
                            accepts_contributions: groupCollection.accepts_contributions,
                            contributions_members_only: groupCollection.contributions_members_only,
                        }"
                        kind="group-collections"
                        :name-label="$t('groupCollections.fields.name')"
                        :save="saveGroupCollection"
                        @change="settingsDraft = $event"
                    />
                </section>

                <section
                    v-if="groupCollection.can.manage_access"
                    v-show="isSharingShown"
                    :class="sectionClass"
                    aria-labelledby="sharing-heading"
                >
                    <div :class="listPanelHeaderClass">
                        <h2 id="sharing-heading" :class="headingClass">{{ $t('groupCollections.edit.sections.sharing') }}</h2>
                        <ShareButton
                            v-if="isInvitationOffered"
                            kind="group-collections"
                            :id="groupCollection.id"
                            :purpose="accessPurpose"
                            :prominent="membersCount === 0"
                        />
                    </div>
                    <AccessManagement
                        class="mt-4"
                        kind="group-collections"
                        :id="groupCollection.id"
                        :purpose="accessPurpose"
                        :inactive-reason="currentSettings ? inactiveSharingReason(currentSettings) : null"
                        @members-count="membersCount = $event"
                    />
                </section>

                <section :class="sectionClass" aria-labelledby="groups-heading">
                    <div :class="[listPanelHeaderClass, 'flex flex-wrap items-center justify-between gap-x-4 gap-y-2']">
                        <h2 id="groups-heading" :class="headingClass">
                            {{ managesEveryGroup ? $t('groupCollections.edit.sections.groups') : $t('groupCollections.edit.sections.ownGroups') }}
                            <span class="font-normal text-zinc-500 dark:text-zinc-400">({{ listedWordGroups.length }})</span>
                        </h2>
                        <button
                            v-if="groupCollection.can.add_word_group"
                            type="button"
                            :class="secondaryButtonClass"
                            aria-haspopup="dialog"
                            @click="isPickerOpen = true"
                        >
                            <AppIcon :name="listedWordGroups.length === 0 ? 'plus' : 'manage'" />
                            {{ listedWordGroups.length === 0 ? $t('groupCollections.edit.addGroups') : $t('groupCollections.edit.manageGroups') }}
                        </button>
                    </div>

                    <template v-if="groupCollection.can.add_word_group">
                        <WordGroupPickerDialog
                            v-model:open="isPickerOpen"
                            :title="$t('groupCollections.edit.pickerTitle')"
                            :language="groupCollection.language"
                            :selected-ids="draftWordGroupIds"
                            :selected-groups="draftWordGroups"
                            :pending-ids="[]"
                            :summary="pickerSummary"
                            :locked-ids="lockedWordGroupIds"
                            :excluded-collection-id="groupCollection.id"
                            is-confirmable
                            :is-saving="isSavingGroups"
                            @toggle="toggleDraftWordGroup"
                            @add-all="addDraftWordGroups"
                            @save="saveWordGroupChanges"
                        />
                    </template>

                    <p
                        v-if="listedWordGroups.length === 0"
                        class="mt-6 rounded-xl border border-dashed border-zinc-300 dark:border-zinc-700 p-8 text-center text-zinc-500 dark:text-zinc-400"
                    >
                        {{ managesEveryGroup ? $t('groupCollections.show.empty') : $t('groupCollections.edit.noOwnGroups') }}
                    </p>

                    <ul
                        v-else
                        class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3"
                    >
                        <li v-for="wordGroup in listedWordGroups" :key="wordGroup.id" :class="cardGridItemClass">
                            <WordGroupCard :word-group="wordGroup" />
                        </li>
                    </ul>
                </section>

                <section v-if="groupCollection.can.delete" :class="sectionClass" aria-labelledby="deletion-heading">
                    <div :class="listPanelHeaderClass">
                        <h2 id="deletion-heading" :class="headingClass">{{ $t('groupCollections.edit.sections.deletion') }}</h2>
                    </div>
                    <p class="mt-4 text-sm text-zinc-500 dark:text-zinc-400">{{ $t('deletion.warning.groupCollection') }}</p>
                    <div class="mt-4 flex justify-end">
                        <DeleteButton kind="group-collections" :id="groupCollection.id" />
                    </div>
                </section>
            </template>
        </template>
    </AppLayout>
</template>
