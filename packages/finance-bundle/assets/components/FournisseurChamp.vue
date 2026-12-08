<script setup>
import { ref } from 'vue';
import Button from 'primevue/button';
import { ValidatedInput, validationRules } from '@components';
import { searchFinanceFournisseursService, createFinanceFournisseurService } from '@/service/financeService';

/**
 * Fournisseur d'une demande : choix dans le référentiel (recherche) ; à défaut, le demandeur propose un nom en clair
 * que le service financier rattache ou ajoute au référentiel (sans doublon, contrôlé par le serveur).
 */
const props = defineProps({
    idPrefixe: { type: String, default: 'fournisseur' },
    modifiable: { type: Boolean, default: false },
    proposable: { type: Boolean, default: false },
    /** Le service financier peut ajouter le fournisseur proposé au référentiel. */
    peutCreer: { type: Boolean, default: false },
});
const fournisseur = defineModel({ type: Object, default: null });
const propose = defineModel('propose', { type: String, default: null });

const suggestions = ref([]);
const creation = ref(false);
const numero = ref('');

const libelle = (f) => (f ? `${f.numeroFournisseur ? f.numeroFournisseur + ' - ' : ''}${f.nomFournisseur}` : '');

async function rechercher(event) {
    try {
        suggestions.value = await searchFinanceFournisseursService(event.query);
    } catch {
        suggestions.value = [];
    }
}

async function ajouterAuReferentiel() {
    creation.value = true;
    try {
        fournisseur.value = await createFinanceFournisseurService({ nomFournisseur: propose.value, numeroFournisseur: numero.value || null });
    } catch {
        // Erreur affichée par apiCall.
    } finally {
        creation.value = false;
    }
}
</script>

<template>
    <div class="flex flex-col gap-3">
        <ValidatedInput
            v-model="fournisseur"
            :name="`${idPrefixe}-referentiel`"
            label="Fournisseur (référentiel)"
            type="autocomplete"
            :suggestions="suggestions"
            :suggestion-label="libelle"
            :force-selection="true"
            :input-attrs="{ dropdown: true }"
            :disabled="!modifiable"
            placeholder="Rechercher par raison sociale"
            compact
            @complete="rechercher"
        />
        <ValidatedInput
            v-if="proposable || propose"
            v-model="propose"
            :name="`${idPrefixe}-propose`"
            label="Fournisseur proposé (s'il n'est pas dans la liste)"
            :rules="[validationRules.maxLength(255)]"
            :input-attrs="{ maxlength: 255 }"
            :disabled="!proposable"
            placeholder="Raison sociale, site, contact…"
            compact
        />
        <div v-if="peutCreer && modifiable && propose && !fournisseur" class="flex flex-wrap items-end gap-2">
            <ValidatedInput
                v-model="numero"
                :name="`${idPrefixe}-numero`"
                label="N° fournisseur SIFAC"
                :rules="[validationRules.maxLength(50)]"
                :input-attrs="{ maxlength: 50 }"
                compact
            />
            <Button label="Ajouter au référentiel" icon="pi pi-plus" size="small" severity="secondary" outlined :loading="creation" @click="ajouterAuReferentiel" />
        </div>
    </div>
</template>
