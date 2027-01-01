<script setup>
import { ref, computed, watch, onMounted } from 'vue';
import { useRouter } from 'vue-router';
import DataTable from 'primevue/datatable';
import Column from 'primevue/column';
import Button from 'primevue/button';
import Tag from 'primevue/tag';
import Dialog from 'primevue/dialog';
import Select from 'primevue/select';
import { ChartPieIcon } from '@heroicons/vue/24/outline';
import { HeaderComponent, Card, Kpi, EmptyState, ListSkeleton, ErrorState, ButtonDelete, ValidatedInput, validationRules, DepartementBadge, ActionButtonVertical } from '@components';
import { getFinanceBudgetsService, createFinanceBudgetService, updateFinanceBudgetService, deleteFinanceBudgetService } from '@/service/financeService';
import { formatMontant, messageErreurApi, iri, montantApi } from '@/utils/finance';

/**
 * Enveloppes annuelles par département et service : engagé, en instruction et reste disponible.
 * Le service financier saisit les enveloppes ; les valideurs et gestionnaires d'un département suivent la leur.
 */
const router = useRouter();
const courante = new Date().getFullYear();
const ANNEES = [courante + 1, courante, courante - 1, courante - 2].map(a => ({ label: String(a), value: a }));

const annee = ref(courante);
const chargement = ref(true);
const erreur = ref('');
const lignes = ref([]);
const gerable = ref(false);
const edition = ref(null);
const montant = ref(null);
const dialogue = ref(false);
const enregistrement = ref(false);

const avecEnveloppe = computed(() => lignes.value.filter(l => l.enveloppe !== null));
const total = (champ) => avecEnveloppe.value.reduce((somme, l) => somme + l[champ], 0);
const taux = (l) => (l.enveloppe > 0 ? Math.round((l.engage / l.enveloppe) * 100) : (l.engage > 0 ? 100 : 0));
const montantPositif = { validate: (v) => v === null || v === '' || Number(v) >= 0, message: 'L\'enveloppe ne peut pas être négative.' };
const valide = computed(() => montant.value !== null && montant.value !== '' && Number(montant.value) >= 0);

async function charger() {
    erreur.value = '';
    chargement.value = true;
    try {
        const reponse = await getFinanceBudgetsService({ annee: annee.value });
        lignes.value = reponse.lignes ?? [];
        gerable.value = Boolean(reponse.gerable);
    } catch (e) {
        erreur.value = messageErreurApi(e, 'Impossible de charger les budgets.');
    } finally {
        chargement.value = false;
    }
}

function ouvrir(ligne) {
    edition.value = ligne;
    montant.value = ligne.enveloppe;
    dialogue.value = true;
}

async function enregistrer() {
    if (!valide.value) return;
    enregistrement.value = true;
    const l = edition.value;
    try {
        if (l.budgetId) await updateFinanceBudgetService(l.budgetId, { montant: montantApi(montant.value) });
        else await createFinanceBudgetService({ annee: annee.value, montant: montantApi(montant.value), [l.type]: iri(l.type === 'service' ? 'structure_services' : 'structure_departements', l.id) });
        dialogue.value = false;
        await charger();
    } catch {
        // Erreur affichée par apiCall.
    } finally {
        enregistrement.value = false;
    }
}

async function supprimer(ligne) {
    try {
        await deleteFinanceBudgetService(ligne.budgetId);
        await charger();
    } catch {
        // Erreur affichée par apiCall.
    }
}

watch(annee, charger);
onMounted(charger);
</script>

<template>
    <div class="space-y-6">
        <HeaderComponent icon="pi pi-money-bill" color="emerald" titre="Budgets" description="Enveloppe annuelle, montant engagé et reste disponible par département et service." :back-url="{ name: 'finance_dashboard' }">
            <template #actions>
                <ActionButtonVertical :icon="ChartPieIcon" label="Analyse" @click="router.push({ name: 'finance_analyse' })" />
            </template>
        </HeaderComponent>

        <section v-if="avecEnveloppe.length" aria-label="Indicateurs" class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <Kpi label="Enveloppes (TTC)" :value="formatMontant(total('enveloppe'))" icon="pi pi-money-bill" color="blue" />
            <Kpi label="Engagé" :value="formatMontant(total('engage'))" icon="pi pi-shopping-cart" color="teal" />
            <Kpi label="Reste disponible" :value="formatMontant(total('reste'))" icon="pi pi-wallet" :color="total('reste') < 0 ? 'red' : 'emerald'" />
        </section>

        <ListSkeleton v-if="chargement" />
        <ErrorState v-else-if="erreur" :message="erreur" />

        <Card v-else title="Enveloppes" subtitle="Montants TTC des demandes de l'année civile" icon="pi pi-list" color="emerald">
            <template #header-actions>
                <Select v-model="annee" :options="ANNEES" option-label="label" option-value="value" aria-label="Année" size="small" />
            </template>
            <DataTable :value="lignes" data-key="libelle" class="ui-table-compact">
                <template #empty>
                    <EmptyState title="Aucun budget à suivre" description="Le suivi est ouvert au service financier, aux valideurs et aux gestionnaires d'un département." icon="pi pi-money-bill" compact />
                </template>
                <Column header="Département / Service">
                    <template #body="{ data }">
                        <DepartementBadge v-if="data.type === 'departement'" :departement="data" />
                        <span v-else>{{ data.libelle }} <span class="text-sm text-gray-500 dark:text-gray-400">(service)</span></span>
                    </template>
                </Column>
                <Column header="Enveloppe" body-class="text-right" header-class="text-right">
                    <template #body="{ data }">{{ data.enveloppe === null ? '—' : formatMontant(data.enveloppe) }}</template>
                </Column>
                <Column header="Engagé" body-class="text-right" header-class="text-right">
                    <template #body="{ data }">{{ formatMontant(data.engage) }}</template>
                </Column>
                <Column header="En instruction" body-class="text-right" header-class="text-right">
                    <template #body="{ data }">{{ formatMontant(data.instruction) }}</template>
                </Column>
                <Column header="Reste" body-class="text-right" header-class="text-right">
                    <template #body="{ data }">
                        <span v-if="data.enveloppe === null">—</span>
                        <span v-else class="font-semibold">{{ formatMontant(data.reste) }}</span>
                    </template>
                </Column>
                <Column header="Consommation">
                    <template #body="{ data }">
                        <div v-if="data.enveloppe !== null" class="flex items-center gap-2 min-w-40">
                            <div class="h-2 flex-1 rounded-full bg-gray-200 dark:bg-gray-700 overflow-hidden" role="progressbar" :aria-valuenow="Math.min(taux(data), 100)" aria-valuemin="0" aria-valuemax="100" :aria-label="`Consommation ${data.libelle}`">
                                <div class="h-full" :class="data.reste < 0 ? 'bg-red-600' : 'bg-emerald-600'" :style="{ width: `${Math.min(taux(data), 100)}%` }" />
                            </div>
                            <span class="text-sm tabular-nums">{{ taux(data) }} %</span>
                            <Tag v-if="data.reste < 0" value="Dépassé" severity="danger" />
                        </div>
                        <span v-else class="text-sm text-gray-500 dark:text-gray-400">Pas d'enveloppe</span>
                    </template>
                </Column>
                <Column v-if="gerable" header="Actions" body-class="text-right" header-class="text-right">
                    <template #body="{ data }">
                        <div class="flex justify-end gap-1">
                            <Button icon="pi pi-pencil" severity="secondary" text rounded :aria-label="`Définir l'enveloppe de ${data.libelle}`" @click="ouvrir(data)" />
                            <ButtonDelete v-if="data.budgetId" :tooltip="`Supprimer l'enveloppe de ${data.libelle}`" :message="`Supprimer l'enveloppe ${annee} de « ${data.libelle} » ?`" @confirm-delete="supprimer(data)" />
                        </div>
                    </template>
                </Column>
            </DataTable>
        </Card>

        <Dialog v-model:visible="dialogue" :header="`Enveloppe ${annee} — ${edition?.libelle ?? ''}`" modal class="w-full max-w-md">
            <form id="form-budget" class="q-form" @submit.prevent="enregistrer">
                <ValidatedInput v-model="montant" name="budget-montant" label="Enveloppe TTC (€)" :input-attrs="{ type: 'number', min: 0, step: '0.01', inputmode: 'decimal' }" :rules="[validationRules.required, montantPositif]" compact />
            </form>
            <template #footer>
                <Button label="Annuler" severity="secondary" outlined @click="dialogue = false" />
                <Button type="submit" form="form-budget" label="Enregistrer" :disabled="!valide" :loading="enregistrement" />
            </template>
        </Dialog>
    </div>
</template>
