<script setup>
import { Head, Link } from '@inertiajs/vue3';
import BrandMark from '../components/BrandMark.vue';
import LandingImage from '../components/landing/LandingImage.vue';
import AgentVideo from '../components/landing/AgentVideo.vue';
import ItemParts from '../components/landing/ItemParts.vue';
import OwnershipCard from '../components/landing/OwnershipCard.vue';
import PanningImage from '../components/landing/PanningImage.vue';
import PricingSummary from '../components/landing/PricingSummary.vue';
import SharingCard from '../components/landing/SharingCard.vue';
import TaskCards from '../components/landing/TaskCards.vue';
import UseCases from '../components/landing/UseCases.vue';
import { useTranslations } from '../composables/useTranslations.js';

/*
 * Startsidan, `/` — M131 · issue #2135, [[ADR-0119 Startsidan och prissidan]]
 * § 2–9 och docs/Design/Landningssida.md.
 *
 * **En gäst möter sidan; en inloggad skickas vidare** av rutten i
 * routes/web.php (§ 9). Sidan ritas därför aldrig i AppLayout — den bär sin
 * egen meny och sidfot enligt briefen § 3 — och `Welcome`-namnet och `/` står
 * kvar för alla som länkar hit.
 *
 * **Sektionerna är briefens tio, i briefens ordning.** `data-section` märker
 * dem så att ordningen går att pröva utan en webbläsare
 * (tests/Feature/Landing/LandingPageTest.php). Sektion 01–04, 06–10 ligger
 * här; 02 och 09 är egna komponenter under components/landing/.
 *
 * **Ingen text och inget belopp bor i filen.** All copy kommer ur
 * `landing.*` i lang/en/ui.php, och planerna kommer som prop från
 * `App\Support\Plan\PlanSummary` (§ 7). Grundarpriset följer
 * `config('pricing.show_founder_price')` i samma klass (§ 8).
 *
 * **Bilderna är platshållare i samma format** tills Tony levererat dem (§ 7).
 * Se `LandingImage.vue` och public/images/landing/. Sektion 03 har sin riktiga
 * skärmbild och ritar den med `PanningImage.vue` (§ Tillägg 2026-12-13), och
 * sektion 04 ritar utsnitt ur skärmbilderna på mörk yta med `ItemParts.vue`
 * (§ Tillägg 2026-12-16 (2)).
 *
 * **CTA:erna** (§ 6): *Get started for free* går till registreringen, *See how
 * it works* rullar till produktsektionen via ankaret `#product`.
 *
 * **Tillgänglighet** (§ 8): meny, sidfot och ankare är länkar, knapparna i
 * användningsområdena är `<button>` med `aria-expanded`, och rörelsen är
 * avstängbar via `motion-reduce`.
 */
const props = defineProps({
    /*
     * Planerna i visningsordning, byggda av `App\Support\Plan\PlanSummary`:
     * `{code, name, price, founder_price, limits}`.
     */
    plans: { type: Array, required: true },
    ideaVideos: { type: Array, required: true },
});

const { t } = useTranslations();

/* Förtroendepunkterna i briefens ordning (§ 2, sektion 08). */
const TRUST_POINTS = ['storage', 'export', 'training', 'advertising', 'permissions'];
</script>

<template>
    <Head :title="t('landing.meta.title')" />

    <div class="landing-page min-h-full bg-surface-muted text-ink">
        <!--
            Menyn, briefen § 3: Use cases, Product, Security, Pricing, Log in
            och Get started. De två första rullar till sina sektioner; de
            övriga är riktiga sidor.
        -->
        <header class="border-b border-border bg-surface">
            <div class="mx-auto flex w-full max-w-6xl flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3">
                <Link href="/" class="inline-flex min-h-11 items-center text-lg font-semibold text-ink">
                    <BrandMark />
                </Link>

                <nav :aria-label="t('landing.nav.label')" class="flex flex-wrap items-center gap-x-4 gap-y-1">
                    <a href="#use-cases" class="inline-flex min-h-11 items-center text-body text-ink-muted hover:text-ink">
                        {{ t('landing.nav.use_cases') }}
                    </a>
                    <a href="#product" class="inline-flex min-h-11 items-center text-body text-ink-muted hover:text-ink">
                        {{ t('landing.nav.product') }}
                    </a>
                    <Link href="/security" class="inline-flex min-h-11 items-center text-body text-ink-muted hover:text-ink">
                        {{ t('landing.nav.security') }}
                    </Link>
                    <Link href="/pricing" class="inline-flex min-h-11 items-center text-body text-ink-muted hover:text-ink">
                        {{ t('landing.nav.pricing') }}
                    </Link>
                </nav>

                <div class="ml-auto flex flex-wrap items-center gap-x-4">
                    <Link href="/login" class="inline-flex min-h-11 items-center text-body text-ink-muted hover:text-ink">
                        {{ t('landing.nav.login') }}
                    </Link>
                    <Link
                        href="/register"
                        class="inline-flex min-h-11 items-center justify-center rounded-control bg-success px-4 font-medium text-ink-on-accent focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2"
                    >
                        {{ t('landing.nav.get_started') }}
                    </Link>
                </div>
            </div>
        </header>

        <main>
            <!-- 01 – Hero -->
            <section data-section="hero" class="border-b border-border bg-surface">
                <div class="mx-auto grid w-full max-w-6xl gap-10 px-4 py-16 md:grid-cols-2 md:items-center md:py-24">
                    <div>
                        <h1 class="font-serif text-4xl leading-tight tracking-tight text-ink md:text-6xl font-medium text-balance">
                            {{ t('landing.hero.heading') }}
                        </h1>

                        <!-- H2:an bär nästan lika mycket tyngd som H1 (§ 1). -->
                        <h2 class="mt-5 font-serif text-2xl leading-snug text-ink md:text-3xl font-medium tracking-tight text-balance">
                            {{ t('landing.hero.subheading') }}
                        </h2>

                        <p class="mt-5 max-w-xl text-ink-muted">{{ t('landing.hero.body') }}</p>

                        <div class="mt-8 flex flex-wrap items-center gap-4">
                            <Link
                                href="/register"
                                class="inline-flex min-h-11 items-center justify-center rounded-control bg-success px-5 font-medium text-ink-on-accent focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2"
                            >
                                {{ t('landing.hero.primary_cta') }}
                            </Link>

                            <a
                                href="#product"
                                class="inline-flex min-h-11 items-center justify-center rounded-control border border-border bg-surface px-5 font-medium text-ink hover:bg-surface-sunken focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2"
                            >
                                {{ t('landing.hero.secondary_cta') }}
                            </a>
                        </div>
                    </div>

                    <LandingImage
                        name="hero"
                        :alt="t('landing.images.hero')"
                        :width="1600"
                        :height="900"
                        eager
                    />
                </div>
            </section>

            <!-- 02 – Use cases -->
            <section id="use-cases" data-section="use-cases" class="scroll-mt-20">
                <div class="mx-auto w-full max-w-6xl px-4 py-16 md:py-24">
                    <UseCases :idea-videos="props.ideaVideos" />
                </div>
            </section>

            <!-- 03 – Reminders and time -->
            <section data-section="reminders" class="border-y border-border bg-surface">
                <div class="mx-auto grid w-full max-w-6xl gap-10 px-4 py-16 md:grid-cols-2 md:items-center md:py-24">
                    <div>
                        <h2 class="font-serif text-4xl leading-tight tracking-tight text-ink md:text-5xl font-medium text-balance">{{ t('landing.reminders.heading') }}</h2>
                        <p class="mt-3 text-ink-muted">{{ t('landing.reminders.body') }}</p>
                    </div>

                    <!-- Korten överlappar ramens högra kant från `md:`, sticker ut från `xl:` och står under den på mobil. -->
                    <div class="relative">
                        <PanningImage
                            name="reminders"
                            extension="webp"
                            :alt="t('landing.images.reminders')"
                            :width="1320"
                            :height="2324"
                        />

                        <div class="mt-4 md:absolute md:bottom-8 md:right-0 md:mt-0 md:w-80 xl:-right-12">
                            <TaskCards />
                        </div>
                    </div>
                </div>
            </section>

            <!-- 04 – Product overview -->
            <section id="product" data-section="product" class="shell-tone scroll-mt-20 bg-shell">
                <div class="mx-auto w-full max-w-6xl px-4 py-16 md:py-24">
                    <div class="max-w-3xl">
                        <h2 class="font-serif text-4xl leading-tight tracking-tight text-ink md:text-5xl font-medium text-balance">{{ t('landing.product.heading') }}</h2>
                        <p class="mt-3 text-ink-muted">{{ t('landing.product.body') }}</p>
                    </div>

                    <div class="mt-10">
                        <ItemParts />
                    </div>
                </div>
            </section>

            <!-- 05 – Sharing and permissions: text till vänster. -->
            <section data-section="sharing" class="border-y border-border bg-surface">
                <div class="mx-auto grid w-full max-w-6xl gap-10 px-4 py-16 md:grid-cols-2 md:items-center md:py-24">
                    <div>
                        <h2 class="font-serif text-4xl leading-tight tracking-tight text-ink md:text-5xl font-medium text-balance">{{ t('landing.sharing.heading') }}</h2>
                        <p class="mt-3 text-ink-muted">{{ t('landing.sharing.body') }}</p>
                    </div>

                    <SharingCard />
                </div>
            </section>

            <!-- 06 – Ownership transfer: kortet till vänster, så att 05 och 06 byter sida. -->
            <section data-section="ownership">
                <div class="mx-auto grid w-full max-w-6xl gap-10 px-4 py-16 md:grid-cols-2 md:items-center md:py-24">
                    <OwnershipCard />

                    <div>
                        <h2 class="font-serif text-4xl leading-tight tracking-tight text-ink md:text-5xl font-medium text-balance">{{ t('landing.ownership.heading') }}</h2>
                        <p class="mt-3 text-ink-muted">{{ t('landing.ownership.body') }}</p>

                        <!--
                            Kroken och fotnoten är beslutade (Tony 2026-12-06)
                            och får inte kortas bort; villkoren är ordagrant de
                            i [[ADR-0093 Ägarbytets bonus till nya kunder]].
                        -->
                        <div class="mt-6 rounded-card border border-success bg-success-soft p-4">
                            <p class="font-semibold text-ink">{{ t('landing.ownership.hook') }}</p>
                            <p class="mt-2 text-sm text-ink-muted">{{ t('landing.ownership.footnote') }}</p>
                        </div>
                    </div>
                </div>
            </section>

            <!-- 07 – AI assistants and agents -->
            <section data-section="ai" class="border-y border-border bg-surface">
                <div class="mx-auto grid w-full max-w-6xl gap-10 px-4 py-16 md:grid-cols-2 md:items-center md:py-24">
                    <div>
                        <h2 class="font-serif text-4xl leading-tight tracking-tight text-ink md:text-5xl font-medium text-balance">{{ t('landing.ai.heading') }}</h2>
                        <p class="mt-3 text-ink-muted">{{ t('landing.ai.body') }}</p>
                        <p class="mt-3 text-sm text-ink-muted">{{ t('landing.ai.supporting') }}</p>

                        <!-- Mikrotexten: bara Pro och Pro+, aldrig Free (§ 3). -->
                        <p class="mt-4 inline-flex rounded-pill bg-accent-soft px-3 py-1 text-meta font-medium text-accent">
                            {{ t('landing.ai.included') }}
                        </p>
                    </div>

                    <!-- Filmen i halv storlek, mindre än delarna i 04 ([[Landningssida]] § 4, ADR-0119 § Tillägg 2026-12-17 (2) punkt 3). -->
                    <div class="justify-self-center md:justify-self-end">
                        <AgentVideo />
                    </div>
                </div>
            </section>

            <!-- 08 – Trust, privacy and control -->
            <section data-section="trust">
                <div class="mx-auto w-full max-w-6xl px-4 py-16 md:py-24">
                    <h2 class="font-serif text-4xl leading-tight tracking-tight text-ink md:text-5xl font-medium text-balance">{{ t('landing.trust.heading') }}</h2>
                    <p class="mt-3 max-w-3xl text-ink-muted">{{ t('landing.trust.body') }}</p>

                    <ul class="mt-10 grid gap-x-10 gap-y-6 md:grid-cols-2">
                        <li
                            v-for="point in TRUST_POINTS"
                            :key="point"
                            class="border-t border-border pt-4 font-serif text-2xl leading-snug text-ink"
                        >
                            {{ t(`landing.trust.points.${point}`) }}
                        </li>
                    </ul>

                    <p class="mt-10 flex flex-wrap gap-x-4 text-body">
                        <Link href="/security" class="inline-flex min-h-11 items-center text-success hover:underline">
                            {{ t('landing.trust.links.security') }}
                        </Link>
                        <Link href="/privacy" class="inline-flex min-h-11 items-center text-success hover:underline">
                            {{ t('landing.trust.links.privacy') }}
                        </Link>
                        <Link href="/subprocessors" class="inline-flex min-h-11 items-center text-success hover:underline">
                            {{ t('landing.trust.links.subprocessors') }}
                        </Link>
                    </p>
                </div>
            </section>

            <!-- 09 – Pricing -->
            <section data-section="pricing" class="border-y border-border bg-surface">
                <div class="mx-auto w-full max-w-6xl px-4 py-16 md:py-24">
                    <PricingSummary :plans="props.plans" />
                </div>
            </section>

            <!-- 10 – Final CTA -->
            <section data-section="final-cta" class="bg-success-soft">
                <div class="mx-auto w-full max-w-4xl px-4 py-16 text-center md:py-32">
                    <h2 class="font-serif text-4xl leading-tight tracking-tight text-ink md:text-6xl font-medium text-balance">{{ t('landing.final.heading') }}</h2>
                    <p class="mx-auto mt-3 max-w-2xl text-ink-muted">{{ t('landing.final.body') }}</p>

                    <Link
                        href="/register"
                        class="mt-8 inline-flex min-h-11 items-center justify-center rounded-control bg-success px-5 font-medium text-ink-on-accent focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2"
                    >
                        {{ t('landing.final.cta') }}
                    </Link>
                </div>
            </section>
        </main>

        <!--
            Sidfoten, briefen § 2 och § 4: de juridiska sidorna, integriteten,
            underbiträdena, kontakten och prissidan.
        -->
        <footer class="border-t border-border bg-surface">
            <nav
                :aria-label="t('landing.footer.label')"
                class="mx-auto flex w-full max-w-6xl flex-wrap justify-center items-center gap-x-4 px-4 py-4 text-body"
            >
                <Link href="/about" class="inline-flex min-h-11 items-center text-ink-muted hover:text-ink">
                    {{ t('landing.footer.about') }}
                </Link>
                <Link href="/security" class="inline-flex min-h-11 items-center text-ink-muted hover:text-ink">
                    {{ t('landing.footer.security') }}
                </Link>
                <Link href="/privacy" class="inline-flex min-h-11 items-center text-ink-muted hover:text-ink">
                    {{ t('landing.footer.privacy') }}
                </Link>
                <Link href="/terms" class="inline-flex min-h-11 items-center text-ink-muted hover:text-ink">
                    {{ t('landing.footer.terms') }}
                </Link>
                <Link href="/refund-policy" class="inline-flex min-h-11 items-center text-ink-muted hover:text-ink">
                    {{ t('landing.footer.refund') }}
                </Link>
                <Link href="/subprocessors" class="inline-flex min-h-11 items-center text-ink-muted hover:text-ink">
                    {{ t('landing.footer.subprocessors') }}
                </Link>
                <Link href="/contact" class="inline-flex min-h-11 items-center text-ink-muted hover:text-ink">
                    {{ t('landing.footer.contact') }}
                </Link>
                <Link href="/pricing" class="inline-flex min-h-11 items-center text-ink-muted hover:text-ink">
                    {{ t('landing.footer.pricing') }}
                </Link>
            </nav>
        </footer>
    </div>
</template>
