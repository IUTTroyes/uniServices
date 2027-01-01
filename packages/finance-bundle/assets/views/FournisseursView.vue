<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue';
import DataTable from 'primevue/datatable';
import Column from 'primevue/column';
import Button from 'primevue/button';
import Dialog from 'primevue/dialog';
import InputText from 'primevue/inputtext';
import { HeaderComponent, Card, EmptyState, ListSkeleton, ErrorState, ButtonDelete, ValidatedInput, validationRules } from '@components';
import {
    getFinanceDroitsService,
    getFinanceFournisseursService,
    createFinanceFournisseurService,
    updateFinanceFournisseurService,
    deleteFinanceFournisseurService,
} from '@/service/financeService';
import { messageErreurApi } from '@/utils/finance';

/**
 * Référentiel des fournisseurs (raison sociale et n° SIFAC) : consultable par toute personne ayant accès au package,
 * modifiable par le service financier (droit donné par le serveur).
 */
const PAR_PAGE = 20;

const chargement = ref(true);
const erreur = ref('');
const fournisseurs = ref([]);
const total = ref(0);
const page = ref(0);
const filtres = ref({ nomFournisseur: '', numeroFournisseur: '' });
const gerable = ref(false);
const dialogue = ref(false);
const enregistrement = ref(false);
const edition = ref(null); // fiche en cours de modification (null : création)
const form = ref({ nomFournisseur: '', numeroFournisseur: '' });

const valide = computed(() => String(form.value.nomFournisseur).trim() !== '');
const filtre = computed(() => Object.values(filtres.value).some(v => v.trim() !== ''));

let demande = 0; // seule la dernière réponse est affichée
async function charger() {
    const numero = ++demande;
    erreur.value = '';
    const params = { page: page.value + 1, itemsPerPage: PAR_PAGE };
    for (const [cle, valeur] of Object.entries(filtres.value)) if (valeur.trim()) params[cle] = valeur.trim();
    try {
        const reponse = await getFinanceFournisseursService(params);
        if (numero !== demande) return;
        fournisseurs.value = reponse.member;
        total.value = reponse.totalItems;
    } catch (e) {
        if (numero === demande) erreur.value = messageErreurApi(e, 'Impossible de charger les fournisseurs.');
    } finally {
        if (numero === demande) chargement.value = false;
    }
}

let attente = null;
function filtrer() {
    clearTimeout(attente);
    attente = setTimeout(() => { page.value = 0; charger(); }, 300);
}
onBeforeUnmount(() => clearTimeout(attente));

function changerPage(event) {
    page.value = event.page;
    charger();
}

function ouvrir(f = null) {
    edition.value = f;
    form.value = { nomFournisseur: f?.nomFournisseur ?? '', numeroFournisseur: f?.numeroFournisseur ?? '' };
    dialogue.value = true;
}

async function enregistrer() {
    if (!valide.value) return;
    enregistrement.value = true;
    const donnees = { nomFournisseur: form.value.nomFournisseur.trim(), numeroFournisseur: String(form.value.numeroFournisseur).trim() || null };
    try {
        if (edition.value) await updateFinanceFournisseurService(edition.value.id, donnees);
        else await createFinanceFournisseurService(donnees);
        dialogue.value = false;
        await charger();
    } catch {
        // Erreur affichée par apiCall.
    } finally {
        enregistrement.value = false;
    }
}

async function supprimer(f) {
    try {
        await deleteFinanceFournisseurService(f.id);
        if (fournisseurs.value.length === 1 && page.value > 0) page.value -= 1;
        await charger();
    } catch {
        // Erreur affichée par apiCall.
    }
}

onMounted(async () => {
    try {
        gerable.value = (await getFinanceDroitsService()).gererFournisseurs;
    } catch {
        gerable.value = false;
    }
    await charger();
});
</script>

<template>
    <div class="space-y-6">
        <HeaderComponent
            icon="pi pi-building"
            color="emerald"
            titre="Fournisseurs"
            :description="gerable ? 'Référentiel des fournisseurs et de leur numéro SIFAC.' : 'Référentiel des fournisseurs, tenu par le service financier.'"
            :back-url="{ name: 'finance_dashboard' }"
        />

        <ListSkeleton v-if="chargement" />
        <ErrorState v-else-if="erreur" :message="erreur" />

        <Card v-else title="Référentiel" icon="pi pi-building" color="emerald">
            <template v-if="gerable" #header-actions>
                <Button label="Ajouter un fournisseur" icon="pi pi-plus" size="small" @click="ouvrir()" />
            </template>
            <div class="flex flex-wrap gap-2 mb-3">
                <InputText v-model="filtres.nomFournisseur" placeholder="Raison sociale" aria-label="Filtrer par raison sociale" @update:model-value="filtrer" />
                <InputText v-model="filtres.numeroFournisseur" placeholder="N° SIFAC" aria-label="Filtrer par numéro SIFAC" @update:model-value="filtrer" />
            </div>
            <DataTable :value="fournisseurs" data-key="id" class="ui-table-compact" lazy paginator :rows="PAR_PAGE" :first="page * PAR_PAGE" :total-records="total" :always-show-paginator="false" @page="changerPage">
                <template #empty>
                    <EmptyState
                        :title="filtre ? 'Aucun fournisseur trouvé' : 'Aucun fournisseur'"
                        :description="filtre ? 'Modifiez la recherche.' : 'Le référentiel est vide.'"
                        icon="pi pi-building"
                        :compact="true"
                        :action-label="gerable && !filtre ? 'Ajouter un fournisseur' : undefined"
                        action-icon="pi pi-plus"
                        @action="ouvrir()"
                    />
                </template>
                <Column field="nomFournisseur" header="Raison sociale" />
                <Column header="N° SIFAC">
                    <template #body="{ data }">{{ data.numeroFournisseur || '—' }}</template>
                </Column>
                <Column v-if="gerable" header="Actions" body-class="text-right" header-class="text-right">
                    <template #body="{ data }">
                        <div class="flex justify-end gap-1">
                            <Button icon="pi pi-pencil" severity="secondary" text rounded :aria-label="`Modifier ${data.nomFournisseur}`" @click="ouvrir(data)" />
                            <ButtonDelete :tooltip="`Supprimer ${data.nomFournisseur}`" :message="`Supprimer le fournisseur « ${data.nomFournisseur} » ?`" @confirm-delete="supprimer(data)" />
                        </div>
                    </template>
                </Column>
            </DataTable>
        </Card>

        <Dialog v-model:visible="dialogue" :header="edition ? 'Modifier le fournisseur' : 'Nouveau fournisseur'" modal class="w-full max-w-md">
            <form id="form-fournisseur" class="q-form" @submit.prevent="enregistrer">
                <ValidatedInput v-model="form.nomFournisseur" name="fournisseur-nom" label="Raison sociale" :input-attrs="{ maxlength: 255 }" :rules="[validationRules.required, validationRules.maxLength(255)]" compact />
                <ValidatedInput v-model="form.numeroFournisseur" name="fournisseur-numero" label="N° fournisseur SIFAC" :input-attrs="{ maxlength: 50 }" :rules="[validationRules.maxLength(50)]" compact />
            </form>
            <template #footer>
                <Button label="Annuler" severity="secondary" outlined @click="dialogue = false" />
                <Button type="submit" form="form-fournisseur" label="Enregistrer" :disabled="!valide" :loading="enregistrement" />
            </template>
        </Dialog>
    </div>
</template>
