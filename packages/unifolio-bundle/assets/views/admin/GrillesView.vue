<script setup>
import SupprimerElement from '../../components/SupprimerElement.vue';
import { showDanger, showSuccess } from '@helpers/toast';
import { computed, onMounted, reactive, ref } from 'vue';
import { useRouter } from 'vue-router';
import { HeaderComponent, EmptyState, Card, LoadingBar, ValidatedInput } from '@components';
import Button from 'primevue/button';
import Dialog from 'primevue/dialog';
import SelectButton from 'primevue/selectbutton';
import Tag from 'primevue/tag';
import adminService from '../../service/adminService';
import { messageErreur } from '../../service/traceService';
import { GRANULARITES, PORTEES, formatDate } from '../../components/grilles/options';

const router = useRouter();
const grilles = ref([]);
const formations = ref([]);
const chargement = ref(true);
const filtre = ref(null);

const dialogue = ref(false);
const envoi = ref(false);
const form = reactive({ libelle: '', granularite: 'ac', portee: 'departement', diplome: null, description: '' });

const charger = async () => {
  chargement.value = true;
  try {
    const [{ data: g }, { data: f }] = await Promise.all([adminService.grilles(), adminService.formations()]);
    grilles.value = g;
    formations.value = f.formations;
  } catch (e) {
    showDanger(messageErreur(e), 'Chargement impossible', 6000);
  } finally {
    chargement.value = false;
  }
};
onMounted(charger);

const visibles = computed(() => (filtre.value ? grilles.value.filter((g) => g.granularite.value === filtre.value) : grilles.value));

const ouvrir = () => {
  Object.assign(form, { libelle: '', granularite: 'ac', portee: 'departement', diplome: null, description: '' });
  dialogue.value = true;
};

const creer = async () => {
  envoi.value = true;
  try {
    const { data } = await adminService.creerGrille(form);
    dialogue.value = false;
    router.push(`/unifolio/admin/grilles/${data.uuid}`);
  } catch (e) {
    showDanger(messageErreur(e), 'Création impossible', 7000);
  } finally {
    envoi.value = false;
  }
};

const adapter = async (grille) => {
  try {
    const { data } = await adminService.dupliquer(grille.uuid, { portee: 'departement', libelle: `${grille.libelle} (département)` });
    showSuccess('Adaptez-la puis publiez-la.', 'Copie créée', 4000);
    router.push(`/unifolio/admin/grilles/${data.uuid}`);
  } catch (e) {
    showDanger(messageErreur(e), 'Copie impossible', 7000);
  }
};
</script>

<template>
  <HeaderComponent
    icon="pi pi-table"
    titre="Grilles d'évaluation"
    description="Critères, échelle et versions. Une version publiée est figée : les évaluations y restent attachées."
    :show-back="true"
    back-url="/unifolio"
    color="emerald"
  >
    <template #actions>
      <Button label="Nouvelle grille" icon="pi pi-plus" @click="ouvrir" />
    </template>
  </HeaderComponent>

  <LoadingBar v-if="chargement" />

  <div v-else class="flex flex-col gap-4">
    <SelectButton
      v-model="filtre"
      :options="GRANULARITES"
      option-label="label"
      option-value="value"
      aria-label="Filtrer par granularité"
    />

    <EmptyState
      v-if="visibles.length === 0"
      icon="pi pi-table"
      color="emerald"
      title="Aucune grille"
      description="Créez une grille ou demandez l'installation des grilles nationales (commande unifolio:grilles:init)."
    />

    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
      <Card bare v-for="g in visibles" :key="g.uuid" class="p-4 m-0 flex flex-col gap-3" :class="{ 'opacity-60': !g.actif }">
        <div class="flex items-start justify-between gap-2">
          <span class="font-semibold">{{ g.libelle }}</span>
          <Tag :value="PORTEES[g.portee].label" :severity="PORTEES[g.portee].severity" :icon="PORTEES[g.portee].icon" />
        </div>
        <span class="text-sm text-muted-color">{{ g.granularite.libelle }} · {{ g.libellePortee }}</span>
        <div class="flex flex-wrap gap-2">
          <Tag v-if="g.versionPubliee" :value="`v${g.versionPubliee} publiée le ${formatDate(g.publieeLe)}`" severity="success" />
          <Tag v-if="g.brouillon" :value="`v${g.brouillon} en brouillon`" severity="warn" />
          <Tag v-if="!g.actif" value="Désactivée" severity="secondary" />
        </div>
        <div class="flex gap-2 mt-auto">
          <Button :label="g.modifiable ? 'Modifier' : 'Consulter'" :icon="g.modifiable ? 'pi pi-pencil' : 'pi pi-eye'" size="small" outlined @click="router.push(`/unifolio/admin/grilles/${g.uuid}`)" />
          <SupprimerElement v-if="g.modifiable && !g.versionPubliee" titre="Supprimer la grille" :message="`Supprimer définitivement « ${g.libelle} » ?`" :supprimer="() => adminService.supprimerGrille(g.uuid)" @supprime="charger" />
          <Button v-if="!g.modifiable" label="Adapter pour mon département" icon="pi pi-copy" size="small" text @click="adapter(g)" />
        </div>
      </Card>
    </div>
  </div>

  <Dialog v-model:visible="dialogue" header="Nouvelle grille" modal :style="{ width: '36rem' }" :breakpoints="{ '640px': '95vw' }">
    <div class="flex flex-col gap-4">
      <div class="flex flex-col gap-1">
        <ValidatedInput v-model="form.libelle" name="g-libelle" label="Libellé" compact />
      </div>
      <div class="flex flex-col gap-1">
        <ValidatedInput v-model="form.granularite" name="g-gran" label="Évalue" type="select" :options="GRANULARITES" compact />
      </div>
      <div class="flex flex-col gap-1">
        <span class="font-medium">Portée</span>
        <!-- Exception ValidatedInput : SelectButton (bouton segmenté), non couvert par ValidatedInput. -->
        <SelectButton
          v-model="form.portee"
          :options="[{ value: 'departement', label: 'Mon département' }, { value: 'diplome', label: 'Une formation' }]"
          option-label="label"
          option-value="value"
          :allow-empty="false"
        />
        <ValidatedInput
          v-if="form.portee === 'diplome'"
          v-model="form.diplome"
          name="g-diplome"
          type="select"
          :options="formations.map(f => ({ label: f.libelle, value: f.id }))"
          placeholder="Choisir la formation"
          :input-attrs="{ 'aria-label': 'Formation' }"
          class="mt-2"
          compact
        />
      </div>
      <div class="flex flex-col gap-1">
        <ValidatedInput v-model="form.description" name="g-desc" label="Description" type="textarea" :rows="3" :input-attrs="{ autoResize: true }" compact />
      </div>
    </div>
    <template #footer>
      <Button label="Annuler" severity="secondary" outlined @click="dialogue = false" />
      <Button label="Créer" icon="pi pi-check" :loading="envoi" :disabled="!form.libelle.trim() || (form.portee === 'diplome' && !form.diplome)" @click="creer" />
    </template>
  </Dialog>
</template>
