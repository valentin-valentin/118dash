#!/usr/bin/env node
// Hook PreToolUse (Bash) : accepte sans demande d'autorisation une commande dont chaque `cd` va
// dans le projet 118dash ou dans le dossier de travail des sessions Claude de ce projet.
// Tout autre cas : aucune sortie, la règle d'autorisation normale s'applique (rien n'est refusé).
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'

const ROOTS = ['/Users/vmb/sites/118dash', '/private/tmp/claude-501/-Users-vmb-sites-118dash', '/tmp/claude-501/-Users-vmb-sites-118dash']

let input
try {
    input = JSON.parse(readFileSync(0, 'utf8'))
} catch {
    process.exit(0)
}
const cmd = input?.tool_input?.command
if (typeof cmd !== 'string') process.exit(0)

// Toutes les cibles de `cd` : en début de commande ou après ; && || | ( ou un retour à la ligne
const targets = [...cmd.matchAll(/(?:^|[;&|(\n]\s*)cd\s+("[^"]*"|'[^']*'|[^\s;&|)]+)/g)].map((m) => m[1].replace(/^["']|["']$/g, ''))
if (!targets.length) process.exit(0)

const cwd = input?.cwd || process.cwd()
const ok = targets.every((t) => {
    if (t.includes('$') || t.includes('`') || t.startsWith('~') || t === '-') return false
    const abs = resolve(cwd, t)
    return ROOTS.some((r) => abs === r || abs.startsWith(r + '/'))
})
if (!ok) process.exit(0)

process.stdout.write(JSON.stringify({
    hookSpecificOutput: {
        hookEventName: 'PreToolUse',
        permissionDecision: 'allow',
        permissionDecisionReason: 'cd dans le projet ou le dossier de travail de la session',
    },
}))
