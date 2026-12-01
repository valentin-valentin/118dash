<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    Activity, ArrowRightLeft, AudioLines, Ban, CalendarRange, Check, Menu, Briefcase, FileText, FlaskConical, Hash, Headphones, House, LogOut, Monitor,
    Moon, Phone, PhoneCall, PhoneOff, Radio, Sun, Tag, TriangleAlert, Truck, Wallet,
    Building2, Gauge, Server, Sparkles,
} from 'lucide-vue-next';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { useMediaQuery } from '@vueuse/core';
import SearchPalette from '@/components/kit/SearchPalette.vue';
import { modalOpen } from '@/components/kit/keys';
import { MENU_WORDS, palette, VIEWS } from '@/lib/search';
import { useBrandRequests } from '@/composables/useBrandRequests';
import { useReportedCalls } from '@/composables/useReportedCalls';
import { hangup, isInCall, softphone } from '@/composables/useSoftphone';
import { formatPhone } from '@/lib/calls';
import { applyTheme, isDark, setTheme, themePref } from '@/composables/useTheme';
import { logout } from '@/routes';
import type { BreadcrumbItem } from '@/types';

/**
 * Cadre de toutes les pages : menu fixe à gauche, barre du haut fixe (recherche globale ⌘K, softphone, thème, déconnexion).
 * Largeur du contenu, décidée par chaque page :
 *   - full : tableaux, statistiques, grilles (toute la largeur) ;
 *   - form : formulaires, fiches, réglages, pages d'action (largeur limitée, lisible).
 * Les anciennes pages passent encore « breadcrumbs » : accepté, plus affiché (chaque page a son titre).
 */
type Props = {
    breadcrumbs?: BreadcrumbItem[];
    width?: 'full' | 'form';
};
const props = withDefaults(defineProps<Props>(), { breadcrumbs: () => [], width: 'full' });
const WIDTHS = { full: 'w-full', form: 'w-full max-w-4xl' } as const;

const page = usePage();
// Téléphone : texte d'aide court, sinon il est coupé en plein mot (règle P6)
const narrowSearch = useMediaQuery('(max-width: 900px)');

// ─── Thème : seulement sur les pages refaites (config/ui.php) ───────────────
const themed = computed(() => ((page.props.redesigned as string[]) ?? []).includes(page.component));
watch(themed, (t) => applyTheme(t), { immediate: true });

// ─── Pastilles du menu (états partagés, relus régulièrement) ────────────────
const { count: brandRequests, refresh: checkBrandRequests } = useBrandRequests();
const { count: reportedCalls, refresh: checkReportedCalls } = useReportedCalls();
const hasInvalidRouting = ref(false);
async function checkInvalidRouting() {
    try {
        const res = await fetch('/data/phonenumbers/has-invalid-routing');
        hasInvalidRouting.value = (await res.json()).has_invalid_routing;
    } catch {
        // pastille inchangée
    }
}
const timers: ReturnType<typeof setInterval>[] = [];
onMounted(() => {
    checkBrandRequests();
    checkReportedCalls();
    checkInvalidRouting();
    timers.push(setInterval(() => {
        checkBrandRequests(true);
        checkReportedCalls(true);
    }, 60000));
    timers.push(setInterval(checkInvalidRouting, 60000));
});
onUnmounted(() => timers.forEach(clearInterval));

// ─── Menu : libellés courts, par groupe ──────────────────────────────────────
type NavItem = { label: string; href: string; icon: unknown; red?: () => number | null; grey?: () => number | null; dot?: () => boolean; exact?: boolean };
const NAV: { label?: string; items: NavItem[] }[] = [
    { items: [
        { label: 'Dashboard', href: '/dashboard', icon: House, exact: true },
        { label: 'Live', href: '/live', icon: Activity },
        { label: 'Assistant', href: '/assistant', icon: Sparkles },
    ] },
    { label: 'Statistiques', items: [
        { label: 'Service', href: '/service', icon: CalendarRange },
        { label: 'Qualité', href: '/quality', icon: AudioLines },
        { label: 'Centres', href: '/callcenters', icon: Building2 },
        { label: 'Performance CC', href: '/callcenter-performance', icon: Gauge },
    ] },
    { label: 'Appels', items: [
        { label: 'Appels', href: '/calls', icon: Phone },
        { label: 'À vérifier', href: '/calls-to-review', icon: Headphones, red: () => reportedCalls.value || null },
        { label: 'Alertes agents', href: '/agent-alerts', icon: TriangleAlert },
        { label: 'Liste noire', href: '/blacklists', icon: Ban },
    ] },
    { label: 'Catalogue', items: [
        { label: 'Marques', href: '/brands', icon: Tag, grey: () => (brandRequests.value as { brands?: number } | null)?.brands || null },
        { label: 'Numéros', href: '/phonenumbers', icon: Hash, dot: () => hasInvalidRouting.value },
        { label: 'Sources', href: '/sources', icon: Radio },
        { label: 'Fournisseurs', href: '/suppliers', icon: Briefcase },
    ] },
    { label: 'Téléphonie', items: [
        { label: 'Superviseur', href: '/superviseur/settings', icon: Monitor },
        { label: 'Serveur SIP', href: '/sip-server/settings', icon: Server },
        { label: 'Testeurs', href: '/testers', icon: FlaskConical },
    ] },
];
const path = computed(() => new URL(page.url, window.location.origin).pathname);
const isOn = (it: NavItem) => (it.exact ? path.value === it.href : path.value === it.href || path.value.startsWith(`${it.href}/`));

// ─── Recherche globale (palette ⌘K : kit/SearchPalette, lib/search) : menu et vues des pages ─
// Une vue prend l'icône de l'entrée du menu dont elle dépend (même début d'adresse)
const SEARCH_PAGES = [
    ...NAV.flatMap((g) => g.items.map((it) => ({ label: it.label, sub: g.label ?? '', href: it.href, icon: it.icon, words: MENU_WORDS[it.href], menu: true }))),
    ...VIEWS.map((v) => ({ ...v, icon: v.icon ?? NAV.flatMap((g) => g.items).find((it) => v.href.split(/[?#]/)[0].startsWith(it.href))?.icon })),
]
function onKey(e: KeyboardEvent) {
    if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k') {
        // Une fenêtre est ouverte : la palette s'ouvrirait sous son voile
        if (modalOpen() && !palette.open) return;
        e.preventDefault();
        // ⌘K de nouveau : referme (comme Échap)
        if (palette.open) (document.activeElement as HTMLElement | null)?.blur();
        palette.open = !palette.open;
    }
}
onMounted(() => window.addEventListener('keydown', onKey));
onUnmounted(() => window.removeEventListener('keydown', onKey));

// ─── Softphone : ouvert depuis la barre du haut ─────────────────────────────
const softphoneEnabled = computed(() => !!(page.props.softphone as { enabled?: boolean } | undefined)?.enabled);
const inCall = computed(() => isInCall());
const now = ref(Date.now());
const clock = setInterval(() => (now.value = Date.now()), 1000);
onUnmounted(() => clearInterval(clock));
const callTime = computed(() => {
    if (softphone.status !== 'established' || !softphone.answeredAt) return '';
    const s = Math.max(0, Math.floor((now.value - softphone.answeredAt) / 1000));
    return `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`;
});
// Appel en cours dans le bouton : le numéro, puis l'étape (« Ça sonne… ») ou la durée une fois en communication
const STEPS: Record<string, string> = { connecting: 'Connexion…', calling: 'Numérotation…', early: 'Message ou sonnerie', ringing: 'Ça sonne…', established: 'En ligne' };
const callNumber = computed(() => {
    const n = softphone.number;
    if (!n) return '';
    return n.startsWith('+') ? formatPhone(n) : /^0\d{9}$/.test(n) ? n.replace(/(\d{2})(?=\d)/g, '$1 ') : n;
});
const callStep = computed(() => (softphone.status === 'established' && callTime.value ? callTime.value : STEPS[softphone.status] ?? 'En appel'));

const onLogout = () => router.flushAll();

// ─── Petits écrans : le menu s'ouvre en tiroir depuis la barre du haut, et se referme en changeant de page ─
const navOpen = ref(false);
watch(() => page.url, () => (navOpen.value = false));

// ─── Thème : clair, sombre ou automatique (celui de l'ordinateur), retenu dans ce navigateur ─
const THEMES = [
    { value: 'light', label: 'Clair', icon: Sun },
    { value: 'dark', label: 'Sombre', icon: Moon },
    { value: 'system', label: 'Automatique', icon: Monitor },
] as const;
const themeOpen = ref(false);
const closeTheme = (e: MouseEvent) => !(e.target as HTMLElement).closest('.theme') && (themeOpen.value = false);
onMounted(() => document.addEventListener('mousedown', closeTheme));
onUnmounted(() => document.removeEventListener('mousedown', closeTheme));
</script>

<template>
    <div class="frame">
        <div v-if="navOpen" class="scrim" @click="navOpen = false" />
        <nav class="side" :class="navOpen && 'open'" aria-label="Menu principal">
            <Link href="/dashboard" class="brand"><span class="logo">118</span>118dash</Link>
            <div v-for="(g, gi) in NAV" :key="gi" class="grp">
                <div v-if="g.label" class="grp-l">{{ g.label }}</div>
                <Link v-for="it in g.items" :key="it.href" :href="it.href" class="nav" :class="isOn(it) && 'on'" :aria-current="isOn(it) ? 'page' : undefined">
                    <component :is="it.icon" class="ni" :size="16" :stroke-width="1.75" />
                    <span class="nl">{{ it.label }}</span>
                    <span v-if="it.red?.()" class="n-red">{{ it.red() }}</span>
                    <span v-else-if="it.grey?.()" class="n-grey">{{ it.grey() }}</span>
                    <span v-else-if="it.dot?.()" class="n-dot" title="Routage à corriger" />
                </Link>
            </div>
        </nav>

        <div class="body">
            <header class="top">
                <button type="button" class="tb icon burger" aria-label="Menu" :aria-expanded="navOpen" @click="navOpen = !navOpen"><Menu :size="17" :stroke-width="1.9" /></button>
                <SearchPalette :pages="SEARCH_PAGES" :placeholder="narrowSearch ? 'Rechercher' : 'Rechercher : appel, numéro, marque, agent, page…'" />
                <div class="top-r">
                    <button v-if="softphoneEnabled" type="button" class="tb" :class="inCall && 'live'" @click="softphone.open = !softphone.open">
                        <Phone :size="15" :stroke-width="2" />
                        <template v-if="inCall"><span v-if="callNumber" class="tb-l tnum">{{ callNumber }}</span><span class="tnum">{{ callStep }}</span></template>
                        <span v-else class="tb-l">Softphone</span>
                        <i class="dot" :class="inCall ? 'red' : softphone.connected ? 'on' : 'off'" :title="softphone.connected ? 'Connecté à notre serveur' : 'Non connecté'" />
                    </button>
                    <button v-if="inCall" type="button" class="tb icon hang" aria-label="Raccrocher" title="Raccrocher" @click="hangup"><PhoneOff :size="15" :stroke-width="2" /></button>
                    <div v-if="themed" class="theme">
                        <button type="button" class="tb icon" aria-label="Thème" title="Thème" :aria-expanded="themeOpen" @click="themeOpen = !themeOpen">
                            <Monitor v-if="themePref === 'system'" :size="16" :stroke-width="1.9" /><Moon v-else-if="isDark" :size="16" :stroke-width="1.9" /><Sun v-else :size="16" :stroke-width="1.9" />
                        </button>
                        <div v-if="themeOpen" class="ui-pop right theme-pop" role="menu">
                            <button v-for="o in THEMES" :key="o.value" type="button" role="menuitemradio" :aria-checked="themePref === o.value" class="ui-opt" :class="themePref === o.value && 'sel'" @click="setTheme(o.value); themeOpen = false">
                                <component :is="o.icon" :size="15" :stroke-width="1.9" /><span>{{ o.label }}</span><Check v-if="themePref === o.value" :size="14" :stroke-width="2.2" class="chk" />
                            </button>
                        </div>
                    </div>
                    <Link :href="logout()" as="button" class="tb icon" aria-label="Déconnexion" title="Déconnexion" data-test="logout-button" @click="onLogout">
                        <LogOut :size="15" :stroke-width="1.9" />
                    </Link>
                </div>
            </header>
            <main :class="WIDTHS[props.width]">
                <slot />
            </main>
        </div>
    </div>
</template>

<style scoped>
.frame { min-height: 100vh; background: var(--bg); color: var(--tx); }

/* ─── Menu ─── */
.side, .top { font-family: var(--ui-font); }
.side { position: fixed; inset: 0 auto 0 0; width: var(--side-w); box-sizing: border-box; padding: 0 12px 16px; overflow-y: auto; display: flex; flex-direction: column; gap: 18px; background: var(--bg-side); border-right: 1px solid var(--line); z-index: 20; font-size: 13.5px; }
.brand { height: var(--top-h); flex: none; display: flex; align-items: center; gap: 10px; padding: 0 8px; color: var(--tx); font-weight: 600; font-size: 14px; letter-spacing: -0.01em; text-decoration: none; }
.logo { width: 24px; height: 24px; border-radius: 7px; background: linear-gradient(135deg, #4f46e5, #6a62ee); color: #fff; font-size: 9.5px; font-weight: 600; display: inline-flex; align-items: center; justify-content: center; }
.grp { display: flex; flex-direction: column; gap: 1px; }
.grp-l { padding: 0 8px 6px; font-size: 12px; font-weight: 500; color: var(--tx-3); }
.nav { display: flex; align-items: center; gap: 10px; height: 30px; padding: 0 8px; border-radius: 6px; color: var(--tx-2); text-decoration: none; font-weight: 500; }
.nav:hover { background: var(--bg-muted); color: var(--tx); }
.nav.on { color: var(--acc-ink); background: var(--acc-bg); }
.ni { flex: none; color: var(--tx-3); }
.nav:hover .ni { color: var(--tx-2); }
.nav.on .ni { color: var(--acc); }
.nl { flex: 1; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.n-red { min-width: 18px; height: 18px; padding: 0 5px; box-sizing: border-box; border-radius: 9px; background: var(--badge); color: #fff; font-size: 11px; font-weight: 600; display: inline-flex; align-items: center; justify-content: center; }
.n-grey { font-size: 12px; color: var(--tx-3); font-weight: 400; }
.n-dot { width: 7px; height: 7px; border-radius: 50%; background: var(--badge); margin-right: 5px; }

/* ─── Barre du haut ─── */
.body { margin-left: var(--side-w); min-width: 0; }
.top { position: sticky; top: 0; z-index: 15; height: var(--top-h); box-sizing: border-box; display: flex; align-items: center; gap: 24px; padding: 0 32px; background: var(--bg); border-bottom: 1px solid var(--line); font-size: 13.5px; }
.top-r { margin-left: auto; display: flex; align-items: center; gap: 8px; }
.tb { display: inline-flex; align-items: center; gap: 7px; height: 32px; padding: 0 12px; box-sizing: border-box; border: 1px solid var(--line-2); border-radius: 8px; background: var(--bg); color: var(--tx-2); font-weight: 500; font-size: 13px; white-space: nowrap; box-shadow: var(--shadow-1); }
.tb:hover { color: var(--tx); border-color: var(--line-3); }
.tb.icon { width: 32px; padding: 0; justify-content: center; }
.tb.live { color: var(--neg); border-color: color-mix(in srgb, var(--neg) 35%, var(--line-2)); }
.tb.hang { background: var(--badge); border-color: var(--badge); color: #fff; }
.tb.hang:hover { color: #fff; filter: brightness(1.08); }
.tnum { font-variant-numeric: tabular-nums; }
.dot { width: 7px; height: 7px; border-radius: 50%; }
.dot.on { background: var(--pos); }
.dot.off { background: var(--tx-4); }
.dot.red { background: var(--neg); animation: blink 1.4s ease-in-out infinite; }
@keyframes blink { 50% { opacity: 0.35; } }
:focus-visible { outline: 2px solid var(--acc-line); outline-offset: 1px; }
.theme { position: relative; }
.theme-pop { width: 170px; }
.theme-pop .chk { margin-left: auto; color: var(--acc); }

@media (max-width: 1320px) {
    .top { padding: 0 24px; }
}
.burger, .scrim { display: none; }
/* Petits écrans : menu en tiroir, barre du haut compacte ; les anciennes pages défilent en largeur dans le contenu */
@media (max-width: 900px) {
    .side { transform: translateX(-100%); transition: transform 0.2s ease; z-index: 40; box-shadow: none; }
    .side.open { transform: none; box-shadow: var(--shadow-pop); }
    .scrim { display: block; position: fixed; inset: 0; z-index: 35; background: var(--overlay); }
    .body { margin-left: 0; }
    .top { gap: 8px; padding: 0 12px; }
    .burger { display: inline-flex; flex: none; }
    .tb-l { display: none; }
    .top-r { gap: 6px; margin-left: 0; }
    main { overflow-x: auto; }
}
</style>
