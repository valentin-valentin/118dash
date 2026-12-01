<script setup>
import DetailDialog from './DetailDialog.vue'

/**
 * Fiche des touches d'une page (ouverte par « ? »), en deux colonnes.
 *   groups : [{ title, rows: [[touches (texte, « · » sépare deux touches), libellé]] }]
 */
const open = defineModel('open', { type: Boolean, default: false })
defineProps({ groups: { type: Array, required: true }, title: { type: String, default: 'Raccourcis clavier' } })
const keysOf = (k) => String(k).split(' · ')
</script>

<template>
    <DetailDialog v-model:open="open" :title="title" fit>
        <div class="ss">
            <section v-for="g in groups" :key="g.title">
                <h4 class="ui-dlg-h4">{{ g.title }}</h4>
                <dl>
                    <div v-for="r in g.rows" :key="r[1]">
                        <dt><span v-for="k in keysOf(r[0])" :key="k" class="ui-kbd">{{ k }}</span></dt>
                        <dd>{{ r[1] }}</dd>
                    </div>
                </dl>
            </section>
        </div>
    </DetailDialog>
</template>

<style scoped>
.ss { display: grid; grid-template-columns: repeat(2, minmax(0, 360px)); gap: 20px 36px; padding: 18px 20px 24px; }
dl { margin: 0; display: grid; gap: 7px; font-size: 13px; }
/* Rangées de hauteur entière (20 px) : un pas régulier d'une rangée à l'autre, quelle que soit la touche (D14) */
dl div { display: grid; grid-template-columns: 96px minmax(0, 1fr); gap: 12px; align-items: center; min-height: 20px; }
dt { display: flex; gap: 4px; flex-wrap: wrap; }
dd { margin: 0; line-height: 20px; color: var(--tx-2); }
@media (max-width: 900px) {
    .ss { grid-template-columns: minmax(0, 1fr); padding: 14px; }
}
</style>
