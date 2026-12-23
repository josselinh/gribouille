<script setup lang="ts">
import { watch } from 'vue';
import { RouterView } from 'vue-router';
import ImpersonationBanner from '@/components/ImpersonationBanner.vue';
import NavigationProgress from '@/components/NavigationProgress.vue';
import ToastStack from '@/components/ToastStack.vue';
import { useAuthStore } from '@/stores/auth';
import { useNotificationsStore } from '@/stores/notifications';

const auth = useAuthStore();
const notifications = useNotificationsStore();

/* The notifications of a verified user are followed from login to logout. */
watch(
    () => (auth.isVerified ? (auth.user?.id ?? null) : null),
    (userId) => (userId ? notifications.start(userId) : notifications.stop()),
    { immediate: true },
);
</script>

<template>
    <NavigationProgress />
    <ImpersonationBanner />
    <RouterView />
    <ToastStack />
</template>
