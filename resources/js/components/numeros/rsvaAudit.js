// Audit RSVA (vue de la page Numéros) : vérifie auprès de l'API Numero08 que nos numéros sont toujours officiellement en
// service, au bon tarif. Rien n'est stocké. L'état vit dans ce module : l'audit continue quand on change de vue, et
// l'onglet de la vue montre sa progression.
import { computed, reactive } from 'vue'
import { getJson } from '@/lib/numeros'

// 4 requêtes simultanées ; départs espacés de 520 ms (l'API autorise 120 appels / min) ; pause de 30 s sur un refus de débit
const CONCURRENCY = 4
const MIN_INTERVAL_MS = 520
const RATE_LIMIT_WAIT_MS = 30000

export const GROUPS = [
    { key: 'inactive', label: 'Hors service', tip: 'Retiré, fermé ou sans service déclaré au registre' },
    { key: 'bad_tariff', label: 'Mauvais tarif', tip: 'En service, mais pas au tarif attendu (0,80 € / min, code D080)' },
    { key: 'unknown', label: 'Inconnus', tip: 'Absent du registre, ou aucun état en vigueur' },
    { key: 'error', label: 'Erreurs de vérification', tip: "L'API Numero08 n'a pas répondu (le numéro n'a pas été vérifié)" },
    { key: 'active', label: 'En service', tip: 'Service déclaré, au tarif attendu (0,80 € / min, code D080)' },
]

export const audit = reactive({ rows: [], running: false, stop: false, paused: false, finishedAt: null, stoppedAt: null, error: '' })
export const done = computed(() => audit.rows.filter((r) => r.group).length)
// Vérifiés : les numéros qui ont un statut officiel ; une erreur de vérification n'en est pas un (revue O1, finition 3)
export const failed = computed(() => audit.rows.filter((r) => r.group === 'error').length)
export const problems = computed(() => audit.rows.filter((r) => r.group === 'inactive' || r.group === 'bad_tariff').length)
export const minutesFor = (n) => Math.ceil((n * MIN_INTERVAL_MS) / 60000)
const sleep = (ms) => new Promise((r) => setTimeout(r, ms))

async function status(id) {
    const r = await fetch(`/data/phonenumbers/${id}/rsva-status`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
    return { status: r.status, data: r.ok ? await r.json() : null }
}

export async function startAudit(url) {
    Object.assign(audit, { running: true, stop: false, paused: false, finishedAt: null, stoppedAt: null, error: '' })
    try {
        audit.rows = (await getJson(url)).map((n) => ({ ...n, group: null }))
        let next = 0
        let nextSlot = 0
        let pausedUntil = 0
        const slot = async () => {
            const at = Math.max(Date.now(), nextSlot, pausedUntil)
            nextSlot = at + MIN_INTERVAL_MS
            await sleep(at - Date.now())
        }
        const worker = async () => {
            while (!audit.stop && next < audit.rows.length) {
                const row = audit.rows[next++]
                while (!audit.stop) {
                    await slot()
                    if (audit.stop) return
                    let res
                    try {
                        res = await status(row.id)
                    } catch {
                        res = { status: 0, data: null }
                    }
                    if (res.status === 429) {
                        pausedUntil = Math.max(pausedUntil, Date.now() + RATE_LIMIT_WAIT_MS)
                        audit.paused = true
                        continue
                    }
                    audit.paused = false
                    Object.assign(row, res.data ?? { group: 'error', error: "Le panel n'a pas répondu", detail: res.status ? `HTTP ${res.status}` : 'Pas de réponse' })
                    break
                }
            }
        }
        await Promise.all(Array.from({ length: CONCURRENCY }, worker))
        if (audit.stop) audit.stoppedAt = new Date().toISOString()
        else audit.finishedAt = new Date().toISOString()
    } catch (e) {
        audit.error = e.message
    } finally {
        audit.running = false
        audit.paused = false
    }
}

export const stopAudit = () => (audit.stop = true)

// Quitter la page pendant un audit : le navigateur demande confirmation
window.addEventListener('beforeunload', (e) => audit.running && e.preventDefault())
