<script setup>
import { onMounted, ref } from 'vue';
import Button from 'primevue/button';
import DataTable from 'primevue/datatable';
import Column from 'primevue/column';
import Dialog from 'primevue/dialog';
import Message from 'primevue/message';
import Tag from 'primevue/tag';
import { ButtonDelete, ErrorState, ValidatedInput, validationRules, ListSkeleton } from '@components';
import {
  getEtablissementStructuresService, searchOrganisationPersonnelsService, updateDirectionStructureService,
  createDepartementService, updateDepartementService, deleteDepartementService,
  createServiceService, updateServiceService, deleteServiceService,
} from '@requests';
import { showDanger } from '@helpers/toast.js';
import MembresStructure from './MembresStructure.vue';
import { regleNonVide } from '../organisationSettings';

/** Départements et services : libellé, statut et direction (configuration de base de l'établissement). */
const props = defineProps({ etablissement: { type: Object, required: true } });

const TYPES = [
  { cle: 'departements', titre: 'Départements', singulier: 'département', max: 255,
    creer: createDepartementService, modifier: updateDepartementService, supprimer: deleteDepartementService },
  { cle: 'services', titre: 'Services', singulier: 'service', max: 50,
    creer: createServiceService, modifier: updateServiceService, supprimer: deleteServiceService },
];
const structures = ref({ departements: [], services: [] });
const chargement = ref(true), enregistrement = ref(false), hasError = ref(false);
const dialogue = ref(false), type = ref(TYPES[0]), form = ref({}), suggestions = ref([]);
const membres = ref(null);
const libelleValide = ref(false);

const charger = async () => {
  chargement.value = true; hasError.value = false;
  try { structures.value = await getEtablissementStructuresService(props.etablissement.id); }
  catch (error) { console.error('Erreur lors du chargement des structures :', error); hasError.value = true; }
  finally { chargement.value = false; }
};
onMounted(charger);

const rechercher = async (event) => {
  try { suggestions.value = await searchOrganisationPersonnelsService(event.query); }
  catch { suggestions.value = []; }
};
const ouvrir = (t, structure = null) => {
  type.value = t;
  form.value = { id: structure?.id ?? null, libelle: structure?.libelle ?? '', actif: structure?.actif ?? true, direction: [...(structure?.direction ?? [])] };
  dialogue.value = true;
};

/** Structure par son opération API, puis direction par sa route dédiée. */
const enregistrer = async () => {
  if (!libelleValide.value) return;
  enregistrement.value = true;
  const donnees = { libelle: form.value.libelle.trim(), actif: form.value.actif };
  try {
    if (form.value.id) {
      await type.value.modifier(form.value.id, donnees);
    } else {
      const cree = await type.value.creer({ ...donnees, etablissement: `/api/etablissements/${props.etablissement.id}` });
      form.value.id = cree.id; // une nouvelle tentative modifie la structure créée au lieu d'en créer une autre
    }
  } catch (error) {
    console.error('Erreur lors de l’enregistrement de la structure :', error);
    enregistrement.value = false;
    return;
  }
  try {
    await updateDirectionStructureService(type.value.cle, form.value.id, form.value.direction.map(p => p.id), false);
    dialogue.value = false;
  } catch (error) {
    console.error('Erreur lors de l’enregistrement de la direction :', error);
    showDanger(error.response?.data?.detail || 'La structure est enregistrée, mais pas sa direction.');
  } finally {
    enregistrement.value = false;
    await charger();
  }
};

/** Refusée (409) tant que la structure est utilisée : le message du serveur invite à la désactiver. */
const supprimer = async (t, structure) => {
  try {
    await t.supprimer(structure.id);
    await charger();
  } catch (error) { console.error('Erreur lors de la suppression de la structure :', error); }
};
</script>

<template>
  <div class="flex flex-col gap-6">
    <Message severity="info" :closable="false" icon="pi pi-info-circle">
      L’établissement définit ses structures et leur direction. La direction configure ensuite sa structure en détail et gère ses membres.
    </Message>
    <section v-for="t in TYPES" :key="t.cle" class="card">
      <div class="card-header flex flex-wrap justify-between items-center gap-2">
        <h2 class="m-0!">{{ t.titre }}</h2>
        <Button :label="`Ajouter un ${t.singulier}`" icon="pi pi-plus" size="small" outlined :disabled="chargement" @click="ouvrir(t)" />
      </div>
      <div class="card-body">
        <ListSkeleton v-if="chargement" />
        <ErrorState v-else-if="hasError" compact :show-navigation="false" message="Impossible de charger les structures." />
        <DataTable v-else :value="structures[t.cle]" data-key="id" size="small" striped-rows
          paginator :rows="10">
          <template #empty>Aucun {{ t.singulier }}.</template>
          <Column field="libelle" header="Libellé" />
          <Column header="Direction">
            <template #body="{ data }">{{ data.direction.map(p => p.libelle).join(', ') || 'Non désignée' }}</template>
          </Column>
          <Column field="membres" header="Membres" class="w-24" />
          <Column header="Statut" class="w-28">
            <template #body="{ data }"><Tag :value="data.actif ? 'Actif' : 'Inactif'" :severity="data.actif ? 'success' : 'secondary'" /></template>
          </Column>
          <Column header="" class="w-40 text-right">
            <template #body="{ data }">
              <div class="flex gap-2 justify-end">
                <Button icon="pi pi-pencil" text rounded size="small" :aria-label="`Modifier ${data.libelle}`" @click="ouvrir(t, data)" />
                <Button icon="pi pi-users" text rounded size="small" :aria-label="`Membres de ${data.libelle}`" @click="membres = { type: t.cle, id: data.id, libelle: data.libelle }" />
                <ButtonDelete :tooltip="`Supprimer ${data.libelle}`" @confirm-delete="supprimer(t, data)" />
              </div>
            </template>
          </Column>
        </DataTable>
      </div>
    </section>

    <Dialog v-model:visible="dialogue" modal :header="form.id ? `Modifier le ${type.singulier}` : `Nouveau ${type.singulier}`" :style="{ width: '34rem', maxWidth: '95vw' }">
      <form class="flex flex-col gap-3" @submit.prevent="enregistrer">
        <ValidatedInput v-model="form.libelle" name="structure-libelle" label="Libellé"
          :rules="[validationRules.required, regleNonVide, validationRules.maxLength(type.max)]"
          @validation="r => libelleValide = r.isValid" />
        <ValidatedInput v-model="form.direction" type="autocomplete" name="structure-direction" label="Personnels de direction" multiple
          :suggestions="suggestions" suggestion-label="libelle" placeholder="Rechercher un personnel" @complete="rechercher" />
        <small>Un personnel non rattaché à l’établissement y est rattaché. Retirer un personnel de la direction conserve son affectation.</small>
        <small>Une structure utilisée (personnels, diplômes, demandes…) ne peut pas être supprimée : désactivez-la.</small>
        <ValidatedInput v-model="form.actif" type="toggle" name="structure-actif" :label="type.singulier === 'service' ? 'Service actif' : 'Département actif'" />
        <div class="flex justify-end gap-2">
          <Button type="button" label="Annuler" severity="secondary" outlined @click="dialogue = false" />
          <Button type="submit" label="Enregistrer" icon="pi pi-check" :loading="enregistrement" :disabled="!libelleValide" />
        </div>
      </form>
    </Dialog>

    <Dialog :visible="!!membres" modal :header="`Membres : ${membres?.libelle ?? ''}`" :style="{ width: '64rem', maxWidth: '95vw' }" @update:visible="v => { if (!v) { membres = null; charger(); } }">
      <MembresStructure v-if="membres" :type="membres.type" :structure-id="membres.id" />
    </Dialog>
  </div>
</template>
