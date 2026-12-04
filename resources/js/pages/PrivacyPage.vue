<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import AppLayout from '@/components/AppLayout.vue';
import { usePageTitle } from '@/composables/usePageTitle';
import { CONTACT_EMAIL } from '@/lib/project';

/**
 * The privacy policy, public and indexed: which data the site keeps, why, and how to delete it. Linked from the
 * footer and from Google's consent screen.
 */
const SECTIONS = ['data', 'google', 'use', 'sharing', 'cookies', 'retention', 'rights'] as const;

const { t } = useI18n();
usePageTitle(() => t('privacy.title'));
</script>

<template>
    <AppLayout>
        <article class="mx-auto max-w-2xl">
            <h1 class="text-2xl font-semibold">{{ $t('privacy.title') }}</h1>
            <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">{{ $t('privacy.updated') }}</p>
            <p class="mt-6 text-zinc-700 dark:text-zinc-300">{{ $t('privacy.intro') }}</p>

            <section v-for="section in SECTIONS" :key="section" class="mt-8" :aria-labelledby="`privacy-${section}`">
                <h2 :id="`privacy-${section}`" class="text-lg font-semibold">{{ $t(`privacy.sections.${section}.title`) }}</h2>
                <p class="mt-2 text-zinc-700 dark:text-zinc-300">{{ $t(`privacy.sections.${section}.body`) }}</p>
            </section>

            <p class="mt-8 text-zinc-700 dark:text-zinc-300">
                {{ $t('privacy.contact') }}
                <a :href="`mailto:${CONTACT_EMAIL}`" class="font-medium text-brand-700 dark:text-brand-300 underline hover:text-brand-800 dark:hover:text-brand-200">{{ CONTACT_EMAIL }}</a>
            </p>
        </article>
    </AppLayout>
</template>
