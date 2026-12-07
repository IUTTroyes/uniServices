<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import Button from 'primevue/button';
import DataTable from 'primevue/datatable';
import Column from 'primevue/column';
import Dialog from 'primevue/dialog';
import MultiSelect from 'primevue/multiselect';
import AutoComplete from 'primevue/autocomplete';
import Message from 'primevue/message';
import Tag from 'primevue/tag';
import api from '@helpers/axios';
import { rolesAttribuables } from '../organisationSettings';

/**
 * Membres d'un département ou d'un service. Utilisé par le super administrateur (fiche établissement)
 * et par la direction de la structure (« Ma structure »). Le serveur applique les mêmes règles.
 */
const props = defineProps({
  type: { type: String, required: true },
  structureId: { type: Number, required: true },
});

const chargement = ref(true), enregistrement = ref(false), erreur = ref(''), succes = ref('');
const donnees = ref({ membres: [], rolesReserves: [], modules: [], superAdmin: false });
const catalogue = ref([]);
const dialogue = ref(false), edite = ref(null), candidat = ref(null), suggestions = ref([]);
const form = ref({ permissions: [], packages: [] });

const base = computed(() => `/api/organisation/structures/${props.type}/${props.structureId}`);
const roles = computed(() => rolesAttribuables(catalogue.value, donnees.value.rolesReserves, donnees.value.superAdmin));
const libelleRole = (role) => catalogue.value.find(r => r.role === role)?.label ?? role;
const modifiable = (membre) => donnees.value.superAdmin
  || (!membre.direction && !membre.permissions.some(r => donnees.value.rolesReserves.includes(r)));

const charger = async () => {
  chargement.value = true; erreur.value = '';
  try { donnees.value = (await api.get(`${base.value}/membres`)).data; }
  catch (e) { erreur.value = e.response?.data?.detail || 'Chargement des membres impossible.'; }
  finally { chargement.value = false; }
};
onMounted(async () => {
  await charger();
  try { catalogue.value = Object.values((await api.get('/api/security/permissions')).data).flat(); }
  catch { erreur.value = 'Catalogue des rôles indisponible.'; }
});
watch(() => [props.type, props.structureId], charger);

const rechercher = async (event) => {
  try { suggestions.value = (await api.get(`${base.value}/candidats`, { params: { recherche: event.query } })).data; }
  catch { suggestions.value = []; }
};
const ouvrir = (membre = null) => {
  edite.value = membre; candidat.value = null; succes.value = ''; erreur.value = '';
  // Les rôles de direction et réservés ne sont pas éditables ici : le serveur les conserve.
  form.value = {
    permissions: (membre?.permissions ?? []).filter(r => roles.value.some(x => x.role === r)),
    packages: [...(membre?.packages ?? [])],
  };
  dialogue.value = true;
};
const enregistrer = async () => {
  const personnel = edite.value?.personnel ?? candidat.value?.id;
  if (!personnel) { erreur.value = 'Choisissez un personnel.'; return; }
  enregistrement.value = true; erreur.value = '';
  try {
    donnees.value.membres = (await api.put(`${base.value}/membres/${personnel}`, form.value)).data;
    succes.value = 'Membre enregistré.'; dialogue.value = false;
  } catch (e) { erreur.value = e.response?.data?.detail || 'Enregistrement impossible.'; }
  finally { enregistrement.value = false; }
};
const retirer = async (membre) => {
  if (!window.confirm(`Retirer ${membre.libelle} de la structure ?`)) return;
  enregistrement.value = true; erreur.value = ''; succes.value = '';
  try {
    donnees.value.membres = (await api.delete(`${base.value}/membres/${membre.personnel}`)).data;
    succes.value = 'Membre retiré.';
  } catch (e) { erreur.value = e.response?.data?.detail || 'Retrait impossible.'; }
  finally { enregistrement.value = false; }
};
</script>

<template>
  <div class="flex flex-col gap-3">
    <Message v-if="erreur" severity="error" :closable="false">{{ erreur }}</Message>
    <Message v-if="succes" severity="success" :closable="false">{{ succes }}</Message>
    <div class="flex justify-between items-center gap-3">
      <p class="m-0 text-muted-color">La direction est désignée par le super administrateur. Seuls les personnels rattachés à l’établissement peuvent être ajoutés.</p>
      <Button label="Ajouter un membre" icon="pi pi-user-plus" size="small" :disabled="chargement || enregistrement" @click="ouvrir()" />
    </div>
    <DataTable :value="donnees.membres" :loading="chargement" data-key="personnel" size="small" striped-rows>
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
            <Button v-if="!data.direction" icon="pi pi-times" text rounded size="small" severity="danger" :aria-label="`Retirer ${data.libelle}`" :disabled="enregistrement" @click="retirer(data)" />
          </div>
        </template>
      </Column>
    </DataTable>

    <Dialog v-model:visible="dialogue" modal :header="edite ? `Membre : ${edite.libelle}` : 'Ajouter un membre'" :style="{ width: '36rem', maxWidth: '95vw' }">
      <form class="flex flex-col gap-3" @submit.prevent="enregistrer">
        <template v-if="!edite">
          <label for="membre-candidat" class="font-medium">Personnel</label>
          <AutoComplete v-model="candidat" input-id="membre-candidat" :suggestions="suggestions" option-label="libelle" force-selection
            placeholder="Nom ou prénom" @complete="rechercher" />
        </template>
        <label for="membre-roles" class="font-medium">Rôles dans la structure</label>
        <MultiSelect v-model="form.permissions" input-id="membre-roles" :options="roles" option-label="label" option-value="role" filter display="chip" placeholder="Aucun rôle" />
        <label for="membre-modules" class="font-medium">Applications</label>
        <MultiSelect v-model="form.packages" input-id="membre-modules" :options="donnees.modules" option-label="libelle" option-value="cle" display="chip" placeholder="Aucune application" />
        <small v-if="edite?.direction">Le rôle de direction est conservé ; il se modifie dans la fiche de l’établissement.</small>
        <div class="flex justify-end gap-2">
          <Button type="button" label="Annuler" severity="secondary" outlined @click="dialogue = false" />
          <Button type="submit" label="Enregistrer" icon="pi pi-check" :loading="enregistrement" />
        </div>
      </form>
    </Dialog>
  </div>
</template>
