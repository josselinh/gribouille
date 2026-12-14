<script setup lang="ts">
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import AccountNav from '@/components/AccountNav.vue';
import AppLayout from '@/components/AppLayout.vue';
import { usePageTitle } from '@/composables/usePageTitle';
import { useToasts } from '@/composables/useToasts';
import { listPanelClass } from '@/lib/sections';
import { useAuthStore } from '@/stores/auth';
import type { EmailNotification } from '@/types/models';


/**
 * The emails the user receives, grouped by subject, each saved as soon as it changes (optimistic, reverted on failure).
 * Account emails (address confirmation, forgotten password) are always sent.
 */
const auth = useAuthStore();
const { showToast } = useToasts();
const { t } = useI18n();
usePageTitle(() => t('profile.preferences.emails.title'));

/** Emails grouped by subject, in the order they are listed. */
const emailSections: { title: string; notifications: EmailNotification[] }[] = [
    {
        title: 'profile.preferences.emails.accessRequests',
        notifications: ['word_group_access_requested', 'group_collection_access_requested', 'access_request_decided', 'share_type_changed'],
    },
    {
        title: 'profile.preferences.emails.favorites',
        notifications: ['word_group_favorited', 'group_collection_favorited'],
    },
    {
        title: 'profile.preferences.emails.games',
        notifications: ['game_alerts', 'game_reminders', 'game_joining', 'game_changes', 'game_organizing'],
    },
];

const emailNotifications = ref({ ...auth.user!.email_notifications });
const isSaving = ref(false);

async function toggleEmail(notification: EmailNotification, isWanted: boolean): Promise<void> {
    emailNotifications.value[notification] = isWanted;
    isSaving.value = true;
    try {
        await auth.updatePreferences({ email_notifications: { [notification]: isWanted } });
        showToast(t('profile.preferences.saved'));
    } catch {
        emailNotifications.value[notification] = !isWanted;
        showToast(t('profile.preferences.failed'), 'error');
    } finally {
        isSaving.value = false;
    }
}

/** Panels like the sections of the edit pages, spanning the width of phones. */
const sectionClass = `mt-6 ${listPanelClass}`;
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-semibold">{{ $t('profile.preferences.emails.title') }}</h1>
            <AccountNav class="mt-4" />

            <section :class="sectionClass" aria-labelledby="emails-title">
                <h2 id="emails-title" class="sr-only">{{ $t('profile.preferences.emails.title') }}</h2>
                <p class="text-sm text-zinc-600 dark:text-zinc-400">{{ $t('profile.preferences.emails.description') }}</p>
                <fieldset v-for="section in emailSections" :key="section.title" class="mt-5">
                    <legend class="text-sm font-medium">{{ $t(section.title) }}</legend>
                    <div class="mt-2 space-y-2">
                        <label v-for="notification in section.notifications" :key="notification" class="flex items-start gap-3 text-sm">
                            <input
                                type="checkbox"
                                class="mt-0.5"
                                :checked="emailNotifications[notification]"
                                :disabled="isSaving"
                                @change="toggleEmail(notification, ($event.target as HTMLInputElement).checked)"
                            />
                            <span>{{ $t(`profile.preferences.emails.${notification}`) }}</span>
                        </label>
                    </div>
                </fieldset>
            </section>
        </div>
    </AppLayout>
</template>
