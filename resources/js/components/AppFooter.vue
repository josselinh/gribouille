<script setup lang="ts">
import { RouterLink, useRoute } from 'vue-router';
import { ISSUES_URL, REPOSITORY_URL } from '@/lib/project';
import { currentSiteVersion, rememberSiteVersionChoice, SITE_VERSIONS, siteVersionLinkFrom } from '@/lib/siteVersion';

/**
 * Footer of every page: the project's links and the privacy policy, then the versions of the site (`@/lib/siteVersion`), each leading to its
 * home page, named in its own language. The interface’s language is chosen in the appearance menu (`AppearanceMenu`).
 */
const route = useRoute();
</script>

<template>
    <footer class="px-4 py-6 text-center text-xs text-zinc-500 dark:text-zinc-400">
        <p class="flex flex-wrap items-center justify-center gap-x-2 gap-y-1">
            <span>{{ $t('layout.footer.license') }}</span>
            <span aria-hidden="true">·</span>
            <a :href="REPOSITORY_URL" target="_blank" rel="noopener" class="inline-block py-1 underline-offset-2 hover:text-zinc-900 dark:hover:text-zinc-100 hover:underline">
                {{ $t('layout.footer.sourceCode') }}
            </a>
            <span aria-hidden="true">·</span>
            <a
                :href="ISSUES_URL"
                target="_blank"
                rel="noopener"
                class="inline-block py-1 underline-offset-2 hover:text-zinc-900 dark:hover:text-zinc-100 hover:underline"
            >
                {{ $t('layout.footer.reportIssue') }}
            </a>
            <span aria-hidden="true">·</span>
            <RouterLink :to="{ name: 'privacy' }" class="inline-block py-1 underline-offset-2 hover:text-zinc-900 dark:hover:text-zinc-100 hover:underline">
                {{ $t('layout.footer.privacy') }}
            </RouterLink>
        </p>
        <p class="mt-1">{{ $t('layout.footer.notAffiliated') }}</p>
        <nav class="mt-3 flex items-center justify-center gap-1" :aria-label="$t('layout.footer.siteVersions')">
            <RouterLink
                v-for="version in SITE_VERSIONS"
                :key="version"
                :to="siteVersionLinkFrom(route, version)"
                :lang="version"
                :hreflang="version"
                :aria-current="currentSiteVersion() === version ? 'page' : undefined"
                @click="rememberSiteVersionChoice"
                class="rounded-md px-2 py-1 focus-visible:outline-2 focus-visible:outline-brand-600 dark:focus-visible:outline-brand-400"
                :class="
                    currentSiteVersion() === version
                        ? 'bg-brand-50 font-medium text-brand-700 dark:bg-brand-950 dark:text-brand-300'
                        : 'hover:text-zinc-900 dark:hover:text-zinc-100'
                "
            >
                {{ $t(`layout.locales.${version}`) }}
            </RouterLink>
        </nav>
    </footer>
</template>
