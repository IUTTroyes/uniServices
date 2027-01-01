<script setup>
import { ref, computed, onMounted } from 'vue';
import DataTable from 'primevue/datatable';
import Column from 'primevue/column';
import Button from 'primevue/button';
import Tag from 'primevue/tag';
import Message from 'primevue/message';
import Dialog from 'primevue/dialog';
import { HeaderComponent, Card, EmptyState, ListSkeleton, ErrorState, ButtonDelete, ValidatedInput, validationRules } from '@components';
import {
    getFinanceDroitsService,
    getFinanceTauxTvaService,
    createFinanceTauxTvaService,
    updateFinanceTauxTvaService,
    deleteFinanceTauxTvaService,
    getFinanceNotificationsService,
    updateFinanceNotificationService,
} from '@/service/financeService';
import { messageErreurApi } from '@/utils/finance';

/**
 * Configuration du package : taux de TVA proposés à la saisie d'une demande (gérés par le service financier).
 * Une demande recopie le taux choisi : modifier, désactiver ou supprimer un taux ne change pas les demandes existantes.
 */

const chargement = ref(true);
const erreur = ref('');
const taux = ref([]);
const notifications = ref([]);
const gerable = ref(false); // réservé au service financier (réponse du serveur)
const dialogue = ref(false);
const enregistrement = ref(false);
const edition = ref(null); // taux en cours de modification (null : création)
const form = ref({ taux: null, libelle: '', actif: true, parDefaut: false });

const tauxBorne = { validate: (v) => v === null || v === '' || (Number(v) >= 0 && Number(v) <= 100), message: 'Le taux doit être compris entre 0 et 100 %.' };
const valide = computed(() => form.value.taux !== null && form.value.taux !== '' && String(form.value.libelle).trim() !== '');
const formatTaux = (t) => `${Number(t).toLocaleString('fr-FR', { minimumFractionDigits: 0, maximumFractionDigits: 2 })} %`;

async function charger() {
    erreur.value = '';
    chargement.value = true;
    try {
        const [liste, droits] = await Promise.all([getFinanceTauxTvaService(), getFinanceDroitsService()]);
        taux.value = liste;
        gerable.value = droits.gererTauxTva;
        notifications.value = await getFinanceNotificationsService();
    } catch (e) {
        erreur.value = messageErreurApi(e, 'Impossible de charger les taux de TVA.');
    } finally {
        chargement.value = false;
    }
}

function ouvrir(t = null) {
    edition.value = t;
    form.value = t
        ? { taux: Number(t.taux), libelle: t.libelle, actif: t.actif, parDefaut: t.parDefaut }
        : { taux: null, libelle: '', actif: true, parDefaut: taux.value.length === 0 };
    dialogue.value = true;
}

async function enregistrer() {
    if (!valide.value) return;
    enregistrement.value = true;
    const donnees = { taux: String(form.value.taux), libelle: form.value.libelle.trim(), actif: form.value.actif, parDefaut: form.value.parDefaut };
    try {
        if (edition.value) await updateFinanceTauxTvaService(edition.value.id, donnees);
        else await createFinanceTauxTvaService(donnees);
        dialogue.value = false;
        await charger();
    } catch {
        // Erreur affichée par apiCall.
    } finally {
        enregistrement.value = false;
    }
}

async function basculer(t) {
    try {
        await updateFinanceTauxTvaService(t.id, { actif: !t.actif });
        await charger();
    } catch {
        // Erreur affichée par apiCall.
    }
}

async function reglerNotification(n, actif) {
    if (actif === n.actif) return;
    try {
        await updateFinanceNotificationService(n.type, actif);
        n.actif = actif;
    } catch {
        // Erreur affichée par apiCall.
    }
}

async function supprimer(t) {
    try {
        await deleteFinanceTauxTvaService(t.id);
        await charger();
    } catch {
        // Erreur affichée par apiCall.
    }
}

onMounted(charger);
</script>

<template>
    <div class="space-y-6">
        <HeaderComponent
            icon="pi pi-sliders-h"
            color="emerald"
            titre="Configuration — Finances & Achats"
            description="Taux de TVA proposés à la saisie d'une demande d'achat et notifications du circuit."
            :back-url="{ name: 'finance_dashboard' }"
        />

        <Message v-if="!chargement && !erreur && !gerable" severity="info" :closable="false">
            Les taux de TVA et les notifications sont communs à tout l'établissement : seul le service financier les modifie.
        </Message>

        <ListSkeleton v-if="chargement" />
        <ErrorState v-else-if="erreur" :message="erreur" />

        <Card v-else title="Taux de TVA" subtitle="Seuls les taux actifs sont proposés ; le taux par défaut est présélectionné" icon="pi pi-percentage" color="emerald">
            <template v-if="gerable" #header-actions>
                <Button label="Ajouter un taux" icon="pi pi-plus" size="small" @click="ouvrir()" />
            </template>
            <DataTable :value="taux" data-key="id" class="ui-table-compact">
                <template #empty>
                    <EmptyState title="Aucun taux de TVA" description="Ajoutez les taux applicables (20 %, 10 %, 5,5 %…)." icon="pi pi-percentage" :compact="true" :action-label="gerable ? 'Ajouter un taux' : undefined" action-icon="pi pi-plus" @action="ouvrir()" />
                </template>
                <Column field="libelle" header="Libellé" />
                <Column field="taux" header="Taux" body-class="text-right" header-class="text-right">
                    <template #body="{ data }">{{ formatTaux(data.taux) }}</template>
                </Column>
                <Column header="État">
                    <template #body="{ data }">
                        <div class="flex gap-2">
                            <Tag :value="data.actif ? 'Actif' : 'Désactivé'" :severity="data.actif ? 'success' : 'secondary'" />
                            <Tag v-if="data.parDefaut" value="Par défaut" severity="info" />
                        </div>
                    </template>
                </Column>
                <Column v-if="gerable" header="Actions" body-class="text-right" header-class="text-right">
                    <template #body="{ data }">
                        <div class="flex justify-end gap-1">
                            <Button :label="data.actif ? 'Désactiver' : 'Activer'" severity="secondary" text size="small" @click="basculer(data)" />
                            <Button icon="pi pi-pencil" severity="secondary" text rounded :aria-label="`Modifier ${data.libelle}`" @click="ouvrir(data)" />
                            <ButtonDelete :tooltip="`Supprimer ${data.libelle}`" :message="`Supprimer le taux « ${data.libelle} » ? Les demandes déjà saisies gardent leur taux.`" @confirm-delete="supprimer(data)" />
                        </div>
                    </template>
                </Column>
            </DataTable>
        </Card>

        <Card v-if="!chargement && !erreur && notifications.length" title="Notifications du circuit" subtitle="Un événement coupé n'envoie ni notification ni e-mail ; chacun règle ensuite ses e-mails dans ses préférences" icon="pi pi-bell" color="blue">
            <ul class="flex flex-col divide-y divide-gray-100 dark:divide-gray-800">
                <li v-for="n in notifications" :key="n.type" class="flex items-center justify-between gap-4 py-2">
                    <div>
                        <div class="text-sm font-medium">{{ n.libelle }}</div>
                        <div class="text-sm text-gray-500 dark:text-gray-400">{{ n.description }}</div>
                    </div>
                    <ValidatedInput v-if="gerable" :model-value="n.actif" :name="`notification-${n.type}`" type="toggle" :input-attrs="{ 'aria-label': n.libelle }" compact class="!w-auto" @update:model-value="reglerNotification(n, $event)" />
                    <Tag v-else :value="n.actif ? 'Activée' : 'Coupée'" :severity="n.actif ? 'success' : 'secondary'" />
                </li>
            </ul>
        </Card>

        <Dialog v-model:visible="dialogue" :header="edition ? 'Modifier le taux' : 'Nouveau taux de TVA'" modal class="w-full max-w-md">
            <form id="form-taux" class="q-form" @submit.prevent="enregistrer">
                <ValidatedInput v-model="form.taux" name="taux-valeur" label="Taux (%)" :input-attrs="{ type: 'number', min: 0, max: 100, step: '0.01', inputmode: 'decimal' }" :rules="[validationRules.required, tauxBorne]" compact />
                <ValidatedInput v-model="form.libelle" name="taux-libelle" label="Libellé" placeholder="Ex. : Taux normal (20 %)" :input-attrs="{ maxlength: 100 }" :rules="[validationRules.required, validationRules.maxLength(100)]" compact />
                <ValidatedInput v-model="form.actif" name="taux-actif" type="checkbox" label="Proposé à la saisie" compact />
                <ValidatedInput v-model="form.parDefaut" name="taux-defaut" type="checkbox" label="Taux par défaut d'une nouvelle demande" compact />
            </form>
            <template #footer>
                <Button label="Annuler" severity="secondary" outlined @click="dialogue = false" />
                <Button type="submit" form="form-taux" label="Enregistrer" :disabled="!valide" :loading="enregistrement" />
            </template>
        </Dialog>
    </div>
</template>
