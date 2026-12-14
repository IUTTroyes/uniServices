<script setup>
import { computed, onMounted, ref } from 'vue';
import { ButtonDelete, Card, ValidatedInput } from '@components';
import Button from 'primevue/button';
import {
  searchOrganisationPersonnelsService, getHabilitationsPersonnelService, updateHabilitationsPersonnelService,
  deleteHabilitationPersonnelService, getPermissionsCatalogueService,
} from '@requests';
import { showDanger } from '@helpers/toast.js';
import { hasPermission } from '@utils/permissions';
import { grouperRolesParNiveau, NIVEAUX_ATTRIBUTION } from '@utils/roleCatalog';

/**
 * `etablissementFixe` : identifiant d'établissement, ou 'instance', pour n'éditer que ce niveau (fiche établissement).
 * Absent : choix libre du périmètre, y compris service ou département.
 */
const props = defineProps({
  organisation: { type: Object, required: true },
  etablissementFixe: { type: [Number, String], default: undefined },
});
const emit = defineEmits(['saved']);
const fixe = computed(() => props.etablissementFixe !== undefined);
const users = ref([]), person = ref(null), search = ref(''), rows = ref([]), roles = ref([]);
const form = ref({ etablissement: props.etablissementFixe === 'instance' ? null : (props.etablissementFixe ?? null), service: null, departement: null, permissions: [], packages: [] });
const saving = ref(false);
/** ValidatedInput attend des options { label, value }. */
const enOptions = (liste, label = 'libelle', value = 'id') => (liste ?? []).map(o => ({ label: o[label], value: o[value] }));
const personnels = computed(() => enOptions(users.value));
const modules = computed(() => (props.organisation.modules ?? []).map(m => ({ label: m.cle, value: m.cle })));
const institutions = computed(() => enOptions([{ id: null, libelle: 'Instance entière' }, ...props.organisation.etablissements]));
const services = computed(() => enOptions((props.organisation.services || []).filter(s => s.etablissement === form.value.etablissement)));
const departments = computed(() => enOptions((props.organisation.departements || []).filter(d => d.etablissement === form.value.etablissement)));
const existing = computed(() => rows.value.some(r => r.etablissement === form.value.etablissement && r.service === form.value.service && r.departement === form.value.departement));
// Le serveur applique les mêmes règles : chaque rôle ne s'attribue qu'aux niveaux déclarés par le registre (`niveaux`) ;
// un administrateur d'établissement n'attribue pas les rôles réservés au super administrateur.
const superAdmin = hasPermission('isSuperAdmin');
const ROLES_SUPER_ADMIN_SEUL = ['SUPER_ADMIN', 'ROLE_ETAB_ADMIN', 'ROLE_DIRECTEUR_IUT', 'ROLE_CHEF_SERVICES_ADMINISTRATIFS'];
const niveau = computed(() => form.value.etablissement === null ? 'instance'
  : form.value.departement ? 'departement' : form.value.service ? 'service' : 'etablissement');
// Rôles du niveau de l'habilitation éditée, regroupés par module (options groupées de la liste multiple).
const availableRoles = computed(() => (grouperRolesParNiveau(roles.value, [niveau.value],
  r => r.role !== 'ROLE_RESP_PARCOURS' && (superAdmin || !ROLES_SUPER_ADMIN_SEUL.includes(r.role)))[0]?.modules ?? [])
  .map(m => ({ label: m.libelle, items: enOptions(m.roles, 'label', 'role') })));
const libelleNiveau = computed(() => NIVEAUX_ATTRIBUTION.find(n => n.cle === niveau.value)?.libelle ?? 'Habilitations');
const rechercher = async () => {
  try { users.value = await searchOrganisationPersonnelsService(search.value); }
  catch (error) { console.error('Erreur lors de la recherche de personnels :', error); showDanger('Recherche de personnels impossible.'); }
};
const charger = async () => {
  rows.value = []; choisir();
  try { rows.value = await getHabilitationsPersonnelService(person.value); choisir(); return true; }
  catch (error) { console.error('Erreur lors de la lecture des habilitations :', error); showDanger('Lecture des habilitations impossible.'); return false; }
};
const choisir = () => {
  const row = rows.value.find(r => r.etablissement === form.value.etablissement && r.service === form.value.service && r.departement === form.value.departement);
  form.value.permissions = [...(row?.permissions || [])];
  form.value.packages = [...(row?.packages || [])];
};
const choisirPersonnel = (id) => { person.value = id; if (id) charger(); };
const choisirEtablissement = (id) => { form.value.etablissement = id; form.value.service = null; form.value.departement = null; choisir(); };
const choisirService = (id) => { form.value.service = id ?? null; form.value.departement = null; choisir(); };
const choisirDepartement = (id) => { form.value.departement = id ?? null; form.value.service = null; choisir(); };
const save = async () => {
  saving.value = true;
  try { await updateHabilitationsPersonnelService(person.value, form.value); await charger(); emit('saved'); }
  catch (error) { console.error('Erreur lors de l’enregistrement des habilitations :', error); }
  finally { saving.value = false; }
};
const supprimer = async () => {
  saving.value = true;
  const { etablissement, service, departement } = form.value;
  try {
    await deleteHabilitationPersonnelService(person.value, { etablissement, service, departement });
    await charger();
    emit('saved');
  } catch (error) { console.error('Erreur lors de la suppression du rattachement :', error); }
  finally { saving.value = false; }
};
onMounted(async () => {
  await rechercher();
  try { roles.value = await getPermissionsCatalogueService(); }
  catch (error) { console.error('Erreur lors du chargement du catalogue des permissions :', error); showDanger('Catalogue des permissions indisponible.'); }
});
</script>

<template>
  <Card title="Rattachements et habilitations" icon="pi pi-users" color="blue">
    <form class="flex flex-wrap items-end gap-3 mb-4" @submit.prevent="rechercher">
      <ValidatedInput v-model="search" name="recherche-personnel" label="Rechercher un personnel" placeholder="Nom ou prénom" compact />
      <Button type="submit" label="Rechercher" icon="pi pi-search" />
    </form>
    <div class="flex flex-col gap-3">
      <ValidatedInput type="select" name="habilitation-personnel" label="Personnel" :model-value="person" :options="personnels" placeholder="Personnel" filter
        @update:model-value="choisirPersonnel" />
      <template v-if="person">
        <template v-if="!fixe">
          <ValidatedInput type="select" name="habilitation-perimetre" label="Périmètre d’habilitation" :model-value="form.etablissement" :options="institutions"
            @update:model-value="choisirEtablissement" />
          <p>Sans département ni service, le rattachement et les droits portent directement sur l’établissement.</p>
        </template>
        <template v-if="!fixe && form.etablissement !== null">
          <ValidatedInput type="select" name="habilitation-service" label="Service" :model-value="form.service" :options="services" show-clear
            placeholder="Service facultatif" @update:model-value="choisirService" />
          <ValidatedInput type="select" name="habilitation-departement" label="Département" :model-value="form.departement" :options="departments" show-clear
            placeholder="Département facultatif" @update:model-value="choisirDepartement" />
        </template>
        <ValidatedInput v-model="form.packages" type="multiselect" name="habilitation-applications" label="Applications autorisées" :options="modules"
          placeholder="Applications autorisées" />
        <ValidatedInput v-model="form.permissions" type="multiselect" name="habilitation-roles" :label="libelleNiveau" :options="availableRoles" filter
          :input-attrs="{ optionGroupLabel: 'label', optionGroupChildren: 'items' }" placeholder="Habilitations" />
        <p>Retirez les habilitations pour révoquer les droits dans ce périmètre. Les responsabilités de parcours restent gérées dans l’écran des diplômes.</p>
        <Button label="Enregistrer les habilitations" icon="pi pi-save" :loading="saving" @click="save" />
        <div v-if="form.etablissement !== null && existing">
          <ButtonDelete label="Supprimer ce rattachement ou cette affectation" tooltip="Supprime le rattachement ou l’affectation et ses habilitations" @confirm-delete="supprimer" />
        </div>
      </template>
    </div>
  </Card>
</template>
