<script setup lang="ts">
import AppLayout from '@/components/AppLayout.vue';
import { usePageTitle } from '@/composables/usePageTitle';

const props = defineProps<{
    title: string;
    description?: string;
}>();

/** The card's title is the page's: it names the browser tab of every authentication page. */
usePageTitle(() => props.title);
</script>

<template>
    <!-- Inside the site's layout, like every other page: the header already leads to the home page. -->
    <AppLayout>
        <div class="mx-auto w-full max-w-sm sm:py-8">
            <div class="rounded-xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 p-6 shadow-sm">
                <h1 class="text-xl font-semibold">{{ title }}</h1>
                <p v-if="description" class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">{{ description }}</p>
                <div class="mt-6">
                    <slot />
                </div>
            </div>
            <div class="mt-6 text-center text-sm text-zinc-500 dark:text-zinc-400">
                <slot name="footer" />
            </div>
        </div>
    </AppLayout>
</template>
