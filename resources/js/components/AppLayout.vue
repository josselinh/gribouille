<script setup lang="ts">
import { useTemplateRef } from 'vue';
import AppBreadcrumb from '@/components/AppBreadcrumb.vue';
import AppFooter from '@/components/AppFooter.vue';
import AppHeader from '@/components/AppHeader.vue';
import ImminentGamesBanner from '@/components/ImminentGamesBanner.vue';
import SiteVersionSuggestion from '@/components/SiteVersionSuggestion.vue';

/**
 * The page of the application: the header (`AppHeader`), then one strip at most under it: the suggestion of another
 * version of the site, otherwise the games about to start; the content, and the footer.
 */
const siteVersionSuggestion = useTemplateRef('siteVersionSuggestion');
</script>

<template>
    <div class="flex min-h-screen flex-col">
        <AppHeader />
        <SiteVersionSuggestion ref="siteVersionSuggestion" />
        <ImminentGamesBanner v-if="!siteVersionSuggestion?.isShown" />
        <main class="mx-auto w-full max-w-5xl flex-1 px-4 py-8">
            <AppBreadcrumb class="-mt-6 mb-2" />
            <slot />
        </main>
        <AppFooter />
    </div>
</template>
