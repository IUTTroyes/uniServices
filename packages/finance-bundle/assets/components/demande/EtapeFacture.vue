<script setup>
import { etapeParId, formatDate, aujourdhui, pasDansLeFutur, pasAvant } from '@/utils/finance';
import { computed, ref, watch } from 'vue';
import Tag from 'primevue/tag';
import Message from 'primevue/message';
import Button from 'primevue/button';
import { Card, ValidatedInput, validationRules } from '@components';
import ActionsWorkflow from '../ActionsWorkflow.vue';

/**
 * Étape 5 : facture (arrivée, rejet éventuel), paiement et clôture.
 * L'arrivée de la facture et le paiement se saisissent ici même (date + bouton) : ils font avancer le circuit.
 * Ensuite, le service financier peut corriger ces dates dans les champs (enregistrés avec la demande).
 */
const props = defineProps({
    form: { type: Object, required: true },
    commande: { type: Object, required: true },
    modifiable: { type: Function, required: true },
    atteinte: { type: Boolean, default: false },
    actions: { type: Array, default: () => [] },
    envoi: { type: String, default: null },
});
const emit = defineEmits(['executer', 'envoyer']);

const actionFacture = computed(() => props.actions.find(a => a.action === 'recevoir_facture'));
const actionPaiement = computed(() => props.actions.find(a => a.action === 'payer'));
/** Les autres actions de l'étape (rejet de facture, clôture…) restent des boutons. */
const autresActions = computed(() => props.actions.filter(a => !['recevoir_facture', 'payer'].includes(a.action)));

const dateFacture = ref(aujourdhui());
const datePaiement = ref(aujourdhui());
const factureFinale = ref(true);
watch(() => props.commande.statut, () => {
    dateFacture.value = aujourdhui();
    datePaiement.value = aujourdhui();
    factureFinale.value = true;
});

const dateValide = (d) => /^\d{4}-\d{2}-\d{2}$/.test(d || '') && d <= aujourdhui();

const dateFactureSaisie = computed(() => props.commande.dateArriveeFacture?.slice(0, 10) ?? '');
/** Le paiement ne précède pas la facture. */
const paiementValide = (d) => dateValide(d) && d >= dateFactureSaisie.value;

const APRES_FACTURE = 'Le paiement ne peut pas précéder la facture.';
const reglesPaiement = computed(() => [validationRules.required, pasDansLeFutur, pasAvant(dateFactureSaisie.value, APRES_FACTURE)]);
/** Correction des dates : l'ordre se juge sur la date d'arrivée en cours de saisie. */
const reglesCorrectionPaiement = computed(() => [pasDansLeFutur, pasAvant(props.form.dateArriveeFacture, APRES_FACTURE)]);

function enregistrerFacture() {
    if (dateValide(dateFacture.value)) emit('envoyer', actionFacture.value, { date: dateFacture.value });
}
function enregistrerPaiement() {
    if (paiementValide(datePaiement.value)) emit('envoyer', actionPaiement.value, { date: datePaiement.value, factureFinale: factureFinale.value });
}

const etape = etapeParId(5);
</script>

<template>
    <div class="space-y-4">
        <Message v-if="!atteinte" severity="info" :closable="false">
            Cette étape s'ouvre une fois le service fait certifié.
        </Message>
        <Message v-if="commande.rejetFactureMotif" severity="warn" :closable="false">
            Facture rejetée : {{ commande.rejetFactureMotif }}
        </Message>
        <Card :class="etape.bordure" title="Facture et paiement" icon="pi pi-wallet" color="pink">
            <template #header-actions>
                <Tag v-if="commande.statut === 'CLOTURE'" severity="secondary" value="Clôturée" />
                <Tag v-else-if="commande.datePaiement" severity="success" :value="commande.factureFinale ? 'Payée, soldée' : 'Payée (facture partielle)'" />
            </template>

            <!-- Étape en cours : saisie de la date qui fait avancer le circuit -->
            <form v-if="actionFacture" class="rounded-lg border-2 border-pink-300 dark:border-pink-800 bg-pink-50/60 dark:bg-pink-950/30 p-4 flex flex-wrap items-end gap-3" @submit.prevent="enregistrerFacture">
                <ValidatedInput v-model="dateFacture" name="facture-arrivee-saisie" label="Date d'arrivée de la facture" type="native-date" :input-attrs="{ max: aujourdhui() }" :rules="[validationRules.required, pasDansLeFutur]" compact class="!w-auto" />
                <Button type="submit" label="Enregistrer l'arrivée de la facture" icon="pi pi-inbox" :disabled="!dateValide(dateFacture)" :loading="envoi === 'recevoir_facture'" />
            </form>
            <form v-else-if="actionPaiement" class="rounded-lg border-2 border-pink-300 dark:border-pink-800 bg-pink-50/60 dark:bg-pink-950/30 p-4 flex flex-wrap items-end gap-3" @submit.prevent="enregistrerPaiement">
                <ValidatedInput v-model="datePaiement" name="facture-paiement-saisie" label="Date du paiement" type="native-date" :input-attrs="{ min: dateFactureSaisie, max: aujourdhui() }" :rules="reglesPaiement" compact class="!w-auto" />
                <ValidatedInput v-model="factureFinale" name="facture-finale-saisie" type="checkbox" label="Facture finale (commande soldée)" compact class="!w-auto pb-2" />
                <Button type="submit" label="Enregistrer le paiement" icon="pi pi-check" :disabled="!paiementValide(datePaiement)" :loading="envoi === 'payer'" />
            </form>

            <!-- Dates enregistrées : corrigeables par le service financier, sinon en lecture -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4" :class="{ 'mt-4': actionFacture || actionPaiement }">
                <ValidatedInput v-if="modifiable('dateArriveeFacture')" v-model="form.dateArriveeFacture" name="facture-arrivee" label="Date d'arrivée de la facture" type="native-date" :input-attrs="{ max: aujourdhui() }" :rules="[pasDansLeFutur]" compact />
                <div v-else class="flex flex-col gap-1">
                    <span class="q-label">Date d'arrivée de la facture</span>
                    <span id="facture-arrivee" class="text-sm">{{ commande.dateArriveeFacture ? formatDate(commande.dateArriveeFacture) : 'Non reçue' }}</span>
                </div>
                <ValidatedInput v-if="modifiable('datePaiement')" v-model="form.datePaiement" name="facture-paiement" label="Date du paiement" type="native-date" :input-attrs="{ min: form.dateArriveeFacture || undefined, max: aujourdhui() }" :rules="reglesCorrectionPaiement" compact />
                <div v-else class="flex flex-col gap-1">
                    <span class="q-label">Date du paiement</span>
                    <span id="facture-paiement" class="text-sm">{{ commande.datePaiement ? formatDate(commande.datePaiement) : 'Non payée' }}</span>
                </div>
                <ValidatedInput v-if="modifiable('factureFinale')" v-model="form.factureFinale" name="facture-finale" type="checkbox" label="Facture finale (commande soldée)" compact class="md:col-span-2" />
                <p v-if="modifiable('dateArriveeFacture')" class="q-hint md:col-span-2">Correction des dates : enregistrez avec le bouton « Enregistrer » en bas de ce formulaire.</p>
            </div>
            <div class="mt-4 pt-3 border-t border-gray-100 dark:border-gray-800 flex flex-wrap justify-end gap-2">
                <slot name="pied" />
                <ActionsWorkflow :actions="autresActions" :etape="5" :envoi="envoi" @executer="emit('executer', $event)" />
            </div>
        </Card>
    </div>
</template>
