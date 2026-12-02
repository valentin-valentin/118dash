import { nextTick, onBeforeUnmount, onMounted, watchEffect } from 'vue'
import { de, httpMessage, nf, sendFailure, serverOnly } from './sources'

/**
 * États déclarés des pages Sources pour les contrôles et les captures (npm run ui:check, ui:shots ; développement seulement) :
 * window.__uiStates (noms des états possibles sur la page affichée) et window.__uiSetState(nom) (promesse résolue une fois
 * l'état affiché). Aucun état n'écrit en base : les erreurs d'envoi sont posées dans la fenêtre, la validation du formulaire
 * échoue avant tout enregistrement, le lien de stats est un calcul (aucune écriture).
 */
// Erreur posée par les états : celle que la page écrit pour une réponse 500 (revues N8, O2, finition 1)
export const ERR = httpMessage(500)
const ERR500 = Object.assign(new Error(ERR), { errors: null })
// État « charge » : maintenant figé au 19/10 18:00 UTC (20 h Paris), jour chargé de la copie de la base (revues N1, O1)
export const CHARGE_AT = '2026-10-19T18:00:00Z'
export const wait = (ms) => new Promise((r) => setTimeout(r, ms))
export async function until(fn, ms = 30000) {
    const t0 = Date.now()
    while (!fn()) {
        if (Date.now() - t0 > ms) throw new Error('état non atteint')
        await wait(50)
    }
}

// set : { nom: async () => … } ; keep(nom) : l'état existe-t-il sur cette page (relu quand les données arrivent)
export function declareStates(set, keep = () => true) {
    if (!import.meta.env.DEV) return
    let stop = null
    onMounted(() => {
        stop = watchEffect(() => {
            window.__uiStates = Object.keys(set).filter((n) => keep(n))
        })
        window.__uiSetState = async (n) => {
            await set[n]()
            await nextTick()
            await wait(80)
        }
    })
    onBeforeUnmount(() => {
        stop?.()
        delete window.__uiStates
        delete window.__uiSetState
    })
}

/**
 * Bloc Mouvements (liste et fiche) : mv = ref du composant MovementsBlock (exposé), f = filtres de la page.
 * Filtres, tri, période (menu ouvert), recherche, recherche vide, page 2, chargement, erreur, erreur d'envoi du motif.
 */
export function movementStates(mv, f, signed) {
    const ready = () => until(() => mv.value && mv.value.items && !mv.value.loading)
    const settle = async () => {
        await wait(400)
        await until(() => !mv.value.loading)
    }
    const set = async (o) => {
        await ready()
        Object.assign(f, o)
        await settle()
    }
    const states = {
        'mv-chargement': async () => { await ready(); Object.assign(mv.value, { items: null, error: '' }) },
        'mv-erreur': async () => { await ready(); Object.assign(mv.value, { items: null, error: ERR }) },
        'mv-paiements': () => set({ mv_kind: 'payment' }),
        'mv-ajouts': () => set({ mv_kind: 'credit' }),
        'mv-transferts': () => set({ mv_kind: 'transfer' }),
        'mv-tri-montant': () => set({ mv_sort: 'amount' }),
        'mv-periode': async () => {
            await ready()
            const it = mv.value.items
            const d = (m) => m.at.slice(0, 10)
            await set({ mv_from: d(it[Math.min(it.length - 1, 8)]), mv_to: d(it[Math.min(it.length - 1, 2)]) })
            mv.value.periodOpen = true
        },
        'mv-motif': async () => {
            await ready()
            const m = mv.value.items.find((x) => x.motif)
            await set({ mv_q: m ? m.motif.split(/\s+/)[0] : 'virement' })
        },
        'mv-vide': () => set({ mv_q: 'zzqxw' }),
        'mv-page-2': async () => {
            await ready()
            mv.value.go(2)
            await settle()
        },
        'motif-erreur': async () => {
            await ready()
            mv.value.openEdit(mv.value.items[0])
            await nextTick()
            mv.value.motifDlg.motif = `${mv.value.motifDlg.motif} (corrigé)`
            mv.value.motifDlg.error = sendFailure('le motif', ERR500)
        },
    }
    if (!signed) {
        states['mv-source'] = async () => {
            await ready()
            await set({ mv_source: mv.value.sourceOptions[1].value })
        }
    }
    const has = () => !!mv.value && mv.value.total > 0
    const keep = (n) => {
        if (n === 'mv-page-2') return has() && mv.value.pager.last_page > 1
        return has()
    }
    return { states, keep }
}

/** Fenêtre Nouveau mouvement : dlg = ref de MovementDialog (exposé), openDlg(mode) l'ouvre ; srcs = sources de la page. */
export function movementDialogStates(dlg, openDlg, srcs) {
    const opened = async (mode) => {
        await until(() => srcs().length)
        openDlg(mode)
        await nextTick()
        await nextTick()
        await until(() => dlg.value)
        const d = dlg.value
        if (d.mode !== mode) {
            d.mode = mode
            await nextTick()
        }
        return d
    }
    // Source à payer : une source au solde positif (Mehdi 2), sinon la première
    const payee = () => srcs().find((s) => s.solde > 0 && s.last_transfer_to) ?? srcs().find((s) => s.solde > 0) ?? srcs()[0]
    // Montant tel que le champ le réécrit une fois quitté (« 1 710,00 », revue O2)
    const amount = (s) => nf(s.solde > 0 ? Math.round(s.solde) : 1000, 2).replace(/\u00a0/g, ' ')
    return {
        'mouvement-paiement': async () => {
            const d = await opened('payment')
            const s = payee()
            if (d.src == null) d.src = s.id
            d.amount = amount(d.byId[d.src])
        },
        'mouvement-ajout': async () => {
            const d = await opened('credit')
            if (d.src == null) d.src = payee().id
            d.amount = '1 500,00'
        },
        'mouvement-transfert': async () => {
            const d = await opened('transfer')
            if (d.src == null || d.to == null) {
                d.src = payee().id
                await nextTick()
            }
        },
        'mouvement-montant-invalide': async () => {
            const d = await opened('payment')
            if (d.src == null) d.src = payee().id
            d.amount = 'abc'
            await d.submit()
        },
        'mouvement-erreur-envoi': async () => {
            const d = await opened('payment')
            if (d.src == null) d.src = payee().id
            d.amount = amount(d.byId[d.src])
            d.error = sendFailure('le débit', ERR500)
        },
        // Après un transfert : la fenêtre propose le paiement de la source qui a reçu (soldes calculés, rien n'est envoyé).
        // Vers : la dernière destination de la source de départ, comme le préremplissage réel (règle O11 ; revue O3, finition 1)
        'transfert-enregistre': async () => {
            const d = await opened('transfer')
            if (d.src == null) {
                d.src = payee().id
                await nextTick()
            }
            const a = d.byId[d.src]
            const b = d.byId[d.to] ?? d.byId[a.last_transfer_to] ?? srcs().find((s) => s.id !== a.id && s.balance_tracked !== false)
            const x = a.solde > 0 ? a.solde : 1000
            d.done = { from: a.name, to: b, fromSolde: a.solde - x, toSolde: b.solde + x, amount: x }
        },
    }
}

/** Fenêtre Lien de stats : le lien est un calcul (aucune écriture) ; sans présélection, le premier partenaire est coché. */
export function linkStates(dlg, openDlg) {
    return {
        'lien-cree': async () => {
            openDlg()
            await nextTick()
            await until(() => dlg.value)
            if (!dlg.value.picked.length) {
                await until(() => dlg.value.groups.length)
                dlg.value.picked = [...dlg.value.groups[0].ids]
            }
            await nextTick()
            await dlg.value.make()
        },
    }
}

/**
 * Éditeur de répartition (liste et fiche) : ed = ref de SplitEditor (exposé), openEd() l'ouvre sur une source à deux
 * Provider · Company (Mehdi). Rien n'est envoyé : la modification, l'ajout, l'erreur d'envoi et le retour « enregistrée » sont
 * posés dans la fenêtre ; la confirmation de retrait suppose 4 numéros attribués au premier Provider · Company (la copie de la
 * base n'en a aucun en ce moment).
 */
export function splitStates(ed, openEd) {
    const opened = async () => {
        await until(() => ed.value)
        openEd()
        await nextTick()
        await until(() => ed.value.open && ed.value.rows.length)
        return ed.value
    }
    return {
        repartition: () => opened(),
        'repartition-modifiee': async () => {
            const e = await opened()
            e.rows[0].weight = String(Number(e.rows[0].weight) + 2)
        },
        'repartition-recherche': async () => {
            const e = await opened()
            e.q = 'even'
            await nextTick()
            e.searchOpen = true
        },
        'repartition-ajout': async () => {
            const e = await opened()
            e.addFirst()
        },
        'repartition-retrait': async () => {
            const e = await opened()
            e.rows[0].assigned = 4
            e.remove(e.rows[0])
        },
        'repartition-erreur': async () => {
            const e = await opened()
            e.rows[0].weight = String(Number(e.rows[0].weight) + 1)
            e.error = sendFailure('la répartition', ERR500, 'enregistrée')
        },
        'repartition-enregistree': async () => {
            const e = await opened()
            e.open = false
            e.flash({ text: `Répartition ${de(e.src.name)} enregistrée`, undo: { s: e.src, before: [], prev: [] } })
        },
    }
}

/**
 * Notre serveur seulement (liste Sources) : état du serveur posé dans les données de la page (rien n'est écrit), sur une source
 * dont toute la répartition est static_routing (Interne et Test 3 dans la copie de la base ; sinon la première source qui a une
 * répartition est simulée ainsi). Tableau : serveur utilisable, désactivé, coupé à la main, en panne ; fenêtre de répartition
 * avec l'avertissement, serveur utilisable et en panne.
 *   ready() : données chargées ; data() : réponse de /data/sources ; openSplit(source) : ouvre l'éditeur ; ed : ref de SplitEditor.
 */
export function serverStates(ready, data, openSplit, ed) {
    const exposed = () => {
        const list = data().items
        let s = list.find((x) => serverOnly(x.split))
        if (!s) {
            s = list.find((x) => x.split.length)
            s.split = s.split.map((p) => ({ ...p, provider: { ...p.provider, static_routing: true } }))
        }
        return s
    }
    const server = async (reason) => {
        await ready()
        data().server = reason ? { usable: false, reason } : { usable: true, reason: null }
        return exposed()
    }
    const editor = async (reason) => {
        const s = await server(reason)
        await until(() => ed.value)
        openSplit(s)
        await nextTick()
        await until(() => ed.value.open)
    }
    return {
        'serveur-seulement': () => server(null),
        'serveur-desactive': () => server('disabled'),
        'serveur-coupe': () => server('manual_off'),
        'serveur-en-panne': () => server('down'),
        'repartition-serveur-seulement': () => editor(null),
        'repartition-serveur-en-panne': () => editor('down'),
    }
}
