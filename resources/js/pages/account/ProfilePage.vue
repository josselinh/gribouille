<script setup lang="ts">
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import AccountNav from '@/components/AccountNav.vue';
import AppIcon, { type IconName } from '@/components/AppIcon.vue';
import AppLayout from '@/components/AppLayout.vue';
import FormField from '@/components/FormField.vue';
import ModalDialog from '@/components/ModalDialog.vue';
import SavedIndicator from '@/components/SavedIndicator.vue';
import { DRAWING_TOOLS_POSITIONS, useDrawingToolsPosition } from '@/composables/useDrawingToolsPosition';
import { useForm } from '@/composables/useForm';
import { usePageTitle } from '@/composables/usePageTitle';
import { useSavedFeedback } from '@/composables/useSavedFeedback';
import { primaryButtonClass, secondaryButtonClass } from '@/lib/buttons';
import { listPanelClass } from '@/lib/sections';
import { useAuthStore } from '@/stores/auth';
import type { DrawingToolsPosition } from '@/types/models';


const auth = useAuthStore();
const router = useRouter();
const { t } = useI18n();
const { isSaved: isProfileSaved, showSaved: showProfileSaved } = useSavedFeedback();
usePageTitle(() => t('profile.title'));
const { toolsPosition, changeToolsPosition } = useDrawingToolsPosition();

const TOOLS_POSITION_ICONS: Record<DrawingToolsPosition, IconName> = {
    right: 'tools-right',
    left: 'tools-left',
    split: 'tools-split',
};

const profileForm = useForm({ name: auth.user?.name ?? '', email: auth.user?.email ?? '' });

/** A new email address must be verified: the user is then sent to the verification page. */
async function saveProfile(): Promise<void> {
    const isSuccessful = await profileForm.submit((data) => auth.updateProfileInformation({ ...data }));

    if (!isSuccessful) {
        return;
    }
    if (!auth.isVerified) {
        await router.push({ name: 'verify-email' });

        return;
    }
    showProfileSaved();
}

const deletionForm = useForm({ password: '' });
const isConfirmingDeletion = ref(false);
const deletionError = ref<string | null>(null);

function askDeletionConfirmation(): void {
    deletionForm.reset();
    deletionForm.errors.value = {};
    deletionError.value = null;
    isConfirmingDeletion.value = true;
}

/** Once deleted, the user is logged out and sent to the login page with a confirmation. */
async function deleteAccount(): Promise<void> {
    deletionError.value = null;
    try {
        const isSuccessful = await deletionForm.submit((data) => auth.deleteAccount(data.password));
        if (!isSuccessful) {
            return;
        }
    } catch {
        deletionError.value = t('profile.deletion.failed');

        return;
    }
    isConfirmingDeletion.value = false;
    await router.push({ name: 'login', state: { status: t('profile.deletion.done') } });
}


/** Panels like the sections of the edit pages, spanning the width of phones. */
const sectionClass = `mt-6 ${listPanelClass}`;
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-semibold">{{ $t('profile.title') }}</h1>
            <AccountNav class="mt-4" />

            <section :class="sectionClass" aria-labelledby="profile-title">
                <h2 id="profile-title" class="text-lg font-semibold">{{ $t('profile.information.title') }}</h2>
                <form class="mt-4 space-y-4" novalidate @submit.prevent="saveProfile">
                    <FormField
                        id="profile-name"
                        v-model="profileForm.data.name"
                        :label="$t('auth.fields.name')"
                        autocomplete="nickname"
                        :error="profileForm.errors.value.name"
                        required
                    />
                    <div>
                        <FormField
                            id="profile-email"
                            v-model="profileForm.data.email"
                            :label="$t('auth.fields.email')"
                            type="email"
                            autocomplete="email"
                            :error="profileForm.errors.value.email"
                            required
                        />
                        <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
                            {{ $t('profile.information.emailHint') }}
                        </p>
                    </div>
                    <div class="flex items-center justify-end gap-3">
                        <SavedIndicator :visible="isProfileSaved" />
                        <button type="submit" :disabled="profileForm.isProcessing.value" :class="primaryButtonClass">{{ $t('common.save') }}</button>
                    </div>
                </form>
            </section>

            <section :class="sectionClass" aria-labelledby="drawing-preferences-title">
                <h2 id="drawing-preferences-title" class="text-lg font-semibold">{{ $t('profile.preferences.drawingToolsPosition.title') }}</h2>
                <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">
                    {{ $t('profile.preferences.drawingToolsPosition.description') }}
                </p>
                <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
                    <span id="drawing-tools-position-label" class="text-sm font-medium">{{ $t('profile.preferences.drawingToolsPosition.label') }}</span>
                    <div
                        role="radiogroup"
                        aria-labelledby="drawing-tools-position-label"
                        class="grid grid-cols-3 gap-1 rounded-lg bg-zinc-100 p-1 dark:bg-zinc-800"
                    >
                        <button
                            v-for="choice in DRAWING_TOOLS_POSITIONS"
                            :key="choice"
                            type="button"
                            role="radio"
                            :aria-checked="toolsPosition === choice"
                            class="inline-flex items-center justify-center gap-1.5 rounded-md px-3 py-1.5 text-sm font-medium transition-colors aria-checked:bg-white aria-checked:text-zinc-900 aria-checked:shadow-xs dark:aria-checked:bg-zinc-700 dark:aria-checked:text-zinc-100 text-zinc-600 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-zinc-100"
                            @click="changeToolsPosition(choice)"
                        >
                            <AppIcon :name="TOOLS_POSITION_ICONS[choice]" />
                            {{ $t(`profile.preferences.drawingToolsPosition.${choice}`) }}
                        </button>
                    </div>
                </div>
            </section>

            <section :class="sectionClass" aria-labelledby="delete-account-title">
                <h2 id="delete-account-title" class="text-lg font-semibold">{{ $t('profile.deletion.title') }}</h2>
                <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">
                    {{ $t('profile.deletion.description') }}
                </p>
                <div class="mt-4 flex justify-end">
                    <button
                        type="button"
                        class="rounded-lg border border-red-200 dark:border-red-900 bg-white dark:bg-zinc-900 px-4 py-2 text-sm font-medium text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-950/40"
                        @click="askDeletionConfirmation"
                    >
                        {{ $t('profile.deletion.title') }}
                    </button>
                </div>
            </section>
        </div>

        <ModalDialog
            v-model:open="isConfirmingDeletion"
            :title="$t('profile.deletion.confirmTitle')"
            role="alertdialog"
            :is-dismissible="!deletionForm.isProcessing.value"
        >
            <p>
                {{ $t('profile.deletion.confirmMessage') }}
            </p>
            <form id="delete-account-form" class="mt-4" novalidate @submit.prevent="deleteAccount">
                <FormField
                    v-if="auth.user?.has_password"
                    id="delete-account-password"
                    v-model="deletionForm.data.password"
                    :label="$t('profile.deletion.password')"
                    type="password"
                    autocomplete="current-password"
                    :error="deletionForm.errors.value.password"
                    required
                />
            </form>
            <p v-if="deletionError" role="alert" class="mt-3 text-red-600 dark:text-red-400">{{ deletionError }}</p>

            <template #actions>
                <button
                    type="button"
                    :disabled="deletionForm.isProcessing.value"
                    :class="[secondaryButtonClass, 'w-full sm:w-auto']"
                    @click="isConfirmingDeletion = false"
                >
                    {{ $t('common.cancel') }}
                </button>
                <button
                    type="submit"
                    form="delete-account-form"
                    :disabled="deletionForm.isProcessing.value"
                    class="w-full rounded-lg bg-red-600 px-4 py-2.5 text-sm font-medium text-white hover:bg-red-700 disabled:opacity-60 sm:w-auto sm:py-2"
                >
                    {{ deletionForm.isProcessing.value ? $t('deletion.processing') : $t('deletion.confirm') }}
                </button>
            </template>
        </ModalDialog>
    </AppLayout>
</template>
