<script setup lang="ts">
import AppBreadcrumb from '@/components/AppBreadcrumb.vue';
import AppFooter from '@/components/AppFooter.vue';
import AppHeader from '@/components/AppHeader.vue';
import SiteVersionSuggestion from '@/components/SiteVersionSuggestion.vue';

/**
 * The page of the application: the header (`AppHeader`), the suggestion of another version of the site under it, the
 * content, and the footer.
 */
</script>

<template>
    <div class="flex min-h-screen flex-col">
        <AppHeader />
        <SiteVersionSuggestion />
        <main class="mx-auto w-full max-w-5xl flex-1 px-4 py-8">
            <AppBreadcrumb class="-mt-6 mb-2" />
            <slot />
        </main>
        <AppFooter />
    </div>
</template>
