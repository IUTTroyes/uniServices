<script setup>
import { ref, computed, watch } from 'vue';
import Dialog from 'primevue/dialog';
import Button from 'primevue/button';
import { ValidatedInput, validationRules } from '@components';
import { aujourdhui, pasDansLeFutur, pasAvant, formatMontant } from '@/utils/finance';

/**
 * Saisie complémentaire d'une action du circuit avant son envoi :
 *  - commentaire (motif d'avis défavorable, demande de précisions, rejet…) ;
 *  - constatation du service fait (type, date, montant, conformité, bons de livraison en PDF) ;
 *  - date de facture ou de paiement.
 * Émet `valider` avec les données à envoyer au serveur.
 */
const props = defineProps({
    /** { action, libelle, commentaire } tel que fourni par le serveur, ou null. */
    action: { type: Object, default: null },
    /** Montant commandé non encore constaté (plafond de la réception). */
    montantTtc: { type: [String, Number], default: null },
    /** Arrivée de la facture : le paiement ne la précède pas. */
    dateFacture: { type: String, default: '' },
    envoi: { type: Boolean, default: false },
});
const emit = defineEmits(['valider']);
const visible = defineModel('visible', { type: Boolean, default: false });

const donnees = ref({});
const bonsLivraison = ref([]);
const erreurFichier = ref('');
const TAILLE_MAX = 10 * 1024 * 1024;
const TYPES_RECEPTION = [
    { label: 'Totalité de la commande', value: 'TOTALE' },
    { label: 'Partie des biens / prestations', value: 'PARTIELLE' },
];
const montant = { type: 'number', min: 0, step: '0.01', inputmode: 'decimal' };

function ajouterFichiers(event) {
    erreurFichier.value = '';
    for (const f of event.target.files || []) {
        if (f.type && f.type !== 'application/pdf') {
            erreurFichier.value = `« ${f.name} » n'est pas un PDF.`;
        } else if (f.size > TAILLE_MAX) {
            erreurFichier.value = `« ${f.name} » dépasse 10 Mo.`;
        } else if (!bonsLivraison.value.some(b => b.name === f.name && b.size === f.size)) {
            bonsLivraison.value.push(f);
        }
    }
    event.target.value = '';
}

const avecDate = computed(() => ['recevoir_facture', 'payer'].includes(props.action?.action));
const constatation = computed(() => props.action?.action === 'constater_service_fait');
const libelleDate = computed(() => (props.action?.action === 'payer' ? 'Date du paiement' : 'Date d\'arrivée de la facture'));
const reglesDate = computed(() => [
    validationRules.required,
    pasDansLeFutur,
    ...(props.action?.action === 'payer' ? [pasAvant(props.dateFacture, 'Le paiement ne peut pas précéder la facture.')] : []),
]);
const dateMin = computed(() => (props.action?.action === 'payer' && props.dateFacture ? props.dateFacture : undefined));
const montantSaisi = computed(() => donnees.value.montantTtcConstate);
const plafond = computed(() => (props.montantTtc === null || props.montantTtc === '' ? null : Number(props.montantTtc)));
const reglesMontant = computed(() => [
    ...(donnees.value.typeReception === 'PARTIELLE' ? [validationRules.required] : []),
    { validate: (v) => v === null || v === '' || Number(v) >= 0, message: 'Le montant ne peut pas être négatif.' },
    ...(plafond.value !== null ? [{ validate: (v) => !v || Number(v) <= plafond.value + 0.005, message: `Il reste ${formatMontant(plafond.value)} TTC à constater.` }] : []),
]);
const respecte = (valeur, regles) => regles.every(r => r.validate(valeur));
const valide = computed(() => {
    if (props.action?.commentaire && !String(donnees.value.commentaire || '').trim()) return false;
    if (constatation.value && donnees.value.typeReception === 'PARTIELLE' && !String(donnees.value.detailsReceptionPartielle || '').trim()) return false;
    if (constatation.value && !bonsLivraison.value.length) return false;
    if (avecDate.value && !respecte(donnees.value.date, reglesDate.value)) return false;
    if (constatation.value && !respecte(montantSaisi.value ?? '', reglesMontant.value.filter(r => r !== validationRules.required))) return false;
    if (constatation.value && !pasDansLeFutur.validate(donnees.value.dateEffectiveReception)) return false;
    if (constatation.value && !donnees.value.dateEffectiveReception) return false;
    if (constatation.value && donnees.value.typeReception === 'PARTIELLE' && !donnees.value.montantTtcConstate) return false;
    return true;
});

watch(visible, (ouvert) => {
    if (!ouvert) return;
    bonsLivraison.value = [];
    erreurFichier.value = '';
    donnees.value = constatation.value
        ? { typeReception: 'TOTALE', dateEffectiveReception: aujourdhui(), montantTtcConstate: props.montantTtc, prestationsConformes: true, detailsReceptionPartielle: '', qualiteReceptionnaire: '' }
        : { commentaire: '', date: aujourdhui(), factureFinale: true };
}, { immediate: true });

// Réception partielle : le montant reçu se saisit, il ne se devine pas.
watch(() => donnees.value.typeReception, (type, avant) => {
    if (!constatation.value || !avant) return;
    donnees.value.montantTtcConstate = type === 'PARTIELLE' ? null : props.montantTtc;
});

function valider() {
    if (!valide.value) return;
    const d = donnees.value;
    if (constatation.value) {
        emit('valider', { ...d, bonsLivraison: [...bonsLivraison.value] });
    } else {
        emit('valider', {
            ...(props.action?.commentaire ? { commentaire: d.commentaire.trim() } : {}),
            ...(avecDate.value ? { date: d.date } : {}),
            ...(props.action?.action === 'payer' ? { factureFinale: d.factureFinale } : {}),
        });
    }
}
</script>

<template>
    <Dialog v-model:visible="visible" :header="action?.libelle || 'Action'" modal class="w-full max-w-xl">
        <form id="form-action-workflow" class="q-form" @submit.prevent="valider">
            <template v-if="constatation">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <ValidatedInput v-model="donnees.typeReception" name="sf-type" label="Réception" type="select" :options="TYPES_RECEPTION" :rules="[validationRules.required]" compact />
                    <ValidatedInput v-model="donnees.dateEffectiveReception" name="sf-date" label="Date de réception" type="native-date" :input-attrs="{ max: aujourdhui() }" :rules="[validationRules.required, pasDansLeFutur]" compact />
                    <ValidatedInput v-model="donnees.montantTtcConstate" name="sf-montant" label="Montant TTC constaté (€)" :input-attrs="montant" :rules="reglesMontant" compact />
                    <ValidatedInput v-model="donnees.qualiteReceptionnaire" name="sf-qualite" label="Votre qualité" placeholder="Ex. : enseignant, technicien" :rules="[validationRules.maxLength(100)]" :input-attrs="{ maxlength: 100 }" compact />
                    <ValidatedInput v-if="donnees.typeReception === 'PARTIELLE'" v-model="donnees.detailsReceptionPartielle" name="sf-details" label="Ce qui a été reçu" type="textarea" :rows="3" :rules="[validationRules.required]" compact class="sm:col-span-2" />
                    <ValidatedInput v-model="donnees.prestationsConformes" name="sf-conforme" type="checkbox" label="Biens ou prestations livrés conformes à la commande" compact class="sm:col-span-2" />
                    <div class="flex flex-col gap-2 sm:col-span-2">
                        <span class="q-label q-label-required">Bon(s) de livraison (PDF)</span>
                        <ul v-if="bonsLivraison.length" class="flex flex-col gap-1" aria-label="Bons de livraison sélectionnés">
                            <li v-for="(f, i) in bonsLivraison" :key="f.name + f.size" class="flex items-center justify-between gap-2 rounded border border-gray-200 dark:border-gray-700 px-3 py-1.5 text-sm">
                                <span class="flex items-center gap-2 min-w-0"><i class="pi pi-file-pdf text-red-500" aria-hidden="true" /><span class="truncate">{{ f.name }}</span></span>
                                <button type="button" class="text-gray-500 hover:text-red-600" :aria-label="`Retirer ${f.name}`" @click="bonsLivraison.splice(i, 1)"><i class="pi pi-times" /></button>
                            </li>
                        </ul>
                        <label for="sf-bl" class="self-start inline-flex items-center gap-2 cursor-pointer rounded border border-dashed border-gray-300 dark:border-gray-600 px-3 py-2 text-sm hover:bg-gray-50 dark:hover:bg-gray-800">
                            <i class="pi pi-upload" aria-hidden="true" />
                            {{ bonsLivraison.length ? 'Ajouter un autre PDF' : 'Choisir le ou les PDF' }}
                        </label>
                        <!-- Sélecteur natif caché, ouvert par le libellé ci-dessus : plusieurs PDF cumulés et contrôlés un par un. -->
                        <input id="sf-bl" type="file" accept="application/pdf" multiple class="sr-only" @change="ajouterFichiers" />
                        <small v-if="erreurFichier" class="text-red-600">{{ erreurFichier }}</small>
                        <small v-else class="q-hint">Un ou plusieurs PDF, 10 Mo au plus chacun. Le service financier visera ensuite la réception.</small>
                    </div>
                </div>
            </template>
            <template v-else>
                <ValidatedInput v-if="avecDate" v-model="donnees.date" name="action-date" :label="libelleDate" type="native-date" :input-attrs="{ min: dateMin, max: aujourdhui() }" :rules="reglesDate" compact />
                <ValidatedInput v-if="action?.action === 'payer'" v-model="donnees.factureFinale" name="action-finale" type="checkbox" label="Facture finale (commande soldée)" compact />
                <ValidatedInput v-if="action?.commentaire" v-model="donnees.commentaire" name="action-commentaire" label="Motif / commentaire" type="textarea" :rows="4" placeholder="Visible par le demandeur" :rules="[validationRules.required]" compact />
            </template>
        </form>
        <template #footer>
            <Button label="Annuler" severity="secondary" outlined @click="visible = false" />
            <Button type="submit" form="form-action-workflow" :label="action?.libelle || 'Valider'" :severity="action?.severite === 'danger' ? 'danger' : 'primary'" :disabled="!valide" :loading="envoi" />
        </template>
    </Dialog>
</template>
