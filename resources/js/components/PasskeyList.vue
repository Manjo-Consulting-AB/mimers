<script setup>
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { startRegistration } from '@simplewebauthn/browser';
import UiButton from './UiButton.vue';
import UiListRow from './UiListRow.vue';
import FormField from './FormField.vue';
import { useTranslations } from '../composables/useTranslations.js';
import { useRelativeDate } from '../composables/useRelativeDate.js';

/*
 * Passkeys på säkerhetssidan, issue 549 och [[ADR-0105 Passkeys]] § 1.
 * Listan är `passkeys` ur SecurityController: namn, `created_at` och
 * `last_used_at` — nyckelmaterialet når aldrig klienten.
 *
 * **Att lägga till är två anrop och en ceremoni.** `options` ger
 * alternativen (med en kod ur autentiseringsappen när kontot har TOTP),
 * `startRegistration()` ur `@simplewebauthn/browser` frågar enheten, och
 * svaret skickas till `passkeys` tillsammans med namnet. Servern svarar med
 * maskinläsbara koder (`error.code`), och det är vyn som väljer meningen.
 *
 * Byta namn och ta bort går som övriga radåtgärder och laddar om sidans
 * props när de är klara.
 */
const props = defineProps({
    passkeys: { type: Array, required: true },
    totpEnabled: { type: Boolean, default: false },
});

const MAX_PASSKEYS = 10;

const { t } = useTranslations();
const { eventDate } = useRelativeDate();

const adding = ref(false);
const name = ref('');
const code = ref('');
const pending = ref(false);
const errorCode = ref(null);
const renamingUlid = ref(null);
const renameValue = ref('');
const removingUlid = ref(null);

const supported = typeof window !== 'undefined' && typeof window.PublicKeyCredential !== 'undefined';
const atLimit = computed(() => props.passkeys.length >= MAX_PASSKEYS);

const errorMessage = computed(() => (errorCode.value === null
    ? ''
    : t(`settings.security.passkeys.error.${errorCode.value}`)));

const KNOWN_ERRORS = [
    'limit_reached',
    'challenge_missing',
    'challenge_expired',
    'registration_failed',
    'totp_required',
    'totp_invalid',
];

/* Kakan är krypterad och URL-kodad av Laravel; headern dekrypteras på servern. */
function xsrfToken() {
    const cookie = document.cookie
        .split('; ')
        .find((part) => part.startsWith('XSRF-TOKEN='));

    return cookie === undefined ? '' : decodeURIComponent(cookie.slice('XSRF-TOKEN='.length));
}

async function send(url, method, body) {
    const response = await fetch(url, {
        method,
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-XSRF-TOKEN': xsrfToken(),
        },
        body: body === undefined ? undefined : JSON.stringify(body),
    });

    let data = null;

    try {
        data = await response.json();
    } catch {
        data = null;
    }

    if (!response.ok) {
        // `passkey.limit_reached` → `limit_reached`; `auth.totp_invalid` → `totp_invalid`.
        const key = String(data?.error?.code ?? '').split('.').pop();
        const failure = new Error(key);
        failure.known = KNOWN_ERRORS.includes(key);

        throw failure;
    }

    return data;
}

function failWith(error) {
    errorCode.value = error?.known ? error.message : (error?.name === 'NotAllowedError' ? 'cancelled' : 'generic');
}

function startAdding() {
    adding.value = true;
    name.value = '';
    code.value = '';
    errorCode.value = null;
}

function cancelAdding() {
    adding.value = false;
    errorCode.value = null;
}

async function addPasskey() {
    pending.value = true;
    errorCode.value = null;

    try {
        const options = await send(
            '/settings/security/passkeys/options',
            'POST',
            props.totpEnabled ? { code: code.value } : {},
        );

        const credential = await startRegistration({ optionsJSON: options });

        await send('/settings/security/passkeys', 'POST', {
            name: name.value,
            credential,
        });

        adding.value = false;
        router.reload({ only: ['passkeys'] });
    } catch (error) {
        failWith(error);
    } finally {
        pending.value = false;
    }
}

function startRenaming(passkey) {
    renamingUlid.value = passkey.ulid;
    renameValue.value = passkey.name;
    errorCode.value = null;
}

async function saveRename(passkey) {
    pending.value = true;

    try {
        await send(`/settings/security/passkeys/${passkey.ulid}`, 'PATCH', { name: renameValue.value });
        renamingUlid.value = null;
        router.reload({ only: ['passkeys'] });
    } catch (error) {
        failWith(error);
    } finally {
        pending.value = false;
    }
}

async function removePasskey(passkey) {
    removingUlid.value = passkey.ulid;
    errorCode.value = null;

    try {
        await send(`/settings/security/passkeys/${passkey.ulid}`, 'DELETE');
        router.reload({ only: ['passkeys'] });
    } catch (error) {
        failWith(error);
    } finally {
        removingUlid.value = null;
    }
}

function lastUsed(passkey) {
    return passkey.last_used_at === null
        ? t('settings.security.passkeys.never_used')
        : t('settings.security.passkeys.last_used', { date: eventDate(passkey.last_used_at).text });
}
</script>

<template>
    <section class="mt-8 flex max-w-lg flex-col gap-4">
        <h3 class="text-lg font-semibold">{{ t('settings.security.passkeys.heading') }}</h3>

        <p class="text-sm text-slate-700">{{ t('settings.security.passkeys.intro') }}</p>

        <p v-if="props.passkeys.length === 0" class="text-sm text-slate-700">
            {{ t('settings.security.passkeys.empty') }}
        </p>

        <ul v-else class="flex flex-col">
            <UiListRow v-for="passkey in props.passkeys" :key="passkey.ulid">
                <template #title>
                    <form
                        v-if="renamingUlid === passkey.ulid"
                        class="flex flex-wrap items-center gap-2"
                        @submit.prevent="saveRename(passkey)"
                    >
                        <input
                            :id="`passkey_name_${passkey.ulid}`"
                            v-model="renameValue"
                            :aria-label="t('settings.security.passkeys.name_label')"
                            type="text"
                            maxlength="60"
                            required
                            class="rounded border border-slate-300 bg-white px-3 py-2"
                        >
                        <UiButton type="submit" size="compact" :pending="pending">
                            {{ pending ? t('common.pending.default') : t('settings.security.passkeys.save') }}
                        </UiButton>
                        <UiButton variant="secondary" size="compact" @click="renamingUlid = null">
                            {{ t('settings.security.passkeys.cancel') }}
                        </UiButton>
                    </form>
                    <template v-else>{{ passkey.name }}</template>
                </template>

                <template #subtitle>
                    {{ t('settings.security.passkeys.added', { date: eventDate(passkey.created_at).text }) }}
                    · {{ lastUsed(passkey) }}
                </template>

                <template v-if="renamingUlid !== passkey.ulid" #meta>
                    <span class="flex flex-wrap gap-2">
                        <UiButton variant="secondary" size="compact" @click="startRenaming(passkey)">
                            {{ t('settings.security.passkeys.rename') }}
                        </UiButton>
                        <UiButton
                            variant="secondary"
                            size="compact"
                            :pending="removingUlid === passkey.ulid"
                            @click="removePasskey(passkey)"
                        >
                            {{ t('settings.security.passkeys.remove') }}
                        </UiButton>
                    </span>
                </template>
            </UiListRow>
        </ul>

        <p v-if="!supported" class="text-sm text-slate-700">
            {{ t('settings.security.passkeys.unsupported') }}
        </p>

        <p v-else-if="atLimit" class="text-sm text-slate-700">
            {{ t('settings.security.passkeys.limit_note', { limit: MAX_PASSKEYS }) }}
        </p>

        <form v-else-if="adding" class="flex flex-col gap-4" @submit.prevent="addPasskey">
            <FormField
                v-slot="{ describedBy }"
                :label="t('settings.security.passkeys.name_label')"
                id="passkey_name"
            >
                <input
                    id="passkey_name"
                    v-model="name"
                    :aria-describedby="describedBy"
                    type="text"
                    name="name"
                    maxlength="60"
                    required
                    class="rounded border border-slate-300 bg-white px-3 py-2"
                >
            </FormField>

            <FormField
                v-if="props.totpEnabled"
                v-slot="{ describedBy }"
                :label="t('settings.security.passkeys.code_label')"
                id="passkey_code"
            >
                <input
                    id="passkey_code"
                    v-model="code"
                    :aria-describedby="describedBy"
                    type="text"
                    name="code"
                    inputmode="numeric"
                    autocomplete="one-time-code"
                    required
                    class="rounded border border-slate-300 bg-white px-3 py-2"
                >
            </FormField>

            <p v-if="errorMessage" role="alert" class="text-sm text-red-700">{{ errorMessage }}</p>

            <div class="flex gap-2">
                <UiButton type="submit" :pending="pending">
                    {{ pending ? t('common.pending.default') : t('settings.security.passkeys.add') }}
                </UiButton>
                <UiButton variant="secondary" @click="cancelAdding">
                    {{ t('settings.security.passkeys.cancel') }}
                </UiButton>
            </div>
        </form>

        <div v-else>
            <p v-if="errorMessage" role="alert" class="mb-2 text-sm text-red-700">{{ errorMessage }}</p>

            <UiButton variant="secondary" @click="startAdding">
                {{ t('settings.security.passkeys.add') }}
            </UiButton>
        </div>
    </section>
</template>
