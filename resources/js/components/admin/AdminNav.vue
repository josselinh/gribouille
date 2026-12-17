<script setup lang="ts">
import { nextTick, onMounted, useTemplateRef, watch } from 'vue';
import { RouterLink, useRoute } from 'vue-router';

/** Tabs between administration sections, structured like `AccountNav` so new sections can be added easily. */
const tabs = [
    { name: 'admin.dashboard', label: 'admin.nav.dashboard' },
    { name: 'admin.online', label: 'admin.nav.online' },
    { name: 'admin.users', label: 'admin.nav.users' },
    { name: 'admin.reports', label: 'admin.nav.reports' },
    { name: 'admin.exclusions', label: 'admin.nav.exclusions' },
] as const;

const route = useRoute();
const nav = useTemplateRef<HTMLElement>('nav');

function showCurrent(): void {
    const element = nav.value;
    const current = element?.querySelector<HTMLElement>('[aria-current="page"]');
    if (!element || !current) {
        return;
    }
    const currentEnd = current.offsetLeft + current.offsetWidth;
    if (currentEnd > element.scrollLeft + element.clientWidth) {
        element.scrollLeft = currentEnd - element.clientWidth;
    } else if (current.offsetLeft < element.scrollLeft) {
        element.scrollLeft = current.offsetLeft;
    }
}

onMounted(showCurrent);
watch(() => route.fullPath, () => nextTick(showCurrent));
</script>

<template>
    <nav ref="nav" :aria-label="$t('admin.nav.label')" class="relative overflow-x-auto overflow-y-hidden [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
        <ul class="flex w-max min-w-full gap-1 border-b border-zinc-200 dark:border-zinc-800">
            <li v-for="tab in tabs" :key="tab.name" class="shrink-0">
                <RouterLink
                    :to="{ name: tab.name }"
                    class="-mb-px block border-b-2 border-transparent px-3 py-2 text-sm whitespace-nowrap text-zinc-600 dark:text-zinc-400 hover:text-brand-700 dark:hover:text-brand-300 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-brand-600 dark:focus-visible:outline-brand-400 aria-[current=page]:border-brand-600 dark:aria-[current=page]:border-brand-400 aria-[current=page]:font-medium aria-[current=page]:text-brand-700 dark:aria-[current=page]:text-brand-300"
                >
                    {{ $t(tab.label) }}
                </RouterLink>
            </li>
        </ul>
    </nav>
</template>
