<script setup>
import { Head, Link } from '@inertiajs/vue3';
import BrandMark from '../components/BrandMark.vue';
import AccessList from '../components/landing/AccessList.vue';
import HeroMap from '../components/landing/HeroMap.vue';
import AgentVideo from '../components/landing/AgentVideo.vue';
import ItemMap from '../components/landing/ItemMap.vue';
import OwnershipLog from '../components/landing/OwnershipLog.vue';
import PricingSummary from '../components/landing/PricingSummary.vue';
import UseCases from '../components/landing/UseCases.vue';
import YearLine from '../components/landing/YearLine.vue';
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
 * **Sidan har åtta avsnitt.** Briefens ordning gäller, utom att ägarbytet står
 * före delningen och att delning, AI och förtroende är ett avsnitt
 * ([[ADR-0132 Startsidans nya uttryck]] § 7). `data-section` märker dem så att
 * ordningen går att pröva utan en webbläsare
 * (tests/Feature/Landing/LandingPageTest.php). Numren i mallens kommentarer är
 * briefens sektioner; 02 och 09 är egna komponenter under components/landing/.
 *
 * **Ingen text och inget belopp bor i filen.** All copy kommer ur
 * `landing.*` i lang/en/ui.php, och planerna kommer som prop från
 * `App\Support\Plan\PlanSummary` (§ 7). Grundarpriset följer
 * `config('pricing.show_founder_price')` i samma klass (§ 8).
 *
 * **Hjälten är en karta** (`HeroMap.vue`, M183 · issue #2654 ·
 * [[ADR-0132 Startsidans nya uttryck]] § 2). Sektion 03 ritar ett år med
 * `YearLine.vue` (§ 4), och sektion 04 har bilen i mitten på gul yta med
 * `ItemMap.vue` (§ 5). Sektion 05 ritar båtens historia med `OwnershipLog.vue`
 * (§ 6). Sektion 06–08 ritar vem som har åtkomst med `AccessList.vue`, med
 * filmen i `AgentVideo.vue` bredvid (§ 7).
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
});

const { t } = useTranslations();

/* Förtroendepunkterna i briefens ordning (§ 2, 08). */
const TRUST_POINTS = ['storage', 'export', 'training', 'advertising'];
</script>

<template>
    <Head :title="t('landing.meta.title')" />

    <div class="landing-page relative min-h-full bg-surface-muted text-ink">
        <!--
            Menyn, briefen § 3: Use cases, Product, Security, Pricing, Log in
            och Get started. De två första rullar till sina sektioner; de
            övriga är riktiga sidor. Under `md:` ryms bara logotypen, Log in och
            Get started.

            Menyn ligger ovanpå hjälten och delar dess mörka yta
            ([[ADR-0132 Startsidans nya uttryck]] § 2), så hjältens toppmarginal
            är menyns höjd.
        -->
        <header class="landing-dark absolute inset-x-0 top-0 z-30 text-ink">
            <div class="mx-auto flex min-h-19 w-full max-w-7xl flex-wrap items-center gap-x-3 gap-y-2 px-4 md:gap-x-6">
                <Link href="/" class="inline-flex min-h-11 items-center text-lg font-semibold text-ink md:text-xl">
                    <BrandMark tone="light" />
                </Link>

                <nav :aria-label="t('landing.nav.label')" class="hidden items-center gap-x-6 md:flex">
                    <a href="#use-cases" class="inline-flex min-h-11 items-center text-title text-ink hover:underline">
                        {{ t('landing.nav.use_cases') }}
                    </a>
                    <a href="#product" class="inline-flex min-h-11 items-center text-title text-ink hover:underline">
                        {{ t('landing.nav.product') }}
                    </a>
                    <Link href="/security" class="inline-flex min-h-11 items-center text-title text-ink hover:underline">
                        {{ t('landing.nav.security') }}
                    </Link>
                    <Link href="/pricing" class="inline-flex min-h-11 items-center text-title text-ink hover:underline">
                        {{ t('landing.nav.pricing') }}
                    </Link>
                </nav>

                <div class="ml-auto flex items-center gap-x-3 md:gap-x-6">
                    <Link href="/login" class="inline-flex min-h-11 items-center whitespace-nowrap text-title text-ink hover:underline">
                        {{ t('landing.nav.login') }}
                    </Link>
                    <Link
                        href="/register"
                        class="inline-flex min-h-11 items-center justify-center whitespace-nowrap rounded-pill bg-landing-sun px-4 font-semibold text-landing-deep focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2 focus-visible:ring-offset-landing-deep"
                    >
                        {{ t('landing.nav.get_started') }}
                    </Link>
                </div>
            </div>
        </header>

        <main>
            <!-- 01 – Hero -->
            <section data-section="hero" class="landing-dark landing-hero overflow-hidden pt-19 text-ink">
                <div class="mx-auto grid w-full max-w-7xl items-center gap-x-4 gap-y-8 px-4 pb-10 pt-7 lg:min-h-[min(760px,calc(100vh_-_76px))] lg:grid-cols-12 lg:pt-0">
                    <div class="lg:col-span-5">
                        <h1 class="font-serif text-[clamp(42px,5.3vw,76px)] font-medium leading-[1.05] tracking-tight text-balance text-ink">
                            {{ t('landing.hero.heading') }}
                        </h1>

                        <h2 class="font-serif mt-6 text-[clamp(22px,2.1vw,30px)] font-medium leading-tight tracking-tight text-balance text-landing-sun">
                            {{ t('landing.hero.subheading') }}
                        </h2>

                        <div class="mt-8 flex flex-wrap items-center gap-3">
                            <Link
                                href="/register"
                                class="inline-flex min-h-12 items-center justify-center rounded-pill bg-landing-sun px-6 font-semibold text-landing-deep focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2 focus-visible:ring-offset-landing-deep"
                            >
                                {{ t('landing.hero.primary_cta') }}
                            </Link>

                            <a
                                href="#product"
                                class="inline-flex min-h-12 items-center justify-center rounded-pill border border-landing-mist px-6 font-semibold text-ink hover:bg-landing-moss focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus"
                            >
                                {{ t('landing.hero.secondary_cta') }}
                            </a>
                        </div>
                    </div>

                    <HeroMap class="lg:col-span-7 lg:-mr-6" />
                </div>
            </section>

            <!-- 02 – Use cases -->
            <section id="use-cases" data-section="use-cases" class="scroll-mt-20">
                <div class="mx-auto w-full max-w-7xl px-4 py-16 md:py-24">
                    <UseCases />
                </div>
            </section>

            <!--
                03 – Reminders and time: rubriken i full bredd över året. Ingen
                egen yta och ingen toppmarginal, så att det hänger ihop med
                avsnittet ovanför som i förlagan.
            -->
            <section data-section="reminders">
                <div class="mx-auto w-full max-w-7xl px-4 pb-16 md:pb-24">
                    <h2 class="font-serif text-4xl leading-tight tracking-tight text-ink md:text-5xl font-medium text-balance">{{ t('landing.reminders.heading') }}</h2>
                    <p class="mt-[18px] max-w-[62ch] text-lg text-ink-muted">{{ t('landing.reminders.body') }}</p>

                    <YearLine class="mt-7 lg:mt-[52px]" />
                </div>
            </section>

            <!-- 04 – Product overview -->
            <section id="product" data-section="product" class="scroll-mt-20 bg-landing-sun">
                <div class="mx-auto w-full max-w-7xl px-4 py-16 md:py-24">
                    <div class="text-center">
                        <h2 class="font-serif text-4xl leading-tight tracking-tight text-ink md:text-5xl font-medium text-balance">{{ t('landing.product.heading') }}</h2>
                        <p class="mx-auto mt-[18px] max-w-[62ch] text-lg text-ink">{{ t('landing.product.body') }}</p>
                    </div>

                    <ItemMap class="mt-5 lg:mt-7" />
                </div>
            </section>

            <!--
                05 – Ownership transfer: fotot till vänster och historien till
                höger över `lg:`, fotot överst under. Hela skrovet ska synas i
                båda formaten, därav fotots läge.
            -->
            <section data-section="ownership" class="bg-surface">
                <div class="mx-auto grid w-full max-w-7xl grid-cols-1 gap-[clamp(32px,6vw,88px)] px-4 py-16 md:py-24 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)]">
                    <img
                        src="/images/landing/use-boat.webp"
                        :alt="t('landing.ownership.photo_alt')"
                        width="896"
                        height="597"
                        loading="lazy"
                        decoding="async"
                        class="aspect-square w-full self-center rounded-[22px] object-cover object-[82%_50%] lg:aspect-[6/7]"
                    />

                    <div>
                        <h2 class="font-serif text-4xl leading-tight tracking-tight text-ink md:text-5xl font-medium text-balance">{{ t('landing.ownership.heading') }}</h2>

                        <OwnershipLog class="mt-[34px]" />

                        <!--
                            Kroken och fotnoten är beslutade (Tony 2026-12-06)
                            och får inte kortas bort; villkoren är ordagrant de
                            i [[ADR-0093 Ägarbytets bonus till nya kunder]].
                        -->
                        <div class="mt-3.5 border-t-2 border-landing-pine pt-[22px]">
                            <p class="font-serif text-[clamp(23px,2vw,28px)] font-medium leading-tight text-ink">{{ t('landing.ownership.hook') }}</p>
                            <p class="mt-2 text-[15px] text-ink-muted">{{ t('landing.ownership.footnote') }}</p>
                        </div>
                    </div>
                </div>
            </section>

            <!--
                06–08 – Sharing, AI and trust: ett avsnitt. Listan och AI:n till
                vänster och filmen till höger över `lg:`, i en kolumn under.
                Förtroendet står under en linje.
            -->
            <section data-section="sharing">
                <div class="mx-auto w-full max-w-7xl px-4 py-16 md:py-24">
                    <div class="grid grid-cols-1 items-center gap-[clamp(32px,6vw,96px)] lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)]">
                        <div>
                            <h2 class="font-serif text-4xl leading-tight tracking-tight text-ink md:text-5xl font-medium text-balance">{{ t('landing.sharing.heading') }}</h2>
                            <p class="mt-[18px] max-w-[62ch] text-lg text-ink-muted">{{ t('landing.sharing.body') }}</p>

                            <AccessList class="mt-[34px]" />

                            <h3 class="font-serif mt-8 text-[clamp(26px,2.4vw,34px)] font-medium leading-tight tracking-tight text-balance text-ink">
                                {{ t('landing.ai.heading') }}
                            </h3>
                            <!-- Mikrotexten: bara Pro och Pro+, aldrig Free (§ 3). -->
                            <p class="mt-2.5 max-w-[62ch] text-ink-muted">{{ t('landing.ai.body') }} {{ t('landing.ai.included') }}</p>
                        </div>

                        <AgentVideo class="justify-self-center lg:justify-self-end" />
                    </div>

                    <div class="mt-[clamp(56px,7vw,96px)] grid grid-cols-1 gap-8 border-t-2 border-landing-pine pt-8 lg:grid-cols-[minmax(0,1fr)_minmax(0,2fr)]">
                        <h3 class="font-serif text-[clamp(26px,2.4vw,34px)] font-medium leading-tight tracking-tight text-balance text-ink">
                            {{ t('landing.trust.heading') }}
                        </h3>

                        <div>
                            <ul class="gap-x-8 text-ink sm:columns-2">
                                <li v-for="point in TRUST_POINTS" :key="point" class="break-inside-avoid pb-3.5">
                                    {{ t(`landing.trust.points.${point}`) }}
                                </li>
                            </ul>

                            <p class="flex flex-wrap gap-x-[18px]">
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
                    </div>
                </div>
            </section>

            <!--
                09 – Pricing, på sidans papper utan egen toppmarginal, så att det
                hänger ihop med avsnittet ovanför som i förlagan.
            -->
            <section data-section="pricing">
                <div class="mx-auto w-full max-w-7xl px-4 pb-16 md:pb-24">
                    <PricingSummary :plans="props.plans" />
                </div>
            </section>

            <!-- 10 – Final CTA -->
            <section data-section="final-cta" class="landing-dark bg-landing-pine text-ink">
                <div class="mx-auto w-full max-w-7xl px-4 py-16 text-center md:py-32">
                    <h2 class="font-serif text-4xl leading-tight tracking-tight text-ink md:text-8xl font-medium text-balance">{{ t('landing.final.heading') }}</h2>
                    <p class="mx-auto mt-[18px] max-w-[62ch] text-lg text-ink-muted">{{ t('landing.final.body') }}</p>

                    <Link
                        href="/register"
                        class="mt-8 inline-flex min-h-12 items-center justify-center rounded-pill bg-landing-sun px-6 font-semibold text-landing-deep focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2 focus-visible:ring-offset-landing-pine"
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
        <footer class="landing-dark bg-landing-deep text-ink">
            <nav
                :aria-label="t('landing.footer.label')"
                class="mx-auto flex w-full max-w-7xl flex-wrap justify-center items-center gap-x-[22px] gap-y-1 px-4 py-[22px] text-[15px]"
            >
                <Link href="/about" class="inline-flex min-h-11 items-center text-ink-muted hover:text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus">
                    {{ t('landing.footer.about') }}
                </Link>
                <Link href="/security" class="inline-flex min-h-11 items-center text-ink-muted hover:text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus">
                    {{ t('landing.footer.security') }}
                </Link>
                <Link href="/privacy" class="inline-flex min-h-11 items-center text-ink-muted hover:text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus">
                    {{ t('landing.footer.privacy') }}
                </Link>
                <Link href="/terms" class="inline-flex min-h-11 items-center text-ink-muted hover:text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus">
                    {{ t('landing.footer.terms') }}
                </Link>
                <Link href="/refund-policy" class="inline-flex min-h-11 items-center text-ink-muted hover:text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus">
                    {{ t('landing.footer.refund') }}
                </Link>
                <Link href="/subprocessors" class="inline-flex min-h-11 items-center text-ink-muted hover:text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus">
                    {{ t('landing.footer.subprocessors') }}
                </Link>
                <Link href="/contact" class="inline-flex min-h-11 items-center text-ink-muted hover:text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus">
                    {{ t('landing.footer.contact') }}
                </Link>
                <Link href="/pricing" class="inline-flex min-h-11 items-center text-ink-muted hover:text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus">
                    {{ t('landing.footer.pricing') }}
                </Link>
            </nav>
        </footer>
    </div>
</template>
