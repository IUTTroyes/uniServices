<script setup>
import { onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { HeaderComponent } from '@components';
import Button from 'primevue/button';
import DataTable from 'primevue/datatable';
import Column from 'primevue/column';
import Dialog from 'primevue/dialog';
import InputText from 'primevue/inputtext';
import ToggleSwitch from 'primevue/toggleswitch';
import Message from 'primevue/message';
import Tag from 'primevue/tag';
import api from '@helpers/axios';

/** Établissements de l'installation. Super administrateur uniquement. */
const router = useRouter();
const organisation = ref({ etablissements: [], modules: [] });
const chargement = ref(true), erreur = ref(''), dialogue = ref(false), enregistrement = ref(false);
const form = ref({ libelle: '', pedagogique: true });

const charger = async () => {
  chargement.value = true; erreur.value = '';
  try { organisation.value = (await api.get('/api/organisation/administration')).data; }
  catch (e) { erreur.value = e.response?.data?.detail || 'Chargement impossible.'; }
  finally { chargement.value = false; }
};
onMounted(charger);

const modulesActifs = (e) => Object.values(e.modulesEffectifs ?? {}).filter(Boolean).length;
const integrationsPropres = (e) => Object.keys(e.settings?.integrations ?? {}).length;
const ouvrir = (id) => router.push(`/auth/configuration/etablissements/${id}`);
const creer = async () => {
  enregistrement.value = true; erreur.value = '';
  try {
    const cree = (await api.post('/api/organisation/etablissements', { libelle: form.value.libelle.trim(), pedagogique: form.value.pedagogique, actif: true })).data;
    dialogue.value = false;
    ouvrir(cree.id);
  } catch (e) { erreur.value = e.response?.data?.detail || 'Création impossible.'; }
  finally { enregistrement.value = false; }
};
</script>

<template>
  <HeaderComponent titre="Établissements" description="Caractéristiques, structures, applications et intégrations de chaque établissement" icon="pi pi-building" color="blue" back-url="/auth/configuration" />
  <div class="card flex flex-col gap-4">
    <Message v-if="erreur && !dialogue" severity="error" :closable="false">{{ erreur }}</Message>
    <div class="flex flex-wrap gap-2 justify-end">
      <Button label="Configuration commune" icon="pi pi-sliders-h" severity="secondary" outlined @click="ouvrir('commune')" />
      <Button label="Créer un établissement" icon="pi pi-plus" @click="form = { libelle: '', pedagogique: true }; dialogue = true" />
    </div>
    <DataTable :value="organisation.etablissements" :loading="chargement" data-key="id" striped-rows row-hover class="cursor-pointer" @row-click="ouvrir($event.data.id)">
      <template #empty>Aucun établissement.</template>
      <Column field="libelle" header="Établissement" sortable />
      <Column header="Type">
        <template #body="{ data }">{{ data.pedagogique ? 'Enseignement' : 'Administratif' }}</template>
      </Column>
      <Column header="Statut">
        <template #body="{ data }"><Tag :value="data.actif ? 'Actif' : 'Inactif'" :severity="data.actif ? 'success' : 'secondary'" /></template>
      </Column>
      <Column field="departements" header="Départements" />
      <Column field="services" header="Services" />
      <Column header="Applications actives">
        <template #body="{ data }">{{ modulesActifs(data) }} / {{ organisation.modules.length }}</template>
      </Column>
      <Column header="Intégrations propres">
        <template #body="{ data }">{{ integrationsPropres(data) }}</template>
      </Column>
      <Column header="" class="w-16">
        <template #body="{ data }"><Button icon="pi pi-arrow-right" text rounded :aria-label="`Ouvrir ${data.libelle}`" @click.stop="ouvrir(data.id)" /></template>
      </Column>
    </DataTable>

    <Dialog v-model:visible="dialogue" modal header="Nouvel établissement" :style="{ width: '30rem', maxWidth: '95vw' }">
      <form class="flex flex-col gap-3" @submit.prevent="creer">
        <Message v-if="erreur" severity="error" :closable="false">{{ erreur }}</Message>
        <label for="etablissement-libelle" class="font-medium">Libellé</label>
        <InputText id="etablissement-libelle" v-model="form.libelle" required maxlength="255" autocomplete="off" />
        <label class="flex items-center gap-3"><ToggleSwitch v-model="form.pedagogique" /> Établissement d’enseignement</label>
        <small>Les autres caractéristiques se renseignent dans la fiche, ouverte après la création.</small>
        <div class="flex justify-end gap-2">
          <Button type="button" label="Annuler" severity="secondary" outlined @click="dialogue = false" />
          <Button type="submit" label="Créer" icon="pi pi-check" :loading="enregistrement" :disabled="!form.libelle.trim()" />
        </div>
      </form>
    </Dialog>
  </div>
</template>
