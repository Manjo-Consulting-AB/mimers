<script setup>
import { computed, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import AccessLevelField from './AccessLevelField.vue';
import FormField from './FormField.vue';
import SentNotice from './SentNotice.vue';
import UiButton from './UiButton.vue';
import UiInput from './UiInput.vue';
import UiSelect from './UiSelect.vue';
import { useTranslations } from '../composables/useTranslations.js';

/*
 * Inbjudningsformuläret, se issue 55b § Beslut 5, 6 och 8.
 *
 * **Tre frågor i läsordning** (issue 439): `email` är en adress och ingenting
 * mer — ingen kontroll av om den redan har ett konto, och ingen ledtråd åt
 * något håll, för svaret ska vara detsamma oavsett. Det är hela skälet till
 * att webben bjuder in i stället för att bevilja direkt (55a § Beslut 2).
 * Sedan följer omfånget (`item`: hela containern, förvalt, eller ett enskilt
 * item ur listan kontrollern skickar), nivån (AccessLevelField) och sist
 * agenttaket hopfällt bakom *AI agent permissions*. Frågan om VAD personen
 * når ställs före frågan om VAD hon får göra; den som väljer item först ser
 * då att nivån gäller det itemet.
 *
 * **`item` skickas som `null` när hela containern valts.** Den delade
 * StoreInvitationRequest är `nullable` på fältet, och en tom sträng är
 * varken `null` eller en ULID — den fastnar i `Rule::exists` och blir ett
 * fältfel. `transform()` är därför inte en bekvämlighet utan det som gör
 * standardvalet till ett giltigt tomt omfång.
 *
 * **Slutdatumet för åtkomsten är valfritt** (M153 · issue 709,
 * [[ADR-0003 Åtkomstmodell]] § Tillägg 2026-12-11 punkt 2 och 4). Fältet
 * `access_expires_at` ligger efter nivåvalet och före agenttaket, och är
 * tomt från början: en inbjudan utan datum ger åtkomst tills vidare. Ett
 * tomt fält skickas som `null` av samma skäl som `item`, och `min` är i
 * morgon — serverns `after:now` tolkar dagens datum som midnatt bakåt.
 *
 * **Egen komponent och inte ett inline-formulär i Sharing.vue.** Formuläret
 * äger sitt eget tillstånd, sin egen postning och sina egna fel, precis som
 * ContainerAccessRow gör för åtkomsterna: annars färgar ett fältfel på
 * inbjudan varje annan rad på sidan röd. Kvotfelet hör också hit — det kommer
 * ur samma postning, och rutan ska stå vid formuläret och inte vid listan.
 *
 * Ingen klientvalidering: reglerna bor i den delade FormRequesten, och ett
 * fält som avvisas här avvisas på samma sätt på `/api`.
 */
const props = defineProps({
    containerUlid: { type: String, required: true },
    levels: { type: Array, required: true },
    items: { type: Array, required: true },
    /* Fältet *Agent access* (issue 408); false ritar det inte. */
    agentAccess: { type: Boolean, default: false },
});

const { t } = useTranslations();

const form = useForm({
    email: '',
    level: 'read',
    item: '',
    access_expires_at: '',
    agent_level: '',
});

/* `type="date"` vill ha `YYYY-MM-DD` i lokal tid, inte en ISO 8601-sträng. */
function dateInput(value) {
    const date = value instanceof Date ? value : new Date(value);
    const pad = (number) => String(number).padStart(2, '0');

    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

/* Samma uträkning som `tomorrow` i ContainerAccessRow.vue (M153 · issue 709). */
const tomorrow = (() => {
    const date = new Date();
    date.setDate(date.getDate() + 1);

    return dateInput(date);
})();

/* Nivåerna upp till inbjudans egen — aldrig högre (issue 408). */
const agentLevels = computed(() => props.levels.slice(0, props.levels.indexOf(form.level) + 1));

/* Hjälptexten under omfångsväljaren följer valet (issue 439). */
const scopeHint = computed(() => form.item === ''
    ? t('sharing.invitations.item_container_hint')
    : t('sharing.invitations.item_hint'));

/*
 * Issue 2591 · ADR-0042 § Tillägg 2026-12-20. Svaret står under knappen med
 * adressen som bjöds in; den sparas innan fältet töms och släpps när en ny
 * adress börjar skrivas.
 */
const sentTo = ref(null);

watch(() => form.email, (value) => {
    if (value !== '') {
        sentTo.value = null;
    }
});

watch(() => form.level, () => {
    if (form.agent_level !== '' && ! agentLevels.value.includes(form.agent_level)) {
        form.agent_level = form.level;
    }
});

function submit() {
    const address = form.email;

    form
        .transform((data) => ({
            ...data,
            item: data.item === '' ? null : data.item,
            access_expires_at: data.access_expires_at === '' ? null : data.access_expires_at,
            agent_level: props.agentAccess && data.agent_level !== '' ? data.agent_level : null,
        }))
        .post(`/containers/${props.containerUlid}/invitations`, {
            // Sidan är en lista, och ett hopp till toppen efter en skickad
            // inbjudan tappar läsarens plats.
            preserveScroll: true,
            // Adressen töms när den gått igenom — nästa inbjudan gäller en
            // annan person. Nivån och omfånget står kvar: att bjuda in flera
            // till samma omfång är det vanliga.
            onSuccess: () => {
                form.reset('email');
                sentTo.value = address;
            },
        });
}
</script>

<template>
    <form class="mt-4 flex flex-col gap-4 rounded-card border border-border bg-surface p-4" @submit.prevent="submit">
        <!--
            Kvotgränserna (§ Beslut 6): `quota.shared_users_exceeded` och
            `quota.pending_invitations_exceeded` kommer ur det delade lagret
            och översätts av servern till meningen här. Nyckeln är `quota` och
            inte ett fältnamn — felet handlar om kontots gräns och inte om vad
            användaren skrev, samma uppdelning som issue 54 § Beslut 4 satte.
        -->
        <p
            v-if="form.errors.quota"
            role="alert"
            class="rounded-control border border-warning bg-warning/10 px-3 py-2 text-body text-ink"
        >
            {{ form.errors.quota }}
        </p>

        <FormField v-slot="{ describedBy }" :label="t('sharing.invitations.email')" id="invitation-email" :error="form.errors.email">
            <UiInput
                id="invitation-email"
                v-model="form.email"
                :described-by="describedBy"
                type="email"
                name="email"
                autocomplete="off"
                required
            />
        </FormField>

        <FormField
            v-slot="{ describedBy }"
            :label="t('sharing.invitations.item')"
            id="invitation-item"
            :error="form.errors.item"
        >
            <UiSelect
                id="invitation-item"
                v-model="form.item"
                :described-by="describedBy"
                name="item"
                class="self-start"
            >
                <option value="">{{ t('sharing.invitations.item_container') }}</option>
                <option v-for="item in items" :key="item.ulid" :value="item.ulid">{{ item.name }}</option>
            </UiSelect>
            <p class="text-meta text-ink-muted">{{ scopeHint }}</p>
        </FormField>

        <AccessLevelField
            v-model="form.level"
            id="invitation-level"
            :levels="levels"
            :error="form.errors.level"
        />

        <!--
            Slutdatumet för åtkomsten, valfritt (M153 · issue 709). Ett tomt
            fält skickas som `null` och ger åtkomst tills vidare; `min` är i
            morgon eftersom serverns `after:now` tolkar dagens datum som
            midnatt bakåt.
        -->
        <FormField
            v-slot="{ describedBy }"
            :label="t('sharing.invitations.access_expires_at')"
            id="invitation-access-expires-at"
            :error="form.errors.access_expires_at"
        >
            <UiInput
                id="invitation-access-expires-at"
                v-model="form.access_expires_at"
                :described-by="describedBy"
                type="date"
                name="access_expires_at"
                :min="tomorrow"
                class="self-start"
            />
            <p class="text-meta text-ink-muted">{{ t('sharing.invitations.access_expires_help') }}</p>
        </FormField>

        <details v-if="agentAccess" class="rounded-control border border-border bg-surface">
            <summary class="flex min-h-11 cursor-pointer items-center px-3 text-body font-medium text-ink">
                {{ t('agents.access_field.summary') }}
            </summary>

            <div class="border-t border-border p-3">
                <FormField
                    v-slot="{ describedBy }"
                    :label="t('agents.access_field.label')"
                    id="invitation-agent-level"
                    :error="form.errors.agent_level"
                >
                    <UiSelect
                        id="invitation-agent-level"
                        v-model="form.agent_level"
                        :described-by="describedBy"
                        name="agent_level"
                        class="self-start"
                    >
                        <option value="">{{ t('agents.access_field.none') }}</option>
                        <option v-for="level in agentLevels" :key="level" :value="level">{{ t(`sharing.level.${level}.label`) }}</option>
                    </UiSelect>
                    <p class="text-meta text-ink-muted">{{ t('agents.access_field.hint') }}</p>
                </FormField>
            </div>
        </details>

        <UiButton type="submit" :pending="form.processing" class="self-start">
            {{ form.processing ? t('common.pending.default') : t('sharing.invitations.submit') }}
        </UiButton>

        <SentNotice v-if="sentTo" code="invitation-sent">
            <p class="break-all text-meta text-ink-muted">{{ sentTo }}</p>
        </SentNotice>
    </form>
</template>
