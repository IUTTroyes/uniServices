<script setup>
import { computed, ref, watch } from 'vue';
import Button from 'primevue/button';
import Textarea from 'primevue/textarea';
import Message from 'primevue/message';
import { parseOrganisationSettings } from '../organisationSettings';

/** Surcharges brutes (JSON) pour les sections sans formulaire dédié : stage, e-mails. */
const props = defineProps({
  organisation: { type: Object, required: true },
  etablissement: { type: Object, default: null },
  enregistrement: { type: Boolean, default: false },
});
const emit = defineEmits(['enregistrer']);
const texte = ref('{}');
watch(() => props.etablissement ?? props.organisation.instance, (source) => { texte.value = JSON.stringify(source?.settings ?? {}, null, 2); }, { immediate: true });
const valide = computed(() => { try { parseOrganisationSettings(texte.value); return true; } catch { return false; } });
const enregistrer = () => { if (valide.value) emit('enregistrer', { settings: parseOrganisationSettings(texte.value) }); };
</script>

<template>
  <div class="flex flex-col gap-3">
    <p class="m-0">Sections admises : <code>integrations</code>, <code>stage</code> (gratification_minimale) et <code>emails</code>. {{ etablissement ? 'Une clé absente hérite de la configuration commune ; une valeur explicite, y compris null, false ou une liste vide, la remplace.' : '' }}</p>
    <p class="m-0">Les clés API apparaissent sous la forme <code>{{ organisation.masqueSecret }}</code> : laisser cette valeur conserve la clé enregistrée.</p>
    <Message v-if="!valide" severity="warn" :closable="false">Le contenu doit être un objet JSON valide.</Message>
    <label for="parametres-avances" class="font-medium">Paramètres (JSON)</label>
    <Textarea id="parametres-avances" v-model="texte" rows="16" spellcheck="false" class="font-mono" />
    <div><Button label="Enregistrer les paramètres" icon="pi pi-save" :loading="enregistrement" :disabled="!valide" @click="enregistrer" /></div>
  </div>
</template>
