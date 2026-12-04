<script setup lang="ts">
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import AccountNav from '@/components/AccountNav.vue';
import AppLayout from '@/components/AppLayout.vue';
import { useLocaleChoice } from '@/composables/useLocaleChoice';
import { usePageTitle } from '@/composables/usePageTitle';
import { useToasts } from '@/composables/useToasts';
import { CONTENT_LOCALES } from '@/lib/contentLanguage';
import { LOCALES } from '@/lib/i18n';
import { useAuthStore } from '@/stores/auth';
import type { Locale } from '@/types/models';

/**
 * The user's preferences, each saved as soon as it changes (optimistic, reverted on failure): the interface's
 * language, applied at once, and the language of the lists they browse. The theme and the style are chosen from the
 * navigation menu (still saved on the account); the emails have their own page.
 */
const auth = useAuthStore();
const { showToast } = useToasts();
const { t } = useI18n();
usePageTitle(() => t('profile.preferences.title'));
const { locale, changeLocale } = useLocaleChoice();

const contentLocale = ref<Locale>(auth.user?.content_locale ?? 'en');

async function changeContentLocale(newLocale: Locale): Promise<void> {
    const previousLocale = contentLocale.value;
    contentLocale.value = newLocale;
    try {
        await auth.updatePreferences({ content_locale: newLocale });
        showToast(t('profile.preferences.saved'));
    } catch {
        contentLocale.value = previousLocale;
        showToast(t('profile.preferences.failed'), 'error');
    }
}
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-semibold">{{ $t('profile.preferences.title') }}</h1>
            <AccountNav class="mt-4" />

            <section class="mt-6 rounded-xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 p-6 shadow-sm" aria-labelledby="language-title">
                <h2 id="language-title" class="text-lg font-semibold">{{ $t('profile.preferences.language.title') }}</h2>
                <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">{{ $t('profile.preferences.language.description') }}</p>
                <div class="mt-4 grid gap-2 sm:grid-cols-3" role="radiogroup" aria-labelledby="language-title">
                    <label
                        v-for="choice in LOCALES"
                        :key="choice"
                        :lang="choice"
                        class="flex cursor-pointer items-center gap-3 rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-900 p-3 has-checked:border-brand-500 dark:has-checked:border-brand-400 has-checked:bg-brand-50 dark:has-checked:bg-brand-950"
                    >
                        <input type="radio" name="locale" :value="choice" :checked="locale === choice" @change="changeLocale(choice)" />
                        <span class="text-sm font-medium">{{ $t(`layout.locales.${choice}`) }}</span>
                    </label>
                </div>
            </section>

            <section class="mt-6 rounded-xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 p-6 shadow-sm" aria-labelledby="content-language-title">
                <h2 id="content-language-title" class="text-lg font-semibold">{{ $t('languages.preference.title') }}</h2>
                <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">{{ $t('languages.preference.description') }}</p>
                <div class="mt-4 grid gap-2 sm:grid-cols-2" role="radiogroup" aria-labelledby="content-language-title">
                    <label
                        v-for="choice in CONTENT_LOCALES"
                        :key="choice"
                        class="flex cursor-pointer items-center gap-3 rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-900 p-3 has-checked:border-brand-500 dark:has-checked:border-brand-400 has-checked:bg-brand-50 dark:has-checked:bg-brand-950"
                    >
                        <input type="radio" name="content-locale" :value="choice" :checked="contentLocale === choice" @change="changeContentLocale(choice)" />
                        <span class="text-sm font-medium">{{ $t(`languages.names.${choice}`) }}</span>
                    </label>
                </div>
            </section>
        </div>
    </AppLayout>
</template>
