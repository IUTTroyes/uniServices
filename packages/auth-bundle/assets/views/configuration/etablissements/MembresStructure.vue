<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import Button from 'primevue/button';
import DataTable from 'primevue/datatable';
import Column from 'primevue/column';
import Dialog from 'primevue/dialog';
import Tag from 'primevue/tag';
import { ButtonDelete, ErrorState, ValidatedInput, validationRules, ListSkeleton, HabilitationRoles } from '@components';
import { hasPermission } from '@utils/permissions';
import {
  getMembresStructureService, getCandidatsStructureService, saveMembreStructureService, deleteMembreStructureService,
  getPermissionsCatalogueService,
} from '@requests';

/**
 * Membres d'un département ou d'un service. Les gestionnaires (super administrateur, administrateur de l'établissement
 * et, pour un département, chef, administrateur, directeur des études ou assistant de ce département, indiqués par
 * `adminEtablissement`) attribuent tous les rôles du niveau, direction et responsable de parcours compris.
 * L'administrateur de l'intranet (`rolesIntranet`) n'attribue que ces rôles, ne modifie ni la direction ni l'administrateur
 * de département, et ne retire qu'un membre qui n'a que des rôles de l'intranet. Pour la direction d'un service,
 * les rôles réservés restent visibles mais désactivés.
 * Le serveur applique les mêmes règles.
 */
const props = defineProps({
  type: { type: String, required: true },
  structureId: { type: Number, required: true },
});

const chargement = ref(true), enregistrement = ref(false), hasError = ref(false);
const donnees = ref({ membres: [], rolesReserves: [], modules: [], diplomes: [] });
const catalogue = ref([]);
const dialogue = ref(false), edite = ref(null), candidat = ref(null), suggestions = ref([]);
const form = ref({ permissions: [], packages: [], responsableParcoursDiplomes: [] });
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
const gestion = computed(() => superAdmin.value || adminEtablissement.value);
// Administrateur de l'intranet du département : liste des rôles qu'il attribue, indiquée par le serveur.
const rolesIntranet = computed(() => gestion.value ? null : (donnees.value.rolesIntranet ?? null));
const intranetSeul = computed(() => Array.isArray(rolesIntranet.value));
const rolesExclus = computed(() => intranetSeul.value
  ? catalogue.value.map(r => r.role).filter(role => !rolesIntranet.value.includes(role)) : []);
const niveau = computed(() => props.type === 'services' ? 'service' : 'departement');
const optionsDiplomes = computed(() => (donnees.value.diplomes ?? []).map(d => ({ label: d.libelle, value: d.id })));
const parcoursSansDiplome = computed(() => form.value.permissions.includes('ROLE_RESP_PARCOURS') && !form.value.responsableParcoursDiplomes.length);
const changerRoles = (permissions) => {
  form.value.permissions = permissions;
  if (!permissions.includes('ROLE_RESP_PARCOURS')) form.value.responsableParcoursDiplomes = [];
};
const optionsModules = computed(() => donnees.value.modules.map(m => ({ label: m.libelle, value: m.cle })));
const libelleRole = (role) => catalogue.value.find(r => r.role === role)?.label ?? role;
const modifiable = (membre) => {
  if (superAdmin.value) return true;
  if (adminEtablissement.value) return !membre.permissions.some(r => interdits.value.includes(r));
  if (intranetSeul.value) return !membre.direction && !membre.permissions.some(r => r === 'ROLE_ADMIN_DEPARTEMENT'
    || (donnees.value.rolesSuperAdminSeul ?? []).includes(r));
  return !membre.direction && !membre.permissions.some(r => donnees.value.rolesReserves.includes(r));
};
const retirable = (membre) => intranetSeul.value
  ? membre.permissions.every(r => rolesIntranet.value.includes(r))
  : gestion.value || !membre.direction;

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
  form.value = {
    permissions: [...(membre?.permissions ?? [])],
    packages: [...(membre?.packages ?? [])],
    responsableParcoursDiplomes: [...(membre?.responsableParcoursDiplomes ?? [])],
  };
  dialogue.value = true;
};
const enregistrer = async () => {
  if (!edite.value && !candidatValide.value) return;
  const personnel = edite.value?.personnel ?? candidat.value?.id;
  if (!personnel || parcoursSansDiplome.value) return;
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
      <p class="m-0 text-muted-color">Le super administrateur, l’administrateur de l’établissement et, pour un département, son chef, son administrateur, son directeur des études ou son assistant attribuent tous les rôles, direction comprise ; l’administrateur de l’intranet, les seuls rôles de l’intranet. Seuls les personnels rattachés à l’établissement peuvent être ajoutés.</p>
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
            <ButtonDelete v-if="retirable(data)" :tooltip="`Retirer ${data.libelle} de la structure`" @confirm-delete="retirer(data)" />
          </div>
        </template>
      </Column>
    </DataTable>

    <Dialog v-model:visible="dialogue" modal :header="edite ? `Membre : ${edite.libelle}` : 'Ajouter un membre'" :style="{ width: '48rem', maxWidth: '95vw' }">
      <form class="flex flex-col gap-3" @submit.prevent="enregistrer">
        <template v-if="!edite">
          <ValidatedInput v-model="candidat" type="autocomplete" name="membre-candidat" label="Personnel" :rules="reglesCandidat"
            :suggestions="suggestions" suggestion-label="libelle" force-selection placeholder="Nom ou prénom"
            @complete="rechercher" @validation="r => candidatValide = r.isValid" />
        </template>
        <div class="flex flex-col gap-1">
          <span class="text-sm font-medium">{{ type === 'services' ? 'Rôles de service' : 'Rôles de département' }}</span>
          <HabilitationRoles
              :catalogue="catalogue"
              :niveau="niveau"
              :permissions="form.permissions"
              :peut-attribuer-reserves="superAdmin"
              :restreindre-direction="!gestion && !intranetSeul"
              :exclure="rolesExclus"
              id-prefix="membre-role"
              @update:permissions="changerRoles"
          >
            <!-- Diplômes du responsable de parcours : juste sous la case du rôle, s'il est coché. -->
            <template #detail-role="{ role, coche }">
              <div v-if="role.role === 'ROLE_RESP_PARCOURS' && coche" class="mt-1 mb-2" data-test="parcours-diplomes">
                <ValidatedInput v-model="form.responsableParcoursDiplomes" type="multiselect" display="chip" name="membre-parcours-diplomes"
                  label="Diplômes du responsable de parcours (au moins un)" :options="optionsDiplomes" filter placeholder="Sélectionner les diplômes" />
                <small v-if="!optionsDiplomes.length" class="text-orange-600">Aucun diplôme dans ce département : ce rôle ne peut pas être attribué.</small>
                <small v-else-if="parcoursSansDiplome" class="text-orange-600">Choisissez au moins un diplôme pour enregistrer ce rôle.</small>
              </div>
            </template>
          </HabilitationRoles>
        </div>
        <ValidatedInput v-model="form.packages" type="multiselect" display="chip" name="membre-modules" label="Applications"
          :options="optionsModules" placeholder="Aucune application" />
        <div class="flex justify-end gap-2">
          <Button type="button" label="Annuler" severity="secondary" outlined @click="dialogue = false" />
          <Button type="submit" label="Enregistrer" icon="pi pi-check" :loading="enregistrement" :disabled="(!edite && !candidatValide) || parcoursSansDiplome" />
        </div>
      </form>
    </Dialog>
  </div>
</template>
