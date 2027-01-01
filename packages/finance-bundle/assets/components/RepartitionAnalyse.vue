<script setup>
import { computed, ref } from 'vue';
import Chart from 'primevue/chart';
import Button from 'primevue/button';
import DataTable from 'primevue/datatable';
import Column from 'primevue/column';
import { Card, EmptyState } from '@components';
import { formatMontant } from '@/utils/finance';

/**
 * Montants engagés et en instruction par catégorie : barres empilées, ou tableau complet (repli accessible).
 * Le graphique garde les `limite` premières catégories et regroupe le reste dans « Autres ».
 */
const props = defineProps({
    titre: { type: String, required: true },
    sousTitre: { type: String, default: '' },
    icone: { type: String, default: 'pi pi-chart-bar' },
    /** [{ libelle, engage, instruction, nombre }] */
    lignes: { type: Array, default: () => [] },
    /** Barres horizontales (catégories) ou verticales (chronologie). */
    horizontal: { type: Boolean, default: true },
    limite: { type: Number, default: 0 },
    entete: { type: String, default: 'Catégorie' },
});

// Palette validée (daltonisme) : la couleur suit la série, jamais le rang.
const SERIES = [
    { champ: 'engage', libelle: 'Engagé', couleur: '#2a78d6' },
    { champ: 'instruction', libelle: 'En instruction', couleur: '#1baf7a' },
];
const ENCRE = '#64748b';
const GRILLE = 'rgba(100, 116, 139, 0.18)';
// Graduations sans centimes : le montant exact reste dans l'infobulle et le tableau.
const graduation = new Intl.NumberFormat('fr-FR', { style: 'currency', currency: 'EUR', maximumFractionDigits: 0 });

const enTableau = ref(false);

const affichees = computed(() => {
    if (!props.limite || props.lignes.length <= props.limite + 1) return props.lignes;
    const reste = props.lignes.slice(props.limite);
    const somme = (champ) => reste.reduce((t, l) => t + l[champ], 0);
    return [...props.lignes.slice(0, props.limite), { libelle: `Autres (${reste.length})`, engage: somme('engage'), instruction: somme('instruction') }];
});

const donnees = computed(() => ({
    labels: affichees.value.map(l => l.libelle),
    datasets: SERIES.map(s => ({
        label: s.libelle,
        data: affichees.value.map(l => l[s.champ]),
        backgroundColor: s.couleur,
        borderRadius: 4,
        maxBarThickness: 22,
    })),
}));

const options = computed(() => {
    const montants = { stacked: true, beginAtZero: true, grid: { color: GRILLE }, ticks: { color: ENCRE, callback: v => graduation.format(v) } };
    const categories = { stacked: true, grid: { display: false }, ticks: { color: ENCRE } };
    return {
        indexAxis: props.horizontal ? 'y' : 'x',
        responsive: true,
        maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false, axis: props.horizontal ? 'y' : 'x' },
        plugins: {
            legend: { position: 'bottom', labels: { color: ENCRE, usePointStyle: true } },
            tooltip: { callbacks: { label: c => `${c.dataset.label} : ${formatMontant(c.raw)}` } },
        },
        scales: props.horizontal ? { x: montants, y: categories } : { x: categories, y: montants },
    };
});

const hauteur = computed(() => (props.horizontal ? `${Math.max(12, affichees.value.length * 2.25 + 4)}rem` : '18rem'));
</script>

<template>
    <Card :title="titre" :subtitle="sousTitre" :icon="icone" color="emerald">
        <template v-if="lignes.length" #header-actions>
            <Button :label="enTableau ? 'Graphique' : 'Tableau'" :icon="enTableau ? 'pi pi-chart-bar' : 'pi pi-table'" severity="secondary" text size="small" @click="enTableau = !enTableau" />
        </template>
        <EmptyState v-if="!lignes.length" title="Aucune donnée" description="Aucune demande engagée ou en instruction sur cette sélection." icon="pi pi-chart-bar" compact />
        <DataTable v-else-if="enTableau" :value="lignes" class="ui-table-compact" scrollable scroll-height="24rem">
            <Column field="libelle" :header="entete">
                <template #body="{ data }">
                    {{ data.libelle }}
                    <span v-if="data.detail" class="block text-sm text-gray-500 dark:text-gray-400">{{ data.detail }}</span>
                </template>
            </Column>
            <Column field="nombre" header="Demandes" body-class="text-right" header-class="text-right" />
            <Column v-for="s in SERIES" :key="s.champ" :header="s.libelle" body-class="text-right" header-class="text-right">
                <template #body="{ data }">{{ formatMontant(data[s.champ]) }}</template>
            </Column>
        </DataTable>
        <div v-else class="relative w-full min-w-0" :style="{ height: hauteur }">
            <Chart type="bar" :data="donnees" :options="options" class="h-full w-full" :aria-label="titre" role="img" />
        </div>
    </Card>
</template>
