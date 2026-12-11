<script setup lang="ts">
import { isAxiosError } from 'axios';
import QRCode from 'qrcode';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { completePhoneLogin, startPhoneLogin } from '@/api/phoneLogin';
import { formatPhoneLoginCode } from '@/lib/phoneLogin';
import type { PhoneLoginRequest } from '@/types/models';

/**
 * The login page's way of logging in with a phone where the user is logged in (a TV, a computer): it shows the code of a
 * request as a QR code, which opens the confirmation page on the phone, and as text, with that page's address, then asks
 * every few seconds whether the phone confirmed it. A request that expired is replaced by a new one.
 */
const props = defineProps<{
    /** "Remember me" of the login page: whether the device stays logged in. */
    remember: boolean;
}>();

const emit = defineEmits<{
    /** The device is logged in. */
    loggedIn: [];
}>();

/** How often the device asks whether its request was confirmed. */
const POLL_INTERVAL_MS = 2000;

const router = useRouter();

const request = ref<PhoneLoginRequest | null>(null);
const qrCode = ref<string | null>(null);
const hasFailed = ref(false);
let pollTimer: number | undefined;
let isStopped = false;

/** The confirmation page, without the code, to be typed on the phone ("gribouille.app/link"). */
const pageAddress = computed(() => `${window.location.host}${router.resolve({ name: 'link-device' }).href}`);

function confirmationUrl(code: string): string {
    return `${window.location.origin}${router.resolve({ name: 'link-device', query: { code } }).href}`;
}

async function start(): Promise<void> {
    hasFailed.value = false;
    try {
        const started = await startPhoneLogin();
        qrCode.value = await QRCode.toDataURL(confirmationUrl(started.code), { margin: 1, width: 400 });
        request.value = started;
        schedulePoll();
    } catch {
        hasFailed.value = true;
    }
}

function schedulePoll(): void {
    if (!isStopped) {
        pollTimer = window.setTimeout(poll, POLL_INTERVAL_MS);
    }
}

async function poll(): Promise<void> {
    const current = request.value;
    if (current === null || isStopped) {
        return;
    }

    if (Date.parse(current.expires_at) <= Date.now()) {
        await start();

        return;
    }

    try {
        if ((await completePhoneLogin(current.secret, props.remember)) === 'confirmed') {
            emit('loggedIn');

            return;
        }
    } catch (error) {
        if (isAxiosError(error) && error.response?.status === 404) {
            await start();

            return;
        }
        // Another failure (network, too many requests): asks again later.
    }
    schedulePoll();
}

onMounted(start);
onBeforeUnmount(() => {
    isStopped = true;
    window.clearTimeout(pollTimer);
});
</script>

<template>
    <div class="space-y-4 text-center text-sm">
        <p v-if="hasFailed" role="alert" class="rounded-lg bg-red-50 dark:bg-red-950/40 px-3 py-2 text-red-700 dark:text-red-400">
            {{ $t('common.unexpectedError') }}
            <button type="button" class="ml-1 font-medium underline" @click="start">{{ $t('common.retry') }}</button>
        </p>
        <template v-else-if="request && qrCode">
            <p class="text-zinc-600 dark:text-zinc-300">{{ $t('auth.phoneLogin.scan') }}</p>
            <!-- On a white background in every theme, for the phone's camera. -->
            <img :src="qrCode" :alt="$t('auth.phoneLogin.qrCode')" class="mx-auto size-48 rounded-lg bg-white" />
            <i18n-t keypath="auth.phoneLogin.typeCode" tag="p" scope="global" class="text-zinc-600 dark:text-zinc-300">
                <template #address>
                    <span class="font-medium text-zinc-900 dark:text-zinc-100">{{ pageAddress }}</span>
                </template>
            </i18n-t>
            <p class="font-mono text-3xl font-semibold tracking-widest" :aria-label="request.code.split('').join(' ')">
                {{ formatPhoneLoginCode(request.code) }}
            </p>
            <p class="text-xs text-zinc-500 dark:text-zinc-400" aria-live="polite">{{ $t('auth.phoneLogin.waiting') }}</p>
        </template>
        <p v-else class="text-zinc-500 dark:text-zinc-400">{{ $t('common.loading') }}</p>
    </div>
</template>
