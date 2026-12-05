<script setup>
import { computed, onMounted, ref } from 'vue';
import { ListSkeleton } from '@components';
import Button from 'primevue/button';
import InputText from 'primevue/inputtext';
import Textarea from 'primevue/textarea';
import Select from 'primevue/select';
import ToggleSwitch from 'primevue/toggleswitch';
import Message from 'primevue/message';
import Dialog from 'primevue/dialog';
import api from '@helpers/axios';
import { enregistrerEtablissement } from '@helpers/contexteEtablissement';
import { parseOrganisationSettings, setIntegrationUrl } from './organisationSettings';

const loading = ref(true);
const saving = ref(false);
const error = ref('');
const success = ref('');
const data = ref({ instance: {}, etablissements: [] });
const selection = ref(null);
const form = ref(null);
const settingsText = ref('{}');
const schema = ref(null);
const settings = computed(() => {
  try { return parseOrganisationSettings(settingsText.value); }
  catch { return null; }
});
const modifierUrl = (integration, value) => {
  if (settings.value) settingsText.value = JSON.stringify(setIntegrationUrl(settings.value, integration, value), null, 2);
};
const modules = [
  { value: 'intranet', label: 'Intranet' }, { value: 'finance', label: 'Finances' },
  { value: 'helpdesk', label: 'Helpdesk' }, { value: 'parcauto', label: 'Parc automobile' },
  { value: 'questionnaire', label: 'Questionnaires' }, { value: 'unifolio', label: 'Unifolio' },
  { value: 'stage', label: 'Stages' }, { value: 'documents', label: 'Documents' },
  { value: 'message', label: 'Messages' },
];
const choices = [{ label: 'Hériter', value: null }, { label: 'Activer', value: true }, { label: 'Désactiver', value: false }];
const load = async () => {
  loading.value = true;
  try { data.value = (await api.get('/api/organisation/administration')).data; }
  catch (e) { error.value = e.response?.data?.detail || 'Chargement impossible.'; }
  finally { loading.value = false; }
};
onMounted(load);
const edit = (entity) => {
  success.value = ''; error.value = '';
  form.value = JSON.parse(JSON.stringify(entity));
  settingsText.value = JSON.stringify(form.value.settings, null, 2);
};
const create = () => {
  selection.value = null;
  edit({ libelle: '', actif: true, pedagogique: true, bundles: {}, settings: {} });
};
const setBundle = (name, value) => {
  if (value === null) delete form.value.bundles[name];
  else form.value.bundles[name] = value;
};
const ouvrirIdentite = () => {
  enregistrerEtablissement(form.value.id);
  window.location.assign('/auth/configuration/etablissement');
};
const save = async () => {
  saving.value = true; error.value = ''; success.value = '';
  try {
    try { form.value.settings = parseOrganisationSettings(settingsText.value); }
    catch { error.value = 'La configuration doit être un objet JSON valide.'; return; }
    if (selection.value === 'instance') await api.put('/api/organisation/instance', form.value);
    else if (form.value.id) await api.put(`/api/organisation/etablissements/${form.value.id}`, form.value);
    else {
      const created = (await api.post('/api/organisation/etablissements', form.value)).data;
      form.value.id = created.id; selection.value = created.id;
    }
    success.value = 'Configuration enregistrée.';
    await load();
  } catch (e) { error.value = e.response?.data?.detail || 'Enregistrement impossible.'; }
  finally { saving.value = false; }
};
</script>

<template>
  <div class="card">
    <div class="card-header">
      <h2 class="text-2xl! mb-0! font-bold">Organisation de l’installation</h2>
      <em>Gérer les établissements et leur configuration</em>
    </div>
    <div class="card-body flex flex-col gap-4">
      <ListSkeleton v-if="loading" />
      <template v-else>
        <Message v-if="error" severity="error" :closable="false">{{ error }}</Message>
        <Message v-if="success" severity="success" :closable="false">{{ success }}</Message>
        <div class="flex flex-wrap items-end gap-3">
          <div class="flex flex-col gap-2">
            <label for="organisation-selection" class="font-medium">Établissement</label>
            <Select input-id="organisation-selection" v-model="selection" :options="data.etablissements" option-label="libelle" option-value="id"
              placeholder="Sélectionner un établissement" :disabled="saving"
              @change="edit(data.etablissements.find(e => e.id === selection))" />
          </div>
          <Button type="button" label="Créer un établissement" icon="pi pi-plus" severity="secondary" outlined :disabled="saving" @click="create" />
          <Button type="button" label="Configuration globale" severity="secondary" outlined :disabled="saving" @click="selection = 'instance'; edit(data.instance)" />
        </div>
        <RouterLink to="/auth/configuration/organisation-personnels" class="text-primary">Gérer les départements, services et personnels</RouterLink>
        <p v-if="!form" class="text-muted-color">Sélectionnez un établissement ou la configuration globale.</p>
        <form v-else class="flex flex-col gap-4" @submit.prevent="save">
          <Fieldset v-if="selection !== 'instance'" legend="Établissement">
            <div class="flex flex-col gap-3">
              <label for="organisation-libelle" class="font-medium">Nom de l’établissement</label>
              <InputText id="organisation-libelle" v-model="form.libelle" required maxlength="255" />
              <label class="flex items-center gap-3"><ToggleSwitch v-model="form.actif" /> Établissement actif</label>
              <label class="flex items-center gap-3"><ToggleSwitch v-model="form.pedagogique" /> Établissement d’enseignement</label>
              <small>Un établissement possédant des données ne peut pas être désactivé.</small>
              <div><Button v-if="form.id" type="button" label="Identité, coordonnées et logo" icon="pi pi-building" severity="secondary" outlined @click="ouvrirIdentite" /></div>
            </div>
          </Fieldset>
          <Fieldset :legend="selection === 'instance' ? 'Applications de l’installation' : 'Applications de l’établissement'">
            <p class="mb-4">Les applications désactivées globalement restent indisponibles dans tous les établissements.</p>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
              <div v-for="module in modules" :key="module.value" class="flex items-center justify-between gap-4">
                <label :for="`bundle-${module.value}`">{{ module.label }}</label>
                <Select :input-id="`bundle-${module.value}`" :model-value="form.bundles[module.value] ?? null" :options="choices"
                  option-label="label" option-value="value" @update:model-value="setBundle(module.value, $event)" />
              </div>
            </div>
          </Fieldset>
          <Fieldset legend="Intégrations de données">
            <div class="flex flex-col gap-4">
              <p>Ces URL sont enregistrées pour la configuration. Aucun import automatique n’est encore raccordé à ces paramètres.</p>
              <Message v-if="!settings" severity="warn" :closable="false">Corrigez la configuration JSON avant de modifier les URL.</Message>
              <div v-for="integration in [{ key: 'edt', label: 'Emploi du temps' }, { key: 'maquette', label: 'Maquette pédagogique' }]" :key="integration.key" class="flex flex-col gap-2">
                <label :for="`integration-${integration.key}`" class="font-medium">{{ integration.label }} — URL de l’API</label>
                <div class="flex flex-wrap gap-2">
                  <InputText :id="`integration-${integration.key}`" class="flex-1" type="url" :disabled="!settings" :model-value="settings?.integrations?.[integration.key]?.apiUrl ?? ''" @update:model-value="modifierUrl(integration.key, $event)" />
                  <Button v-if="selection !== 'instance'" type="button" label="Hériter" severity="secondary" outlined :disabled="!settings" @click="modifierUrl(integration.key, undefined)" />
                  <Button type="button" label="Structure des données" icon="pi pi-info-circle" severity="secondary" outlined @click="schema = integration.key" />
                </div>
                <small v-if="selection !== 'instance' && !Object.hasOwn(settings?.integrations?.[integration.key] || {}, 'apiUrl')">Valeur héritée de la configuration globale : {{ data.instance.settings?.integrations?.[integration.key]?.apiUrl || 'non renseignée' }}</small>
              </div>
            </div>
          </Fieldset>
          <Fieldset legend="Paramètres avancés">
            <div class="flex flex-col gap-3">
              <p>Les clés absentes héritent de la configuration globale ; les valeurs explicites, y compris null, false et les listes vides, la remplacent.</p>
              <p>Sections disponibles : integrations (edusign, orebut), emails et stage. Les valeurs sont contrôlées à l’enregistrement.</p>
              <label for="settings-organisation" class="font-medium">Configuration JSON</label>
              <Textarea id="settings-organisation" v-model="settingsText" rows="12" spellcheck="false" />
            </div>
          </Fieldset>
          <div><Button type="submit" label="Enregistrer" icon="pi pi-save" :loading="saving" :disabled="saving" /></div>
        </form>
      </template>
    </div>
    <Dialog :visible="!!schema" modal header="Structure des données" :style="{ width: '48rem', maxWidth: '95vw' }" @update:visible="schema = null">
      <div v-if="schema === 'edt'" class="flex flex-col gap-3">
        <p>Le modèle interne d’un événement comprend notamment :</p>
        <ul class="list-disc pl-6">
          <li><code>typeEvenement</code> : cours, personnel ou autre ; <code>type</code> : type de cours.</li>
          <li><code>jour</code>, <code>debut</code>, <code>fin</code> et <code>semaineFormation</code>.</li>
          <li><code>salle</code>, codes et libellés du personnel, du module et du groupe.</li>
          <li>Relations vers l’année universitaire, le semestre, l’enseignement, le groupe et le personnel.</li>
        </ul>
        <p>Le format de réponse d’une API tierce et la correspondance avec ces champs restent à définir ; aucun import générique n’est disponible.</p>
      </div>
      <div v-else-if="schema === 'maquette'" class="flex flex-col gap-3">
        <p>Une maquette interne est liée à un diplôme et une année universitaire et contient des années, semestres, unités d’enseignement et enseignements.</p>
        <p>La synchronisation OReOF existante lit un JSON avec <code>semestres</code>, chacun contenant <code>ordre</code> et <code>ues</code>. Les UE utilisent <code>libelleOrdre</code>, <code>ordre</code>, <code>ects</code>, <code>libelle</code> et <code>ec</code> ; les éléments <code>ec</code> contiennent notamment <code>nature_ec</code>, <code>sigle</code>, <code>libelle</code>, <code>description</code>, <code>objectifs</code>, <code>ects</code> et les volumes présentiels CM, TD et TP.</p>
        <p>Ces champs décrivent la synchronisation existante, pas un contrat générique d’import. L’URL ci-dessus n’est pas encore utilisée par OReOF.</p>
      </div>
    </Dialog>
  </div>
</template>
