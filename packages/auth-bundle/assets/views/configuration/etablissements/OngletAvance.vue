<script setup>
import { ref, watch } from 'vue';
import Button from 'primevue/button';
import { ValidatedInput, validationRules } from '@components';
import { parseOrganisationSettings, regleObjetJson } from '../organisationSettings';
import { hasPermission } from '@utils/permissions';

/** Surcharges brutes (JSON) pour les sections sans formulaire dédié : stage, e-mails. */
const props = defineProps({
  organisation: { type: Object, required: true },
  etablissement: { type: Object, default: null },
  enregistrement: { type: Boolean, default: false },
});
const emit = defineEmits(['enregistrer']);
const texte = ref('{}');
// Administrateur d'établissement : les URL et clés d'intégration doivent rester inchangées (refus du serveur sinon).
const superAdmin = hasPermission('isSuperAdmin');
watch(() => props.etablissement ?? props.organisation.instance, (source) => { texte.value = JSON.stringify(source?.settings ?? {}, null, 2); }, { immediate: true });
const valide = ref(false);
const regles = [validationRules.required, regleObjetJson];
const enregistrer = () => { if (valide.value) emit('enregistrer', { settings: parseOrganisationSettings(texte.value) }); };
</script>

<template>
  <div class="card">
    <div class="card-header">
      <div>
        <p class="top-card-header">Configuration avancée</p>
        <div class="flex flex-col items-start">
          <p class="uppercase text-xs font-bold mb-0! text-muted-color">{{ etablissement?.libelle ?? 'Configuration commune' }}</p>
          <h2 class="mt-0!">Paramètres avancés</h2>
        </div>
      </div>
    </div>
    <div class="card-body flex flex-col gap-4">
      <p class="m-0">Sections admises : <code>integrations</code>, <code>stage</code> (gratification_minimale) et <code>emails</code>. {{ etablissement ? 'Une clé absente hérite de la configuration commune ; une valeur explicite, y compris null, false ou une liste vide, la remplace.' : '' }}</p>
      <p class="m-0">Les clés API apparaissent sous la forme <code>{{ organisation.masqueSecret }}</code> : laisser cette valeur conserve la clé enregistrée.</p>
      <p v-if="!superAdmin" class="m-0">Les URL et les clés API (<code>apiUrl</code>, <code>apiKey</code>) ne peuvent être ni modifiées, ni ajoutées, ni retirées : seul le super administrateur les gère.</p>
      <ValidatedInput v-model="texte" type="textarea" name="parametres-avances" label="Paramètres (JSON)" :rules="regles"
        input-class="w-full font-mono" :rows="16" :input-attrs="{ spellcheck: 'false' }" @validation="r => valide = r.isValid" />
      <div><Button label="Enregistrer les paramètres" icon="pi pi-save" :loading="enregistrement" :disabled="!valide" @click="enregistrer" /></div>
    </div>
  </div>
</template>
