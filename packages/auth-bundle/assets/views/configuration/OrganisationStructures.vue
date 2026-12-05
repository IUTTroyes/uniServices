<script setup>
import { computed, ref } from 'vue';
import { Card } from '@components';
import Select from 'primevue/select';
import InputText from 'primevue/inputtext';
import Button from 'primevue/button';
import Message from 'primevue/message';
import api from '@helpers/axios';

const props = defineProps({ organisation: { type: Object, required: true } });
const emit = defineEmits(['saved']);
const etablissement = ref(null), type = ref('services'), selection = ref(null), libelle = ref('');
const error = ref(''), success = ref(''), saving = ref(false);
const types = [{ label: 'Services', value: 'services' }, { label: 'Départements', value: 'departements' }];
const structures = computed(() => (props.organisation[type.value] || []).filter(s => s.etablissement === etablissement.value));
const reset = () => { selection.value = null; libelle.value = ''; error.value = ''; success.value = ''; };
const save = async () => {
  saving.value = true; error.value = ''; success.value = '';
  try {
    const path = `/api/organisation/structures/${type.value}`;
    const payload = { libelle: libelle.value.trim(), etablissement: etablissement.value };
    if (selection.value) {
      await api.put(`${path}/${selection.value}`, payload);
    } else {
      const created = (await api.post(path, payload)).data;
      selection.value = created.id;
    }
    success.value = 'Structure enregistrée.';
    emit('saved');
  } catch (e) { error.value = e.response?.data?.detail || 'Enregistrement impossible.'; }
  finally { saving.value = false; }
};
</script>

<template>
  <Card title="Départements et services" icon="pi pi-sitemap" color="blue">
    <Message v-if="error" severity="error">{{ error }}</Message>
    <Message v-if="success" severity="success">{{ success }}</Message>
    <form class="flex flex-col gap-3" @submit.prevent="save">
      <Select v-model="etablissement" :options="organisation.etablissements" option-label="libelle" option-value="id"
        placeholder="Établissement" aria-label="Établissement de la structure" :disabled="saving" @change="reset" />
      <Select v-model="type" :options="types" option-label="label" option-value="value" aria-label="Type de structure" :disabled="saving" @change="reset" />
      <template v-if="etablissement">
        <Select v-model="selection" :options="structures" option-label="libelle" option-value="id" show-clear
          placeholder="Nouvelle structure" aria-label="Structure à modifier" :disabled="saving"
          @change="libelle = structures.find(s => s.id === selection)?.libelle || ''" />
        <label for="organisation-structure-libelle">Libellé</label>
        <InputText id="organisation-structure-libelle" v-model="libelle" required :maxlength="type === 'services' ? 50 : 255" />
        <p>Les structures restent rattachées à leur établissement. Un établissement administratif peut fonctionner sans département.</p>
        <Button type="submit" :label="selection ? 'Modifier le libellé' : 'Créer la structure'" icon="pi pi-save" :loading="saving" :disabled="saving || !libelle.trim()" />
      </template>
    </form>
  </Card>
</template>
