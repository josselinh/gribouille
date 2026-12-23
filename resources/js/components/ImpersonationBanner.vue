<script setup lang="ts">
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { useToasts } from '@/composables/useToasts';
import { useAuthStore } from '@/stores/auth';

const { t } = useI18n();
const auth = useAuthStore();
const router = useRouter();
const { showToast } = useToasts();

const isLeaving = ref(false);

async function leaveImpersonation(): Promise<void> {
    if (isLeaving.value) {
        return;
    }
    isLeaving.value = true;
    try {
        const targetUserId = await auth.stopImpersonating();
        showToast(t('admin.impersonation.endedToast'));
        await router.push(
            targetUserId ? { name: 'admin.users.show', params: { id: targetUserId } } : { name: 'admin.users' },
        );
    } catch {
        showToast(t('admin.impersonation.leaveFailed'));
    } finally {
        isLeaving.value = false;
    }
}
</script>

<template>
    <aside
        v-if="auth.isImpersonating && auth.user"
        class="border-b border-amber-300 bg-amber-100 text-sm text-amber-950 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100"
        role="status"
    >
        <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-center gap-3 px-4 py-2">
            <p class="font-medium">
                {{ $t('admin.impersonation.banner', { name: auth.user.name }) }}
            </p>
            <button
                type="button"
                :disabled="isLeaving"
                class="rounded-lg border border-amber-400 bg-white/80 px-3 py-1 text-xs font-semibold text-amber-950 transition hover:bg-white disabled:opacity-60 dark:border-amber-700 dark:bg-amber-900/60 dark:text-amber-50 dark:hover:bg-amber-900"
                @click="leaveImpersonation"
            >
                {{ $t('admin.impersonation.leave') }}
            </button>
        </div>
    </aside>
</template>
