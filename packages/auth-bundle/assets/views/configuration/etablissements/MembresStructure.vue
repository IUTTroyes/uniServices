<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import Button from 'primevue/button';
import DataTable from 'primevue/datatable';
import Column from 'primevue/column';
import Dialog from 'primevue/dialog';
import Tag from 'primevue/tag';
import { ButtonDelete, ErrorState, ValidatedInput, validationRules, ListSkeleton } from '@components';
import { hasPermission } from '@utils/permissions';
import {
  getMembresStructureService, getCandidatsStructureService, saveMembreStructureService, deleteMembreStructureService,
  getPermissionsCatalogueService,
} from '@requests';
import { rolesAttribuables } from '../organisationSettings';
import { grouperRolesParNiveau } from '@utils/roleCatalog';

/**
 * Membres d'un département ou d'un service. Utilisé par le super administrateur (fiche établissement)
 * et par la direction de la structure (« Ma structure »). Le serveur applique les mêmes règles.
 */
const props = defineProps({
  type: { type: String, required: true },
  structureId: { type: Number, required: true },
});

const chargement = ref(true), enregistrement = ref(false), hasError = ref(false);
const donnees = ref({ membres: [], rolesReserves: [], modules: [] });
const catalogue = ref([]);
const dialogue = ref(false), edite = ref(null), candidat = ref(null), suggestions = ref([]);
const form = ref({ permissions: [], packages: [] });
const candidatValide = ref(false);
const reglesCandidat = [
  validationRules.required,
  { validate: valeur => !!valeur?.id, message: 'Sélectionnez un personnel dans la liste.' },
];

// Pilote seulement l'interface : le serveur refuse lui-même les rôles réservés hors super administrateur.
const superAdmin = computed(() => hasPermission('isSuperAdmin'));
// Administrateur de l'établissement de la structure : indiqué par le serveur.
const adminEtablissement = computed(() => !superAdmin.value && !!donnees.value.adminEtablissement);
const interdits = computed(() => adminEtablissement.value ? (donnees.value.rolesSuperAdminSeul ?? []) : []);
const roles = computed(() => rolesAttribuables(catalogue.value, props.type === 'services' ? 'service' : 'departement', donnees.value.rolesReserves, superAdmin.value || adminEtablissement.value, interdits.value));
// Rôles du niveau de la structure (service ou département), regroupés par fonction métier.
const optionsRoles = computed(() => (grouperRolesParNiveau(roles.value, [props.type === 'services' ? 'service' : 'departement'])[0]?.groupes ?? [])
  .map(g => ({ label: g.libelle, items: g.roles.map(r => ({ label: r.label, value: r.role })) })));
const optionsModules = computed(() => donnees.value.modules.map(m => ({ label: m.libelle, value: m.cle })));
const libelleRole = (role) => catalogue.value.find(r => r.role === role)?.label ?? role;
const modifiable = (membre) => superAdmin.value
  || (adminEtablissement.value && !membre.permissions.some(r => interdits.value.includes(r)))
  || (!membre.direction && !membre.permissions.some(r => donnees.value.rolesReserves.includes(r)));

const charger = async () => {
  chargement.value = true; hasError.value = false;
  try { donnees.value = await getMembresStructureService(props.type, props.structureId); }
  catch (error) { console.error('Erreur lors du chargement des membres :', error); hasError.value = true; }
  finally { chargement.value = false; }
};
onMounted(async () => {
  await charger();
  try { catalogue.value = await getPermissionsCatalogueService(); }
  catch (error) { console.error('Erreur lors du chargement du catalogue des rôles :', error); hasError.value = true; }
});
watch(() => [props.type, props.structureId], charger);

const rechercher = async (event) => {
  try { suggestions.value = await getCandidatsStructureService(props.type, props.structureId, event.query); }
  catch { suggestions.value = []; }
};
const ouvrir = (membre = null) => {
  edite.value = membre; candidat.value = null;
  // Les rôles de direction et réservés ne sont pas éditables ici : le serveur les conserve.
  form.value = {
    permissions: (membre?.permissions ?? []).filter(r => roles.value.some(x => x.role === r)),
    packages: [...(membre?.packages ?? [])],
  };
  dialogue.value = true;
};
const enregistrer = async () => {
  if (!edite.value && !candidatValide.value) return;
  const personnel = edite.value?.personnel ?? candidat.value?.id;
  if (!personnel) return;
  enregistrement.value = true;
  try {
    donnees.value.membres = await saveMembreStructureService(props.type, props.structureId, personnel, form.value);
    dialogue.value = false;
  } catch (error) { console.error('Erreur lors de l’enregistrement du membre :', error); }
  finally { enregistrement.value = false; }
};
const retirer = async (membre) => {
  enregistrement.value = true;
  try { donnees.value.membres = await deleteMembreStructureService(props.type, props.structureId, membre.personnel); }
  catch (error) { console.error('Erreur lors du retrait du membre :', error); }
  finally { enregistrement.value = false; }
};
</script>

<template>
  <div class="flex flex-col gap-3">
    <ErrorState v-if="hasError" compact :show-navigation="false" message="Impossible de charger les membres de la structure." />
    <div class="flex justify-between items-center gap-3">
      <p class="m-0 text-muted-color">La direction est désignée par le super administrateur. Seuls les personnels rattachés à l’établissement peuvent être ajoutés.</p>
      <Button label="Ajouter un membre" icon="pi pi-user-plus" size="small" :disabled="chargement || enregistrement" @click="ouvrir()" />
    </div>
    <ListSkeleton v-if="chargement" />
    <DataTable v-else :value="donnees.membres" data-key="personnel" size="small" striped-rows>
      <template #empty>Aucun membre.</template>
      <Column field="libelle" header="Personnel">
        <template #body="{ data }">
          <span>{{ data.libelle }}</span>
          <Tag v-if="data.direction" value="Direction" severity="info" class="ml-2" />
        </template>
      </Column>
      <Column header="Rôles">
        <template #body="{ data }">{{ data.permissions.map(libelleRole).join(', ') || '—' }}</template>
      </Column>
      <Column header="Applications">
        <template #body="{ data }">{{ data.packages.join(', ') || '—' }}</template>
      </Column>
      <Column header="" class="w-32 text-right">
        <template #body="{ data }">
          <div v-if="modifiable(data)" class="flex gap-2 justify-end">
            <Button icon="pi pi-pencil" text rounded size="small" :aria-label="`Modifier ${data.libelle}`" @click="ouvrir(data)" />
            <ButtonDelete v-if="!data.direction" :tooltip="`Retirer ${data.libelle} de la structure`" @confirm-delete="retirer(data)" />
          </div>
        </template>
      </Column>
    </DataTable>

    <Dialog v-model:visible="dialogue" modal :header="edite ? `Membre : ${edite.libelle}` : 'Ajouter un membre'" :style="{ width: '36rem', maxWidth: '95vw' }">
      <form class="flex flex-col gap-3" @submit.prevent="enregistrer">
        <template v-if="!edite">
          <ValidatedInput v-model="candidat" type="autocomplete" name="membre-candidat" label="Personnel" :rules="reglesCandidat"
            :suggestions="suggestions" suggestion-label="libelle" force-selection placeholder="Nom ou prénom"
            @complete="rechercher" @validation="r => candidatValide = r.isValid" />
        </template>
        <ValidatedInput v-model="form.permissions" type="multiselect" display="chip" name="membre-roles" :label="type === 'services' ? 'Rôles de service' : 'Rôles de département'"
          :options="optionsRoles" filter :input-attrs="{ optionGroupLabel: 'label', optionGroupChildren: 'items' }" placeholder="Aucun rôle" />
        <ValidatedInput v-model="form.packages" type="multiselect" display="chip" name="membre-modules" label="Applications"
          :options="optionsModules" placeholder="Aucune application" />
        <small v-if="edite?.direction">Le rôle de direction est conservé ; il se modifie dans la fiche de l’établissement.</small>
        <div class="flex justify-end gap-2">
          <Button type="button" label="Annuler" severity="secondary" outlined @click="dialogue = false" />
          <Button type="submit" label="Enregistrer" icon="pi pi-check" :loading="enregistrement" :disabled="!edite && !candidatValide" />
        </div>
      </form>
    </Dialog>
  </div>
</template>
