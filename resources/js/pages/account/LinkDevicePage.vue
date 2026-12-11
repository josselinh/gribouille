<script setup lang="ts">
import { isAxiosError } from 'axios';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';
import { confirmPhoneLogin, fetchPhoneLoginCode } from '@/api/phoneLogin';
import AuthCard from '@/components/AuthCard.vue';
import FormField from '@/components/FormField.vue';
import PrimaryButton from '@/components/PrimaryButton.vue';
import { secondaryButtonClass } from '@/lib/buttons';
import { formatPhoneLoginCode, normalizePhoneLoginCode } from '@/lib/phoneLogin';

/**
 * Logging a device (a TV, a computer) into the user's account from their phone: opened by the QR code its page
 * `/connect` shows (`?code=`), or from the account menu, where the user types the code it shows. The code is checked, then
 * confirmed after a warning, the device getting access to the whole account.
 */
const route = useRoute();
const router = useRouter();
const { t } = useI18n();

/** The page to open on the device ("gribouille.app/connect"). */
const connectAddress = computed(() => `${window.location.host}${router.resolve({ name: 'connect' }).href}`);

const typedCode = ref(typeof route.query.code === 'string' ? route.query.code : '');
/** The code checked, waiting for the confirmation. */
const code = ref<string | null>(null);
const step = ref<'entering' | 'confirming' | 'confirmed'>('entering');
const isProcessing = ref(false);
const error = ref<string | null>(null);

function errorMessage(caught: unknown): string {
    return t(isAxiosError(caught) && caught.response?.status === 404 ? 'auth.linkDevice.notFound' : 'common.unexpectedError');
}

async function check(): Promise<void> {
    const normalized = normalizePhoneLoginCode(typedCode.value);
    if (normalized === '') {
        error.value = t('auth.linkDevice.notFound');

        return;
    }

    isProcessing.value = true;
    error.value = null;
    try {
        code.value = (await fetchPhoneLoginCode(normalized)).code;
        step.value = 'confirming';
    } catch (caught) {
        error.value = errorMessage(caught);
    } finally {
        isProcessing.value = false;
    }
}

async function confirm(): Promise<void> {
    if (code.value === null) {
        return;
    }

    isProcessing.value = true;
    error.value = null;
    try {
        await confirmPhoneLogin(code.value);
        step.value = 'confirmed';
    } catch (caught) {
        error.value = errorMessage(caught);
    } finally {
        isProcessing.value = false;
    }
}

function cancel(): void {
    code.value = null;
    typedCode.value = '';
    error.value = null;
    step.value = 'entering';
}

if (typedCode.value !== '') {
    void check();
}
</script>

<template>
    <AuthCard :title="$t('auth.linkDevice.title')" :description="$t('auth.linkDevice.description', { address: connectAddress })">
        <p v-if="step === 'confirmed'" role="status" class="rounded-lg bg-green-50 dark:bg-green-950/40 px-3 py-2 text-sm text-green-700 dark:text-green-400">
            {{ $t('auth.linkDevice.confirmed') }}
        </p>

        <div v-else-if="step === 'confirming' && code" class="space-y-4">
            <p class="text-center font-mono text-3xl font-semibold tracking-widest" :aria-label="code.split('').join(' ')">
                {{ formatPhoneLoginCode(code) }}
            </p>
            <p class="rounded-lg bg-amber-50 dark:bg-amber-950/40 px-3 py-2 text-sm text-amber-800 dark:text-amber-300">
                {{ $t('auth.linkDevice.warning') }}
            </p>
            <p v-if="error" role="alert" class="text-sm text-red-600 dark:text-red-400">{{ error }}</p>
            <div class="flex flex-col gap-2">
                <PrimaryButton type="button" :is-loading="isProcessing" @click="confirm">{{ $t('auth.linkDevice.confirm') }}</PrimaryButton>
                <button type="button" :class="[secondaryButtonClass, 'w-full']" @click="cancel">{{ $t('common.cancel') }}</button>
            </div>
        </div>

        <form v-else class="space-y-4" novalidate @submit.prevent="check">
            <FormField
                id="code"
                v-model="typedCode"
                :label="$t('auth.linkDevice.code')"
                :hint="$t('auth.linkDevice.codeHint')"
                autocomplete="off"
                :error="error ?? undefined"
                required
            />
            <PrimaryButton :is-loading="isProcessing">{{ $t('auth.linkDevice.check') }}</PrimaryButton>
        </form>
    </AuthCard>
</template>
