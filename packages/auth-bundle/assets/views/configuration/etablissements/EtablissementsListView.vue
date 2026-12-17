<script setup>
import { onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { HeaderComponent, ErrorState, ValidatedInput, validationRules, ListSkeleton } from '@components';
import Button from 'primevue/button';
import DataTable from 'primevue/datatable';
import Column from 'primevue/column';
import Dialog from 'primevue/dialog';
import Tag from 'primevue/tag';
import { getOrganisationAdministrationService, createEtablissementService } from '@requests';
import { regleNonVide } from '../organisationSettings';
import { hasPermission } from '@utils/permissions';

/**
 * Établissements de l'installation (super administrateur) ou établissements administrés (ROLE_ETAB_ADMIN) :
 * le serveur ne renvoie que ceux-ci ; création et configuration commune restent au super administrateur.
 */
const router = useRouter();
const isSuperAdmin = hasPermission('isSuperAdmin');
const organisation = ref({ etablissements: [], modules: [] });
const chargement = ref(true), hasError = ref(false), dialogue = ref(false), enregistrement = ref(false);
const form = ref({ libelle: '', pedagogique: true });
const libelleValide = ref(false);
const reglesLibelle = [validationRules.required, regleNonVide, validationRules.maxLength(255)];

const charger = async () => {
  chargement.value = true; hasError.value = false;
  try { organisation.value = await getOrganisationAdministrationService(); }
  catch (error) { console.error('Erreur lors du chargement des établissements :', error); hasError.value = true; }
  finally { chargement.value = false; }
};
onMounted(charger);

const modulesActifs = (e) => Object.values(e.modulesEffectifs ?? {}).filter(Boolean).length;
const integrationsPropres = (e) => Object.keys(e.settings?.integrations ?? {}).length;
const ouvrir = (id) => router.push(`/auth/configuration/etablissements/${id}`);
const creer = async () => {
  if (!libelleValide.value) return;
  enregistrement.value = true;
  try {
    const cree = await createEtablissementService({ libelle: form.value.libelle.trim(), pedagogique: form.value.pedagogique, actif: true });
    dialogue.value = false;
    ouvrir(cree.id);
  } catch (error) { console.error('Erreur lors de la création de l’établissement :', error); }
  finally { enregistrement.value = false; }
};
</script>

<template>
  <HeaderComponent titre="Établissements" description="Caractéristiques, structures, applications et intégrations de chaque établissement" icon="pi pi-building" color="blue" back-url="/auth/configuration" />
  <ErrorState v-if="hasError" message="Impossible de charger les établissements." />
  <div v-else class="card flex flex-col gap-4">
    <div class="card-header">
      <div v-if="isSuperAdmin" class="flex flex-wrap gap-2 justify-end">
        <Button label="Configuration commune" icon="pi pi-sliders-h" severity="secondary" outlined @click="ouvrir('commune')" />
        <Button label="Créer un établissement" icon="pi pi-plus" @click="form = { libelle: '', pedagogique: true }; dialogue = true" />
      </div>
    </div>
    <div class="card-body">
      <ListSkeleton v-if="chargement" />
      <DataTable v-else :value="organisation.etablissements" data-key="id" striped-rows row-hover class="cursor-pointer" @row-click="ouvrir($event.data.id)">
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
        <Column v-if="isSuperAdmin" header="Intégrations propres">
          <template #body="{ data }">{{ integrationsPropres(data) }}</template>
        </Column>
        <Column header="" class="w-16">
          <template #body="{ data }"><Button icon="pi pi-arrow-right" text rounded :aria-label="`Ouvrir ${data.libelle}`" @click.stop="ouvrir(data.id)" /></template>
        </Column>
      </DataTable>
    </div>

    <Dialog v-model:visible="dialogue" modal header="Nouvel établissement" :style="{ width: '30rem', maxWidth: '95vw' }">
      <form class="flex flex-col gap-3" @submit.prevent="creer">
        <ValidatedInput v-model="form.libelle" name="etablissement-libelle" label="Libellé" :rules="reglesLibelle"
          @validation="r => libelleValide = r.isValid" />
        <ValidatedInput v-model="form.pedagogique" type="toggle" name="etablissement-pedagogique" label="Établissement d’enseignement" />
        <small>Les autres caractéristiques se renseignent dans la fiche, ouverte après la création.</small>
        <div class="flex justify-end gap-2">
          <Button type="button" label="Annuler" severity="secondary" outlined @click="dialogue = false" />
          <Button type="submit" label="Créer" icon="pi pi-check" :loading="enregistrement" :disabled="!libelleValide" />
        </div>
      </form>
    </Dialog>
  </div>
</template>
