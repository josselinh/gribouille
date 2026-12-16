<script setup lang="ts">
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import AccountNav from '@/components/AccountNav.vue';
import AppLayout from '@/components/AppLayout.vue';
import FormField from '@/components/FormField.vue';
import GoogleButton from '@/components/GoogleButton.vue';
import SavedIndicator from '@/components/SavedIndicator.vue';
import { useForm } from '@/composables/useForm';
import { useGoogleAuthResult } from '@/composables/useGoogleAuthResult';
import { usePageTitle } from '@/composables/usePageTitle';
import { useSavedFeedback } from '@/composables/useSavedFeedback';
import { useToasts } from '@/composables/useToasts';
import { primaryButtonClass, secondaryButtonClass } from '@/lib/buttons';
import { listPanelClass } from '@/lib/sections';
import { useAuthStore } from '@/stores/auth';


const auth = useAuthStore();
const { showToast } = useToasts();
const { t } = useI18n();
usePageTitle(() => t('profile.security.title'));

/** A user who signed up with Google has no password: they set one without giving the current one. */
const hasPassword = computed(() => auth.user?.has_password ?? true);
const passwordForm = useForm({ current_password: '', password: '', password_confirmation: '' });

const { isSaved: isPasswordSaved, showSaved: showPasswordSaved } = useSavedFeedback();
const passwordSavedLabel = ref<string | undefined>(undefined);

async function savePassword(): Promise<void> {
    const wasSet = !hasPassword.value;
    const isSuccessful = await passwordForm.submit(({ current_password, ...data }) =>
        auth.updatePassword(wasSet ? data : { current_password, ...data }),
    );
    passwordForm.reset();

    if (isSuccessful) {
        passwordSavedLabel.value = t(wasSet ? 'profile.password.created' : 'profile.password.saved');
        showPasswordSaved();
    }
}

/** Back from Google after linking the account, or failing to. */
const googleResult = useGoogleAuthResult();
if (googleResult.isLinked) {
    showToast(t('profile.google.linked'));
}
const googleError = ref(googleResult.error);
const isUnlinking = ref(false);

async function unlinkGoogle(): Promise<void> {
    isUnlinking.value = true;
    googleError.value = null;
    try {
        await auth.unlinkGoogle();
        showToast(t('profile.google.unlinked'));
    } catch {
        googleError.value = t('profile.google.unlinkFailed');
    } finally {
        isUnlinking.value = false;
    }
}


/** Panels like the sections of the edit pages, spanning the width of phones. */
const sectionClass = `mt-6 ${listPanelClass}`;
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-semibold">{{ $t('profile.security.title') }}</h1>
            <AccountNav class="mt-4" />

            <section :class="sectionClass" aria-labelledby="password-title">
                <h2 id="password-title" class="text-lg font-semibold">{{ $t('auth.fields.password') }}</h2>
                <p v-if="!hasPassword" class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">{{ $t('profile.password.noneYet') }}</p>
                <form class="mt-4 space-y-4" novalidate @submit.prevent="savePassword">
                    <FormField
                        v-if="hasPassword"
                        id="current-password"
                        v-model="passwordForm.data.current_password"
                        :label="$t('profile.password.current')"
                        type="password"
                        autocomplete="current-password"
                        :error="passwordForm.errors.value.current_password"
                        required
                    />
                    <FormField
                        id="new-password"
                        v-model="passwordForm.data.password"
                        :label="$t('auth.fields.newPassword')"
                        type="password"
                        autocomplete="new-password"
                        :error="passwordForm.errors.value.password"
                        required
                    />
                    <FormField
                        id="new-password-confirmation"
                        v-model="passwordForm.data.password_confirmation"
                        :label="$t('profile.password.confirmation')"
                        type="password"
                        autocomplete="new-password"
                        :error="passwordForm.errors.value.password_confirmation"
                        required
                    />
                    <div class="flex items-center justify-end gap-3">
                        <SavedIndicator :visible="isPasswordSaved" :label="passwordSavedLabel" />
                        <button type="submit" :disabled="passwordForm.isProcessing.value" :class="primaryButtonClass">
                            {{ $t(hasPassword ? 'profile.password.submit' : 'profile.password.create') }}
                        </button>
                    </div>
                </form>
            </section>

            <section :class="sectionClass" aria-labelledby="google-title">
                <h2 id="google-title" class="text-lg font-semibold">{{ $t('profile.google.title') }}</h2>
                <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
                    {{ $t(auth.user?.has_google ? 'profile.google.isLinked' : 'profile.google.description') }}
                </p>
                <p v-if="googleError" role="alert" class="mt-4 rounded-lg bg-red-50 dark:bg-red-950/40 px-3 py-2 text-sm text-red-700 dark:text-red-400">{{ googleError }}</p>
                <div class="mt-4">
                    <template v-if="auth.user?.has_google">
                        <p v-if="!hasPassword" class="mb-3 text-sm text-zinc-500 dark:text-zinc-400">{{ $t('profile.google.needsPassword') }}</p>
                        <div class="flex justify-end">
                            <button
                                type="button"
                                :disabled="!hasPassword || isUnlinking"
                                :class="secondaryButtonClass"
                                @click="unlinkGoogle"
                            >
                                {{ $t('profile.google.unlink') }}
                            </button>
                        </div>
                    </template>
                    <GoogleButton v-else :label="$t('profile.google.link')" />
                </div>
            </section>
        </div>
    </AppLayout>
</template>
