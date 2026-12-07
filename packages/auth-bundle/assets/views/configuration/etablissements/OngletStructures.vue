<script setup>
import { onMounted, ref } from 'vue';
import Button from 'primevue/button';
import DataTable from 'primevue/datatable';
import Column from 'primevue/column';
import Dialog from 'primevue/dialog';
import InputText from 'primevue/inputtext';
import ToggleSwitch from 'primevue/toggleswitch';
import AutoComplete from 'primevue/autocomplete';
import Message from 'primevue/message';
import Tag from 'primevue/tag';
import api from '@helpers/axios';
import MembresStructure from './MembresStructure.vue';

/** Départements et services : libellé, statut et direction (configuration de base de l'établissement). */
const props = defineProps({ etablissement: { type: Object, required: true } });

const TYPES = [
  { cle: 'departements', titre: 'Départements', singulier: 'département', max: 255 },
  { cle: 'services', titre: 'Services', singulier: 'service', max: 50 },
];
const structures = ref({ departements: [], services: [] });
const chargement = ref(true), enregistrement = ref(false), erreur = ref(''), succes = ref('');
const dialogue = ref(false), type = ref(TYPES[0]), form = ref({}), suggestions = ref([]);
const membres = ref(null);

const charger = async () => {
  chargement.value = true; erreur.value = '';
  try { structures.value = (await api.get(`/api/organisation/etablissements/${props.etablissement.id}/structures`)).data; }
  catch (e) { erreur.value = e.response?.data?.detail || 'Chargement des structures impossible.'; }
  finally { chargement.value = false; }
};
onMounted(charger);

const rechercher = async (event) => {
  try { suggestions.value = (await api.get('/api/organisation/personnels', { params: { recherche: event.query } })).data; }
  catch { suggestions.value = []; }
};
const ouvrir = (t, structure = null) => {
  type.value = t; erreur.value = ''; succes.value = '';
  form.value = { id: structure?.id ?? null, libelle: structure?.libelle ?? '', actif: structure?.actif ?? true, direction: [...(structure?.direction ?? [])] };
  dialogue.value = true;
};
const enregistrer = async () => {
  enregistrement.value = true; erreur.value = '';
  const payload = {
    libelle: form.value.libelle.trim(),
    etablissement: props.etablissement.id,
    actif: form.value.actif,
    direction: form.value.direction.map(p => p.id),
  };
  const url = `/api/organisation/structures/${type.value.cle}`;
  try {
    if (form.value.id) await api.put(`${url}/${form.value.id}`, payload);
    else await api.post(url, payload);
    dialogue.value = false; succes.value = 'Structure enregistrée.';
    await charger();
  } catch (e) { erreur.value = e.response?.data?.detail || 'Enregistrement impossible.'; }
  finally { enregistrement.value = false; }
};
</script>

<template>
  <div class="flex flex-col gap-6">
    <Message v-if="erreur && !dialogue" severity="error" :closable="false">{{ erreur }}</Message>
    <Message v-if="succes" severity="success" :closable="false">{{ succes }}</Message>
    <p class="m-0">L’établissement définit ses structures et leur direction. La direction configure ensuite sa structure en détail et gère ses membres.</p>
    <section v-for="t in TYPES" :key="t.cle" class="flex flex-col gap-2">
      <div class="flex justify-between items-center">
        <h3 class="text-lg font-bold m-0">{{ t.titre }}</h3>
        <Button :label="`Ajouter un ${t.singulier}`" icon="pi pi-plus" size="small" outlined :disabled="chargement" @click="ouvrir(t)" />
      </div>
      <DataTable :value="structures[t.cle]" :loading="chargement" data-key="id" size="small" striped-rows>
        <template #empty>Aucun {{ t.singulier }}.</template>
        <Column field="libelle" header="Libellé" />
        <Column header="Direction">
          <template #body="{ data }">{{ data.direction.map(p => p.libelle).join(', ') || 'Non désignée' }}</template>
        </Column>
        <Column field="membres" header="Membres" class="w-24" />
        <Column header="Statut" class="w-28">
          <template #body="{ data }"><Tag :value="data.actif ? 'Actif' : 'Inactif'" :severity="data.actif ? 'success' : 'secondary'" /></template>
        </Column>
        <Column header="" class="w-32 text-right">
          <template #body="{ data }">
            <div class="flex gap-2 justify-end">
              <Button icon="pi pi-pencil" text rounded size="small" :aria-label="`Modifier ${data.libelle}`" @click="ouvrir(t, data)" />
              <Button icon="pi pi-users" text rounded size="small" :aria-label="`Membres de ${data.libelle}`" @click="membres = { type: t.cle, id: data.id, libelle: data.libelle }" />
            </div>
          </template>
        </Column>
      </DataTable>
    </section>

    <Dialog v-model:visible="dialogue" modal :header="form.id ? `Modifier le ${type.singulier}` : `Nouveau ${type.singulier}`" :style="{ width: '34rem', maxWidth: '95vw' }">
      <form class="flex flex-col gap-3" @submit.prevent="enregistrer">
        <Message v-if="erreur" severity="error" :closable="false">{{ erreur }}</Message>
        <label for="structure-libelle" class="font-medium">Libellé</label>
        <InputText id="structure-libelle" v-model="form.libelle" required :maxlength="type.max" autocomplete="off" />
        <label for="structure-direction" class="font-medium">Personnels de direction</label>
        <AutoComplete v-model="form.direction" input-id="structure-direction" multiple :suggestions="suggestions" option-label="libelle"
          placeholder="Rechercher un personnel" @complete="rechercher" />
        <small>Un personnel non rattaché à l’établissement y est rattaché. Retirer un personnel de la direction conserve son affectation.</small>
        <label class="flex items-center gap-3"><ToggleSwitch v-model="form.actif" /> {{ type.singulier === 'service' ? 'Service actif' : 'Département actif' }}</label>
        <div class="flex justify-end gap-2">
          <Button type="button" label="Annuler" severity="secondary" outlined @click="dialogue = false" />
          <Button type="submit" label="Enregistrer" icon="pi pi-check" :loading="enregistrement" :disabled="!form.libelle?.trim()" />
        </div>
      </form>
    </Dialog>

    <Dialog :visible="!!membres" modal :header="`Membres : ${membres?.libelle ?? ''}`" :style="{ width: '64rem', maxWidth: '95vw' }" @update:visible="v => { if (!v) { membres = null; charger(); } }">
      <MembresStructure v-if="membres" :type="membres.type" :structure-id="membres.id" />
    </Dialog>
  </div>
</template>
