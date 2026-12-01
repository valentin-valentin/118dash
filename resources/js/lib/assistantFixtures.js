/**
 * Assistant : données des états de capture (window.__uiSetState, développement seulement).
 * La base de dev n'a aucune conversation et l'utilisateur assistant_ro y est refusé (plan, C1 et C2) : les conversations
 * sont construites pour le prototype. Les requêtes et leurs résultats sont réels : exécutés sur la base de dev (semaine du
 * lundi 13 au dimanche 19 octobre 2026, dernière semaine complète de la copie), enregistrés dans assistantFixtures.json.
 * Le texte des réponses est écrit d'après ces résultats.
 */
import real from './assistantFixtures.json'

const H = 3600e3
const ago = (ms) => new Date(Date.now() - ms).toISOString()

// Titres proches sans être identiques (pire cas de la liste : mêmes débuts, fins différentes), aucun répété
const TITLES = [
    'Appels décrochés par centre et par jour, du lundi 13 au dimanche 19 octobre, avec la part de chaque centre, la durée moyenne passée par les agents et le nombre de transferts vers les marques',
    'Taux de perte de la semaine dernière',
    'Quelles sources ont le plus de rejets en novembre ?',
    'Pourquoi le bénéfice de mardi est-il si bas ?',
    'Top 20 des marques transférées le samedi',
    'Durée moyenne des appels de Lamia comparée à Madagascar, par semaine depuis septembre',
    'Combien d\'appels au 118 500 hier entre 8 h et 9 h ?',
    'Part des appels de moins de 10 s par source',
    'Appels perdus pendant la première sonnerie',
    'Nombre d\'agents connectés à 9 h chaque jour',
    'Appels décrochés par centre et par jour, du lundi 6 au dimanche 12 octobre',
    'Taux de perte de la semaine dernière, par heure de Paris',
    'Quelles sources ont le plus de rejets en octobre ?',
    'Pourquoi le bénéfice de dimanche est-il si bas ?',
    'Top 20 des marques transférées le dimanche',
    'Durée moyenne des appels du Maroc, par semaine depuis septembre',
    'Combien d\'appels au 118 218 hier entre 8 h et 9 h ?',
    'Part des appels de moins de 10 s par centre',
    'Appels perdus en attente de plus de 2 min',
    'Nombre d\'agents connectés à 14 h chaque jour',
    'Appels décrochés par centre, par source, du 1er au 31 octobre',
    'Taux de perte d\'octobre comparé à septembre',
    'Quelles sources ont le plus de rejets depuis lundi ?',
    'Pourquoi le chiffre d\'affaires de mardi est-il si bas ?',
    'Top 20 des marques transférées en semaine, hors samedi et dimanche',
    'Durée moyenne des appels de Lamia, par agent, en octobre',
    'Combien d\'appels au 118 500 samedi entre 8 h et 9 h ?',
    'Part des appels de moins de 10 s par plateforme',
    'Appels perdus pendant la première sonnerie, par source',
    'Nombre d\'agents connectés à 9 h le samedi',
    'Appels décrochés par centre et par jour, du lundi 29 septembre au dimanche 5 octobre',
    'Taux de perte de la semaine dernière comparé à S-1',
    'Quelles sources ont le plus de rejets le dimanche ?',
    'Pourquoi le bénéfice de mardi est-il plus bas que mardi dernier ?',
    'Top 20 des marques transférées le samedi, en octobre',
    'Durée moyenne des appels de Madagascar, par jour de la semaine',
    'Combien d\'appels au 118 218 samedi entre 8 h et 9 h ?',
    'Part des appels de moins de 10 s par source, en octobre',
    'Appels perdus en attente de plus de 5 min, par heure',
    'Nombre d\'agents connectés à 9 h chaque lundi',
]
const AUTHORS = ['Valentin', 'Sophie Rakotomalala-Andrianarisoa', 'Valentin', null, 'Admin']

/** Rangées de la liste : n conversations, de la plus récente à la plus ancienne. */
export function rows(n = 40, { long = false } = {}) {
    return Array.from({ length: n }, (_, i) => ({
        id: 900 - i,
        // Pire cas « titres longs » : trois titres coupés à 120 caractères par le serveur, de débuts communs et de fins différentes
        title: long && i < 3 ? (i ? `${TITLES[i * 10]}, avec la part de chaque centre, la durée moyenne passée par les agents et les transferts` : TITLES[0]).slice(0, 120) + '...' : TITLES[i % TITLES.length],
        user_name: AUTHORS[i % AUTHORS.length],
        // La 1re rangée (conversation ouverte dans les états) : dernière activité = dernière question de conversation() ; la page la recale par état
        updated_at: ago(i < 3 ? [1.4, 1.9, 2.3][i] * H : i < 6 ? 26 * H : i * 30 * H),
        running: false,
    }))
}

const q = (id, purpose, src) => ({ id, purpose, sql: src.sql, result: src.result ? { ...src.result } : { error: src.error } })

const R1 = real.q1.result
const r1 = Object.fromEntries(R1.rows.map((r) => [r[0], r]))
const T9 = real.q9.result.rows[0]
const tot = Number(T9[0])
const pct = (n, t) => ((100 * n) / t).toLocaleString('fr-FR', { maximumFractionDigits: 1, minimumFractionDigits: 1 })
const fmt = (v) => Number(v).toLocaleString('fr-FR').replace(/ /g, ' ')
const mmss = (s) => `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`
const CENTRES = ['Madagascar', 'Lamia', 'Maroc']
const DAYS = ['lun. 13', 'mar. 14', 'mer. 15', 'jeu. 16', 'ven. 17', 'sam. 18', 'dim. 19']
const centreLine = (name) => {
    const r = r1[name]
    return `| ${name} | ${fmt(r[8])} | ${name === 'Sans centre' ? '—' : `${pct(Number(r[8]), tot)} %`} | ${mmss(Number(r[9]))} | ${fmt(r[10])} |`
}
const dayLine = (d, i) => {
    const v = CENTRES.map((c) => Number(r1[c][i + 1]))
    return `| ${d} | ${v.map(fmt).join(' | ')} | ${fmt(v.reduce((a, b) => a + b, 0))} |`
}

// Réponse construite d'après les résultats réels (q1 : par centre et par jour ; q9 : total des trois centres). Comme la page
// Centres : « Sans centre » hors du Total, parts calculées sur le Total
const ANSWER1 = `**${fmt(tot)} appels décrochés par les trois centres du lundi 13 au dimanche 19 octobre 2026 inclus**, les deux plateformes, appels de test exclus. ${fmt(r1['Sans centre'][8])} autres appels décrochés n'ont pas de centre.

Définition : un appel est décroché quand un agent y a répondu ; il compte pour le centre de cet agent.

| Centre | Décrochés | Part | Durée moy. agent | Transferts |
|---|---|---|---|---|
${CENTRES.map(centreLine).join('\n')}
| **Total** | **${fmt(tot)}** | **100,0 %** | **${mmss(Number(T9[1]))}** | **${fmt(T9[2])}** |
${centreLine('Sans centre')}

Jour par jour, décrochés :

| Jour | ${CENTRES.join(' | ')} | Total |
|---|---|---|---|---|
${DAYS.map(dayLine).join('\n')}
| **Total** | ${CENTRES.map((c) => `**${fmt(r1[c][8])}**`).join(' | ')} | **${fmt(tot)}** |

Réserve : vendredi 17, Lamia et le Maroc n'ont aucun appel décroché ; samedi 18, aucun des trois centres (${fmt(r1['Sans centre'][6])} décrochés, tous sans centre). Ces deux jours sont incomplets dans la base : la semaine est sous-estimée.

Le même découpage, sur la période de votre choix, est sur la page [Centres](/callcenters?period=range&from=2026-10-13&to=2026-10-19).`

const R3 = real.q3.result.rows[0]
const ANSWER2 = `**${fmt(R3[1])} appels perdus sur ${fmt(R3[0])}, soit ${String(R3[2]).replace('.', ',')} %**, du lundi 13 au dimanche 19 octobre 2026 inclus, les deux plateformes, appels de test exclus.

Définition : un appel est perdu quand l'appelant n'a parlé à aucun agent.

Le taux jour par jour est sur le [Dashboard](/dashboard) ; le détail de l'attente est sur [Service](/service).`

/** État « liens » seulement : lien absolu (nouvel onglet) et lien relatif hors liste (rendu en texte simple). */
export const LINKS_TAIL = ' Source : [glossaire public](https://example.org/glossaire). Voir aussi [une page inconnue](/admin/secret).'

/** Conversation complète : 3 échanges de 2 auteurs, réserve, deux tableaux avec Total, requête en erreur, résultat de 200 lignes, réponse perdue. */
export function conversation(id = 900) {
    return {
        id,
        title: TITLES[0].slice(0, 120) + '...',
        cost_usd: 0.4187,
        cost_all: false,
        run_id: null,
        exchanges: [
            {
                question: 'Appels décrochés par centre et par jour, du lundi 13 au dimanche 19 octobre, avec la part de chaque centre, la durée moyenne passée par les agents et le nombre de transferts vers les marques.',
                user_name: 'Valentin', started_at: ago(3.2 * H), finished_at: ago(3.2 * H - 112e3), status: 'done', error: null,
                texts: ['Je compte les appels décrochés par centre et par jour de Paris, du lundi 13 au dimanche 19 octobre.', 'Il n\'existe pas de synthèse par centre toute faite : je repars de la liste des appels, avec la règle du centre de l\'agent.'],
                queries: [
                    q('a1', 'Chercher une synthèse des appels par centre', real.q4),
                    q('a2', 'Appels décrochés par centre et par jour de Paris, durée moyenne passée par les agents et transferts vers les marques, du 13 au 19 octobre', real.q1),
                    q('a3', 'Liste des appels du jeudi 16 octobre (contrôle du découpage par jour)', real.q2),
                    q('a4', 'Premiers appels du jeudi 16 octobre, heure de Paris (contrôle des bornes du jour)', real.q8),
                    q('a5', 'Total des trois centres, hors appels sans centre : décrochés, durée moyenne, transferts', real.q9),
                ],
                answer: ANSWER1,
            },
            {
                question: 'Et le taux de perte sur la même semaine ?',
                user_name: 'Sophie Rakotomalala-Andrianarisoa', started_at: ago(2.9 * H), finished_at: ago(2.9 * H - 41e3), status: 'done', error: null,
                texts: [],
                queries: [q('b1', 'Appels, perdus et taux de perte du 13 au 19 octobre', real.q3)],
                answer: ANSWER2,
            },
            // Réponse perdue : le processus s'est arrêté avant d'enregistrer l'échange ; seule la question reste (AssistantController, « lost »)
            {
                question: 'Merci. Et pour le samedi 18, d\'où vient le trou ?',
                user_name: 'Valentin', started_at: ago(1.4 * H), finished_at: null, status: 'error',
                error: { message: 'La réponse s\'est interrompue sur le serveur.' },
                texts: [],
                queries: [],
                answer: null,
            },
        ],
    }
}

/** Troisième échange enregistré en erreur (fin de boucle dite par le serveur), avec ce qui a été fait avant. */
export function failedExchange(message, extra = {}) {
    return {
        question: 'Merci. Et pour le samedi 18, d\'où vient le trou ?',
        user_name: 'Valentin', started_at: ago(1.4 * H), finished_at: ago(1.4 * H - 74e3), status: 'error',
        error: { message },
        texts: ['Je compte les appels du samedi 18 heure par heure, puis je compare au samedi précédent.'],
        queries: [q('c1', 'Appels du samedi 18 octobre par heure de Paris', real.q5)],
        answer: null,
        ...extra,
    }
}

/** n requêtes réelles, avec leur objet (boucle sans réponse). */
export function manyQueries(n) {
    const src = [['Appels du samedi 18 octobre par heure de Paris', real.q5], ['Appels du samedi 11 octobre par heure de Paris (comparaison)', real.q6], ['Appels et dernier appel par plateforme le samedi 18 octobre', real.q7]]
    return Array.from({ length: n }, (_, i) => q(`m${i}`, src[i % 3][0], src[i % 3][1]))
}

/** Échange en cours, sous forme d'événements du suivi (run). */
export function liveEvents(stage) {
    const t0 = Date.now() - (stage === 'reflexion' ? 4e3 : 167e3)
    const ev = []
    if (stage === 'reflexion') return { t0, ev }
    ev.push({ type: 'text', text: 'Je compte les appels du samedi 18 par heure de Paris, puis je compare au samedi précédent.', at: t0 + 9e3 })
    ev.push({ type: 'query', id: 'l1', purpose: 'Appels du samedi 18 octobre par heure de Paris', sql: real.q5.sql, at: t0 + 15e3 })
    ev.push({ type: 'result', id: 'l1', ...real.q5.result, at: t0 + 18e3 })
    ev.push({ type: 'query', id: 'l2', purpose: 'Appels du samedi 11 octobre par heure de Paris (comparaison)', sql: real.q6.sql, at: t0 + 40e3 })
    ev.push({ type: 'result', id: 'l2', ...real.q6.result, at: t0 + 44e3 })
    ev.push({ type: 'query', id: 'l3', purpose: 'Appels et dernier appel par plateforme le samedi 18 octobre', sql: real.q7.sql, at: t0 + 80e3 })
    return { t0, ev }
}

export { real }
