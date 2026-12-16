<script setup lang="ts">
import { ref, watch } from 'vue';
import ContributionsField from '@/components/ContributionsField.vue';
import FormField from '@/components/FormField.vue';
import SavedIndicator from '@/components/SavedIndicator.vue';
import VisibilityField from '@/components/VisibilityField.vue';
import { useForm } from '@/composables/useForm';
import { useSavedFeedback } from '@/composables/useSavedFeedback';
import { primaryButtonClass, secondaryButtonClass } from '@/lib/buttons';
import type { FavoriteKind, Visibility } from '@/types/models';

export interface NameVisibilityPayload {
    name: string;
    visibility: Visibility;
    accepts_contributions: boolean;
    contributions_members_only: boolean;
}

/**
 * Settings form of a group or collection (name, visibility, contributions), saving confirmed in a notification.
 * With `cancelable`, a "Cancel" button emits `cancel`. Starts from `initial`, read when the form is mounted. Emits
 * `change` with the values being edited, saved or not, so that the page follows them (e.g. hides the sharing).
 */
const props = defineProps<{
    initial: NameVisibilityPayload;
    kind: FavoriteKind;
    /** Label of the name field, e.g. "Group name". */
    nameLabel: string;
    /**
     * Saves the changes; validation errors (422) are shown in the form. May return the message confirming the
     * saving, instead of the default one.
     */
    save: (payload: NameVisibilityPayload) => Promise<string | void>;
    cancelable?: boolean;
}>();

const emit = defineEmits<{
    saved: [];
    cancel: [];
    change: [payload: NameVisibilityPayload];
}>();

const { isSaved, showSaved } = useSavedFeedback();
const savedLabel = ref<string | undefined>(undefined);

const form = useForm<NameVisibilityPayload>({ ...props.initial });

watch(() => ({ ...form.data }), (payload) => emit('change', payload), { immediate: true });

async function submit(): Promise<void> {
    let message: string | undefined;
    const isOk = await form.submit(async (data) => {
        message = (await props.save({ ...data })) ?? undefined;
    });
    if (isOk) {
        savedLabel.value = message;
        showSaved();
        emit('saved');
    }
}
</script>

<template>
    <form class="space-y-4" novalidate @submit.prevent="submit" @keydown.esc="cancelable && emit('cancel')">
        <FormField id="edit-name" v-model="form.data.name" :label="nameLabel" :error="form.errors.value.name" required />
        <VisibilityField v-model="form.data.visibility" :error="form.errors.value.visibility" />
        <ContributionsField
            v-model="form.data.accepts_contributions"
            v-model:members-only="form.data.contributions_members_only"
            :kind="kind"
            :visibility="form.data.visibility"
            :error="form.errors.value.accepts_contributions"
            :members-only-error="form.errors.value.contributions_members_only"
        />
        <div class="flex items-center justify-end gap-3">
            <SavedIndicator :visible="isSaved" :label="savedLabel" class="mr-auto" />
            <button
                v-if="cancelable"
                type="button"
                :class="secondaryButtonClass"
                @click="emit('cancel')"
            >
                {{ $t('common.cancel') }}
            </button>
            <button
                type="submit"
                :disabled="form.isProcessing.value"
                :class="primaryButtonClass"
            >
                {{ $t('common.save') }}
            </button>
        </div>
    </form>
</template>
