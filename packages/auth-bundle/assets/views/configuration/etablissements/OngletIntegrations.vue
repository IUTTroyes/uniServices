<script setup>
import { computed, ref, watch } from 'vue';
import Button from 'primevue/button';
import Message from 'primevue/message';
import Tag from 'primevue/tag';
import { ValidatedInput, validationRules } from '@components';
import { cloner, integrationField, setIntegrationValue } from '../organisationSettings';
import { hasPermission } from '@utils/permissions';

/**
 * Intégrations décrites par le serveur (IntegrationCatalog). Les secrets ne sont jamais renvoyés :
 * le masque signifie « clé définie » et la conserve à l'enregistrement. `etablissement` null : configuration commune.
 */
const props = defineProps({
  organisation: { type: Object, required: true },
  etablissement: { type: Object, default: null },
  enregistrement: { type: Boolean, default: false },
});
const emit = defineEmits(['enregistrer']);

const settings = ref({});
const nouveauxSecrets = ref({});
const invalides = ref({});
watch(() => props.etablissement ?? props.organisation.instance, (source) => {
  settings.value = cloner(source?.settings);
  nouveauxSecrets.value = {};
  invalides.value = {};
}, { immediate: true });

const commun = () => (props.etablissement ? props.organisation.instance?.settings : {});
const champ = (integration, nom, definition) => integrationField(settings.value, commun(), integration, nom, definition.defaut);
const definir = (integration, nom, valeur) => { settings.value = setIntegrationValue(settings.value, integration, nom, valeur); };
const secretDefini = (valeur) => valeur === props.organisation.masqueSecret;
const saisirSecret = (integration, nom, valeur) => {
  nouveauxSecrets.value[`${integration}.${nom}`] = valeur;
  if (valeur !== '') { definir(integration, nom, valeur); return; }
  // Saisie effacée : retour à la valeur enregistrée (masque, null ou héritage).
  const origine = (props.etablissement ?? props.organisation.instance)?.settings?.integrations?.[integration] ?? {};
  definir(integration, nom, Object.hasOwn(origine, nom) ? origine[nom] : undefined);
};
// URL et clés : réservées au super administrateur (lecture seule pour l'administrateur d'établissement, refus du serveur sinon).
const superAdmin = hasPermission('isSuperAdmin');
const verrouille = (def) => !superAdmin && (props.organisation.typesSensibles ?? ['url', 'secret']).includes(def.type);
const options = (valeurs) => (valeurs ?? []).map(valeur => ({ label: valeur, value: valeur }));
const valider = (integration, nom, resultat) => { invalides.value[`${integration}.${nom}`] = !resultat.isValid; };
const formValide = computed(() => !Object.values(invalides.value).some(Boolean));
const enregistrer = () => { if (formValide.value) emit('enregistrer', { settings: settings.value }); };
</script>

<template>
  <div class="flex flex-col gap-4">
    <div class="card">
      <div class="card-header">
        <div>
          <p class="top-card-header">Configuration des intégrations</p>
          <div class="flex flex-col items-start">
            <p class="uppercase text-xs font-bold mb-0! text-muted-color">{{ etablissement?.libelle ?? 'Configuration commune' }}</p>
            <h2 class="mt-0!">Intégrations</h2>
          </div>
        </div>
      </div>
      <div class="card-body flex flex-col gap-4">
        <Message v-if="!superAdmin" severity="info" :closable="false" icon="pi pi-lock">
          Vous pouvez activer les intégrations et régler leurs options ; les URL et les clés API sont gérées par le super administrateur.
        </Message>
        <Message v-if="superAdmin && !organisation.chiffrementDisponible" severity="warn" :closable="false" icon="pi pi-exclamation-triangle" data-test="chiffrement-indisponible">
          <div class="flex flex-col gap-2">
            <strong>Saisie des clés API désactivée</strong>
            <p class="m-0">
              Les clés API sont chiffrées avant d’être enregistrées et ne sont jamais renvoyées au navigateur.
              La clé de chiffrement <code>APP_SETTINGS_KEY</code> n’est pas configurée sur le serveur : sans elle, aucune nouvelle clé ne peut être enregistrée.
              Les autres paramètres restent modifiables.
            </p>
            <ol class="list-decimal pl-5 m-0 space-y-1">
              <li>Générer une clé : <code>php -r 'echo base64_encode(random_bytes(32)), PHP_EOL;'</code></li>
              <li>L’ajouter dans <code>back/.env.local</code> (fichier non versionné) : <code>APP_SETTINGS_KEY=valeur générée</code>. En production : secrets Symfony ou variables d’environnement du serveur.</li>
              <li>Vider le cache : <code>php bin/console cache:clear</code>, puis recharger cette page.</li>
              <li>Chiffrer les clés déjà enregistrées en clair : <code>php bin/console app:configuration:chiffrer-secrets</code> (option <code>--dry-run</code> pour compter sans modifier).</li>
            </ol>
            <p class="m-0">Conservez cette clé : si elle change, les clés API déjà chiffrées deviennent illisibles et doivent être ressaisies.</p>
          </div>
        </Message>
        <p v-if="etablissement" class="m-0">Chaque valeur hérite de la configuration commune tant qu’elle n’est pas définie pour l’établissement.</p>
        <section v-for="(definition, cle) in organisation.integrations" :key="cle" class="flex flex-col gap-4 border-t border-surface-200 dark:border-surface-700 pt-4">
          <div>
            <h3 class="m-0!">{{ definition.libelle }}</h3>
            <p v-if="definition.description" class="mb-0 text-muted-color">{{ definition.description }}</p>
          </div>
          <div v-for="(def, nom) in definition.champs" :key="nom" class="flex flex-col gap-2">
            <div class="flex flex-wrap items-center gap-2">
              <label :for="`integration-${cle}-${nom}`" class="font-medium">{{ def.libelle }}</label>
              <Tag v-if="verrouille(def)" value="Super administrateur" severity="secondary" icon="pi pi-lock" />
              <template v-if="etablissement">
                <Tag v-if="champ(cle, nom, def).herite" value="Valeur commune" severity="secondary" />
                <template v-else>
                  <Tag value="Propre à l’établissement" severity="info" />
                  <Button v-if="!verrouille(def)" label="Revenir à la valeur commune" size="small" text @click="definir(cle, nom, undefined)" />
                </template>
              </template>
            </div>
            <ValidatedInput v-if="def.type === 'booleen'" type="toggle" :name="`integration-${cle}-${nom}`" :model-value="!!champ(cle, nom, def).valeur"
              @update:model-value="definir(cle, nom, $event)" />
            <ValidatedInput v-else-if="def.type === 'choix_multiples'" type="multiselect" display="chip" :name="`integration-${cle}-${nom}`"
              :model-value="champ(cle, nom, def).valeur ?? []" :options="options(def.options)" @update:model-value="definir(cle, nom, $event)" />
            <ValidatedInput v-else-if="def.type === 'url'" :name="`integration-${cle}-${nom}`" :rules="[validationRules.urlOuLocal]"
              :model-value="champ(cle, nom, def).valeur ?? ''" placeholder="https://" :disabled="verrouille(def)"
              @update:model-value="definir(cle, nom, $event)" @validation="r => valider(cle, nom, r)" />
            <template v-else-if="def.type === 'secret'">
              <div class="flex flex-wrap items-center gap-2">
                <Tag v-if="secretDefini(champ(cle, nom, def).valeur) && !nouveauxSecrets[`${cle}.${nom}`]" :value="champ(cle, nom, def).herite ? 'Clé commune définie' : 'Clé définie'" severity="success" />
                <Tag v-else-if="!champ(cle, nom, def).valeur" value="Aucune clé" severity="secondary" />
                <ValidatedInput v-if="!verrouille(def)" type="password" :name="`integration-${cle}-${nom}`" :model-value="nouveauxSecrets[`${cle}.${nom}`] ?? ''"
                  placeholder="Saisir une nouvelle clé" :disabled="!organisation.chiffrementDisponible" :input-attrs="{ autocomplete: 'new-password' }"
                  input-class="" compact @update:model-value="saisirSecret(cle, nom, $event)" />
                <Button v-if="!verrouille(def) && champ(cle, nom, def).valeur && !champ(cle, nom, def).herite" label="Effacer la clé" size="small" severity="danger" text
                  @click="nouveauxSecrets[`${cle}.${nom}`] = ''; definir(cle, nom, null)" />
              </div>
              <small>La clé n’est jamais affichée. Elle est chiffrée avant d’être enregistrée.</small>
            </template>
          </div>
        </section>
        <div><Button label="Enregistrer les intégrations" icon="pi pi-save" :loading="enregistrement" :disabled="!formValide" @click="enregistrer" /></div>
      </div>
    </div>
  </div>
</template>
