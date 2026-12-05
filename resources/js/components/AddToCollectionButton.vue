<script setup lang="ts">
import { isAxiosError } from 'axios';
import { computed, ref, shallowRef, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { attachWordGroup } from '@/api/groupCollections';
import { fetchCollectionTarget } from '@/api/wordGroups';
import AppIcon from '@/components/AppIcon.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import { labelHiddenOnPhonesClass, secondaryButtonClass } from '@/lib/buttons';
import GroupCollectionPickerDialog from '@/components/GroupCollectionPickerDialog.vue';
import { useToasts } from '@/composables/useToasts';
import { rememberedTargetCollection, rememberTargetCollection } from '@/lib/targetCollection';
import { useAuthStore } from '@/stores/auth';
import type { ValidationErrorResponse } from '@/types/api';
import type { GroupCollection, WordGroup } from '@/types/models';

/**
 * "Add to a collection" button of a group page, for logged-in users. A dialog like the Explorer
 * (`GroupCollectionPickerDialog`) picks one of the collections the user can add the group to; the chosen one is
 * remembered on this device, so that the next group pages offer "Add to “X”" (confirmed in a dialog), followed by a
 * "▾" button opening the picker.
 * The remembered collection is checked on each page: when it cannot receive this group (other language, already in it,
 * rights lost), the button falls back to the picker.
 */
const props = defineProps<{
    wordGroup: Pick<WordGroup, 'id' | 'name' | 'language' | 'visibility'>;
}>();

const auth = useAuthStore();
const { showToast } = useToasts();
const { t } = useI18n();

/** The remembered collection, when the group can be added to it. */
const rememberedTarget = ref<GroupCollection | null>(null);

async function loadRememberedTarget(): Promise<void> {
    rememberedTarget.value = null;
    const userId = auth.user?.id;
    const groupCollectionId = userId ? rememberedTargetCollection(userId) : null;
    if (!groupCollectionId) {
        return;
    }
    try {
        const target = await fetchCollectionTarget(props.wordGroup.id, groupCollectionId);
        rememberedTarget.value = target && !target.contains_word_group ? target : null;
    } catch {
        // The picker stays available.
    }
}

watch(() => props.wordGroup.id, loadRememberedTarget, { immediate: true });

const isAdding = ref(false);
const error = ref<string | null>(null);

/** Adds the group, remembers the collection for the next groups and confirms it in a notification. */
async function add(collection: GroupCollection): Promise<boolean> {
    isAdding.value = true;
    error.value = null;
    try {
        await attachWordGroup(collection.id, props.wordGroup.id);
        if (auth.user) {
            rememberTargetCollection(auth.user.id, collection.id);
        }
        rememberedTarget.value = null;
        showToast(t('addToCollection.done', { name: collection.name }));

        return true;
    } catch (caughtError) {
        error.value =
            isAxiosError<ValidationErrorResponse>(caughtError) && caughtError.response?.status === 422
                ? caughtError.response.data.message
                : t('addToCollection.failed');

        return false;
    } finally {
        isAdding.value = false;
    }
}

/* Confirmation of the addition to the remembered collection (kept while the dialog closes). */
const isConfirming = ref(false);
const confirmedTarget = shallowRef<GroupCollection | null>(null);

function askConfirmation(): void {
    error.value = null;
    confirmedTarget.value = rememberedTarget.value;
    isConfirming.value = true;
}

const confirmationMessage = computed(() => {
    const message = t('addToCollection.confirmation.message', {
        group: props.wordGroup.name,
        collection: confirmedTarget.value?.name ?? '',
    });

    return props.wordGroup.visibility === 'private' ? `${message} ${t('addToCollection.privateHint')}` : message;
});

async function confirmAddition(): Promise<void> {
    if (confirmedTarget.value && (await add(confirmedTarget.value))) {
        isConfirming.value = false;
    }
}

/* The dialog choosing another collection. */
const isPicking = ref(false);

function openPicker(): void {
    error.value = null;
    isPicking.value = true;
}

async function addPicked(collection: GroupCollection): Promise<void> {
    if (await add(collection)) {
        isPicking.value = false;
    }
}
</script>

<template>
    <!-- Split in two when a collection is remembered: "Add to “X”" then "▾" opening the picker. -->
    <span v-if="rememberedTarget" class="inline-flex min-w-0">
        <button
            type="button"
            class="min-w-0 rounded-r-none"
            :class="secondaryButtonClass"
            aria-haspopup="dialog"
            @click="askConfirmation"
        >
            <AppIcon name="add-to-collection" />
            <span class="truncate sm:max-w-56" :class="labelHiddenOnPhonesClass">{{ $t('addToCollection.buttonTo', { name: rememberedTarget.name }) }}</span>
        </button>
        <button
            type="button"
            class="-ml-px rounded-l-none px-3"
            :class="secondaryButtonClass"
            aria-haspopup="dialog"
            :aria-label="$t('addToCollection.chooseAnother')"
            :title="$t('addToCollection.chooseAnother')"
            @click="openPicker"
        >
            <span aria-hidden="true">▾</span>
        </button>
    </span>
    <button
        v-else
        type="button"
        :class="secondaryButtonClass"
        aria-haspopup="dialog"
        @click="openPicker"
    >
        <AppIcon name="add-to-collection" />
        <span :class="labelHiddenOnPhonesClass">{{ $t('addToCollection.button') }}</span>
    </button>

    <ConfirmDialog
        v-model:open="isConfirming"
        tone="primary"
        :title="$t('addToCollection.confirmation.title', { name: confirmedTarget?.name ?? '' })"
        :message="confirmationMessage"
        :confirm-label="$t('addToCollection.picker.submit')"
        :processing-label="$t('addToCollection.processing')"
        :is-processing="isAdding"
        :error="error"
        @confirm="confirmAddition"
    />

    <GroupCollectionPickerDialog
        v-model:open="isPicking"
        :word-group="wordGroup"
        :is-processing="isAdding"
        :error="error"
        @submit="addPicked"
    />
</template>
