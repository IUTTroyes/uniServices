<script setup>
import { computed, onMounted, ref } from 'vue';
import { ButtonDelete, Card } from '@components';
import Select from 'primevue/select';
import MultiSelect from 'primevue/multiselect';
import InputText from 'primevue/inputtext';
import Button from 'primevue/button';
import {
  searchOrganisationPersonnelsService, getHabilitationsPersonnelService, updateHabilitationsPersonnelService,
  deleteHabilitationPersonnelService, getPermissionsCatalogueService,
} from '@requests';
import { showDanger } from '@helpers/toast.js';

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
const modules = computed(() => (props.organisation.modules ?? []).map(m => m.cle));
const institutions = computed(() => [{ id: null, libelle: 'Instance entière' }, ...props.organisation.etablissements]);
const services = computed(() => (props.organisation.services || []).filter(s => s.etablissement === form.value.etablissement));
const departments = computed(() => (props.organisation.departements || []).filter(d => d.etablissement === form.value.etablissement));
const existing = computed(() => rows.value.some(r => r.etablissement === form.value.etablissement && r.service === form.value.service && r.departement === form.value.departement));
const availableRoles = computed(() => roles.value.filter(r => r.role !== 'ROLE_RESP_PARCOURS' && (form.value.etablissement === null || !['SUPER_ADMIN', 'ROLE_SUPER_ADMIN'].includes(r.role))));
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
    <form class="flex gap-3 mb-4" @submit.prevent="rechercher">
      <InputText v-model="search" placeholder="Nom ou prénom" aria-label="Rechercher un personnel" />
      <Button type="submit" label="Rechercher" icon="pi pi-search" />
    </form>
    <div class="flex flex-col gap-3">
      <Select v-model="person" :options="users" option-label="libelle" option-value="id" placeholder="Personnel" aria-label="Personnel" @change="charger" />
      <template v-if="person">
        <template v-if="!fixe">
          <Select v-model="form.etablissement" :options="institutions" option-label="libelle" option-value="id" aria-label="Périmètre d’habilitation"
            @change="form.service = null; form.departement = null; choisir()" />
          <p>Sans département ni service, le rattachement et les droits portent directement sur l’établissement.</p>
        </template>
        <template v-if="!fixe && form.etablissement !== null">
          <Select v-model="form.service" :options="services" option-label="libelle" option-value="id" show-clear placeholder="Service facultatif" aria-label="Service" @change="form.departement = null; choisir()" />
          <Select v-model="form.departement" :options="departments" option-label="libelle" option-value="id" show-clear placeholder="Département facultatif" aria-label="Département" @change="form.service = null; choisir()" />
        </template>
        <MultiSelect v-model="form.packages" :options="modules" placeholder="Applications autorisées" aria-label="Applications autorisées" />
        <MultiSelect v-model="form.permissions" :options="availableRoles" option-label="label" option-value="role" filter placeholder="Habilitations" aria-label="Habilitations" />
        <p>Retirez les habilitations pour révoquer les droits dans ce périmètre. Les responsabilités de parcours restent gérées dans l’écran des diplômes.</p>
        <Button label="Enregistrer les habilitations" icon="pi pi-save" :loading="saving" @click="save" />
        <div v-if="form.etablissement !== null && existing">
          <ButtonDelete label="Supprimer ce rattachement ou cette affectation" tooltip="Supprime le rattachement ou l’affectation et ses habilitations" @confirm-delete="supprimer" />
        </div>
      </template>
    </div>
  </Card>
</template>
