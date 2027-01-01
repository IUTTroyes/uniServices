<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import Button from 'primevue/button';
import Message from 'primevue/message';
import Stepper from 'primevue/stepper';
import StepList from 'primevue/steplist';
import Step from 'primevue/step';
import StepPanels from 'primevue/steppanels';
import StepPanel from 'primevue/steppanel';
import Tag from 'primevue/tag';
import { ValidatedInput, validationRules, SimpleSkeleton, ErrorState } from '@components';
import { tools, normalizeAppSlug } from '@config/uniServices.js';
import { getEtatInstallationService, verifierJetonInstallationService, installerService } from '@/service/installationService';
import {
  ETAPES, etatInitial, erreursEtape, construirePayload, adapterStructures, motifRefusJeton, regleMotDePasse, regleLogin,
} from './installation';

const router = useRouter();

const isLoading = ref(true);
const hasError = ref(false);
const jetonConfigure = ref(false);
/** Valeur du Stepper (numéro affiché dans la pastille) ; `cle` désigne l'étape dans la logique. */
const etape = ref('1');
const cle = computed(() => ETAPES[Number(etape.value) - 1].cle);
const jeton = ref('');
const verificationJeton = ref(false);
const refusJeton = ref('');
const modules = ref([]);
const etat = reactive(etatInitial());
const envoi = ref(false);
const installe = ref(false);

const typesEtablissement = [
  { label: 'Pédagogique (IUT, UFR, école… : départements et formations)', value: true },
  { label: 'Administratif (services centraux, sans département)', value: false },
];
const typesStructure = computed(() => [
  { label: 'Service', value: 'service' },
  ...(etat.etablissement.pedagogique ? [{ label: 'Département', value: 'departement' }] : []),
]);

/** Libellé, description et icône d'une application, lus dans le catalogue généré à partir des bundles. */
const applications = computed(() => modules.value.map((m) => {
  const outil = tools.find((t) => t.urlSlug === normalizeAppSlug(m.cle));
  return { ...m, nom: outil?.name ?? m.libelle, description: outil?.description ?? '', icone: outil?.icon ?? 'pi pi-box' };
}));

const erreurs = computed(() => erreursEtape(cle.value, etat));
const suivant = () => { if (erreurs.value.length === 0) etape.value = String(Number(etape.value) + 1); };
const precedent = () => { etape.value = String(Number(etape.value) - 1); };

// Un établissement devenu administratif ne garde pas de département.
watch(() => etat.etablissement.pedagogique, (pedagogique) => { etat.structures = adapterStructures(etat.structures, pedagogique); });

const ajouterStructure = (type) => { etat.structures.push({ type, libelle: '' }); };
const retirerStructure = (index) => { etat.structures.splice(index, 1); };

const charger = async () => {
  isLoading.value = true;
  hasError.value = false;
  try {
    const reponse = await getEtatInstallationService();
    if (!reponse?.disponible) {
      await router.replace('/auth/login');
      return;
    }
    jetonConfigure.value = !!reponse.jetonConfigure;
  } catch (e) {
    hasError.value = true;
  } finally {
    isLoading.value = false;
  }
};

const verifierJeton = async () => {
  if (!jeton.value.trim()) return;
  verificationJeton.value = true;
  refusJeton.value = '';
  try {
    const contexte = await verifierJetonInstallationService(jeton.value.trim());
    modules.value = contexte?.modules ?? [];
    Object.assign(etat, etatInitial(contexte?.prerempli));
    etat.modules = Object.fromEntries(modules.value.map((m) => [m.cle, true]));
    etape.value = '2';
  } catch (error) {
    refusJeton.value = motifRefusJeton(error);
  } finally {
    verificationJeton.value = false;
  }
};

const installer = async () => {
  envoi.value = true;
  try {
    await installerService(construirePayload(etat, jeton.value.trim()));
    installe.value = true;
  } catch (e) {
    // Le message (liste des erreurs renvoyées par le serveur) est affiché par apiCall.
  } finally {
    envoi.value = false;
  }
};

const structuresSaisies = computed(() => etat.structures.filter((s) => s.libelle.trim()));
const modulesOuverts = computed(() => applications.value.filter((a) => etat.modules[a.cle] !== false));

onMounted(charger);
</script>

<template>
  <main class="w-full min-h-screen flex justify-center items-start py-6 sm:py-10 p-4 bg-surface-50 dark:bg-surface-950">
    <div class="w-full max-w-6xl flex flex-col gap-4">
      <div class="card">
        <div class="card-header">
          <div>
            <p class="top-card-header">Première installation</p>
            <div class="flex flex-col items-start">
              <p class="uppercase text-xs font-bold mb-0! text-muted-color">UniServices</p>
              <h2 class="mt-0!">Assistant d’installation</h2>
            </div>
          </div>
        </div>
        <div class="card-body">
          <SimpleSkeleton v-if="isLoading" />
          <div v-else-if="hasError" class="flex flex-col items-center gap-2">
            <ErrorState message="Impossible de vérifier l’état de l’installation : le serveur et la base de données sont-ils joignables ?" :show-navigation="false" />
            <Button label="Réessayer" icon="pi pi-refresh" severity="secondary" @click="charger" />
          </div>

          <div v-else-if="installe" class="flex flex-col items-center gap-4 py-6 text-center">
            <i class="pi pi-check-circle text-5xl text-green-500" aria-hidden="true"></i>
            <h2 class="m-0">UniServices est installé</h2>
            <p class="m-0 max-w-xl">Connectez-vous avec le login <strong>{{ etat.administrateur.username }}</strong>.
              Vous pourrez ensuite compléter la fiche de l’établissement, inviter les personnels et leur attribuer des droits depuis <em>Configuration</em>.
              L’assistant est désormais fermé ; le jeton INSTALL_TOKEN peut être retiré de la configuration du serveur.</p>
            <Button label="Se connecter" icon="pi pi-sign-in" @click="router.replace('/auth/login')" />
          </div>

          <Message v-else-if="!jetonConfigure" severity="warn" :closable="false">
            L’assistant d’installation exige un jeton. Définissez <code>INSTALL_TOKEN</code> (16 caractères au moins, par exemple
            <code>openssl rand -hex 24</code>) dans <code>back/.env.local</code> ou l’environnement du serveur, puis rechargez cette page.
          </Message>

          <Stepper v-else v-model:value="etape" linear>
            <StepList>
              <Step v-for="(e, i) in ETAPES" :key="e.cle" :value="String(i + 1)">{{ e.label }}</Step>
            </StepList>
            <StepPanels>
              <!-- 1. Bienvenue et jeton -->
              <StepPanel value="1">
                <div class="flex flex-col gap-4">
                  <p class="m-0">UniServices réunit plusieurs <strong>applications</strong> (intranet pédagogique, stages, questionnaires, finances, parc automobile…) autour d’un socle commun : comptes, établissements, services, départements et droits d’accès.</p>
                  <p class="m-0">Cet assistant crée l’<strong>établissement principal</strong>, ses premiers <strong>services et départements</strong>, l’<strong>année universitaire</strong> en cours, choisit les <strong>applications disponibles</strong> et crée le compte <strong>super-administrateur</strong>. Rien n’est enregistré avant la dernière étape.</p>
                  <form class="flex flex-col gap-2 max-w-xl" @submit.prevent="verifierJeton">
                    <ValidatedInput v-model="jeton" name="jeton" label="Jeton d’installation" type="password" :feedback="false"
                                    help-text="Valeur de INSTALL_TOKEN dans la configuration du serveur." :rules="validationRules.required" />
                    <Message v-if="refusJeton" severity="error" :closable="false">{{ refusJeton }}</Message>
                    <div class="flex justify-end">
                      <Button type="submit" label="Commencer" icon="pi pi-arrow-right" icon-pos="right" :loading="verificationJeton" :disabled="!jeton.trim()" />
                    </div>
                  </form>
                </div>
              </StepPanel>

              <!-- 2. Établissement -->
              <StepPanel value="2">
                <div class="flex flex-col gap-2">
                  <p class="mt-0">L’établissement est l’entité qui porte les services, les départements et les personnels (un IUT, une UFR, une direction…). D’autres établissements pourront être ajoutés ensuite.</p>
                  <ValidatedInput v-model="etat.etablissement.libelle" name="etablissement-libelle" label="Nom de l’établissement" :rules="[validationRules.required, validationRules.maxLength(255)]" />
                  <ValidatedInput v-model="etat.etablissement.pedagogique" name="etablissement-type" label="Type d’établissement" type="radio" :options="typesEtablissement" />
                  <ValidatedInput v-model="etat.etablissement.universite" name="etablissement-universite" label="Université de rattachement" :rules="[validationRules.maxLength(255)]" />
                  <div class="grid grid-cols-1 sm:grid-cols-3 gap-x-4">
                    <ValidatedInput v-model="etat.etablissement.adresse" name="etablissement-adresse" label="Adresse" class="sm:col-span-3" />
                    <ValidatedInput v-model="etat.etablissement.codePostal" name="etablissement-cp" label="Code postal" :rules="[validationRules.postalCode]" />
                    <ValidatedInput v-model="etat.etablissement.ville" name="etablissement-ville" label="Ville" class="sm:col-span-2" />
                    <ValidatedInput v-model="etat.etablissement.telephone" name="etablissement-telephone" label="Téléphone" :rules="[validationRules.maxLength(20)]" />
                    <ValidatedInput v-model="etat.etablissement.siteWeb" name="etablissement-site" label="Site web" :rules="[validationRules.url]" class="sm:col-span-2" />
                  </div>
                </div>
              </StepPanel>

              <!-- 3. Services et départements -->
              <StepPanel value="3">
                <div class="flex flex-col gap-3">
                  <p class="m-0">Un <strong>service</strong> regroupe des personnels autour d’une mission (scolarité, finances, informatique…). Un <strong>département</strong> porte des formations, des étudiants et des enseignants ; seul un établissement pédagogique en possède.</p>
                  <p class="m-0 text-muted-color text-sm">Le super-administrateur sera rattaché au premier département saisi. Direction, membres et réglages se complètent ensuite dans la fiche de l’établissement.</p>
                  <div v-for="(structure, index) in etat.structures" :key="index" class="flex flex-col sm:flex-row sm:items-start gap-2">
                    <ValidatedInput v-model="structure.type" :name="`structure-type-${index}`" label="Type" type="select" :options="typesStructure" class="sm:w-48" compact />
                    <ValidatedInput v-model="structure.libelle" :name="`structure-libelle-${index}`" label="Libellé"
                                    :rules="[validationRules.maxLength(structure.type === 'service' ? 50 : 255)]" class="flex-1" compact />
                    <Button icon="pi pi-trash" severity="danger" text class="sm:mt-6" :aria-label="`Retirer la ligne ${index + 1}`" @click="retirerStructure(index)" />
                  </div>
                  <div class="flex flex-wrap gap-2">
                    <Button label="Ajouter un service" icon="pi pi-plus" severity="secondary" outlined @click="ajouterStructure('service')" />
                    <Button v-if="etat.etablissement.pedagogique" label="Ajouter un département" icon="pi pi-plus" severity="secondary" outlined @click="ajouterStructure('departement')" />
                  </div>
                </div>
              </StepPanel>

              <!-- 4. Année universitaire -->
              <StepPanel value="4">
                <div class="flex flex-col gap-2 max-w-xl">
                  <p class="mt-0">Les formations, emplois du temps, notes et stages sont rattachés à une année universitaire. Celle-ci devient l’année active ; les suivantes se créent depuis la configuration.</p>
                  <ValidatedInput v-model="etat.annee.annee" name="annee-debut" label="Année de début" type="number" :input-attrs="{ useGrouping: false }" :rules="[validationRules.required, validationRules.minValue(2000), validationRules.maxValue(2100)]" />
                  <ValidatedInput v-model="etat.annee.libelle" name="annee-libelle" label="Libellé" :rules="[validationRules.maxLength(30)]" :placeholder="`${etat.annee.annee}-${Number(etat.annee.annee) + 1}`" />
                  <ValidatedInput v-model="etat.annee.dateDebutSemaineFormation" name="annee-debut-formation" label="Début de la semaine de formation n°1 (facultatif)" type="native-date"
                                  help-text="Un lundi. Sert au calendrier et à la numérotation des semaines." />
                </div>
              </StepPanel>

              <!-- 5. Applications -->
              <StepPanel value="5">
                <div class="flex flex-col gap-4">
                  <div class="flex flex-col gap-2">
                    <p class="m-0">L’accès à une application se règle à trois niveaux :</p>
                    <ol class="m-0 pl-5 flex flex-col gap-1 list-decimal">
                      <li><strong>Installée</strong> : le module est présent dans le code déployé (scripts <code>activate-bundle.php</code> / <code>deactivate-bundle.php</code> du dépôt). Seules les applications installées apparaissent ci-dessous.</li>
                      <li><strong>Disponible</strong> : le choix de cette étape, commun à toute l’instance. Une application désactivée ici l’est pour tous les établissements.</li>
                      <li><strong>Ouverte à un établissement, puis à une personne</strong> : chaque établissement peut fermer une application disponible (fiche établissement, onglet <em>Applications</em>), et chaque personnel n’y accède qu’avec les droits que lui attribue un administrateur.</li>
                    </ol>
                    <p class="m-0 text-muted-color text-sm">Sans choix explicite, un établissement administratif n’a pas accès aux applications pédagogiques. Tout se modifie ensuite dans <em>Configuration</em>.</p>
                  </div>
                  <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <div v-for="app in applications" :key="app.cle" class="border border-surface-200 dark:border-surface-700 rounded-lg p-3 flex gap-3 items-start">
                      <i :class="[app.icone, 'text-xl mt-1']" aria-hidden="true"></i>
                      <div class="flex-1 flex flex-col gap-1">
                        <div class="flex items-center gap-2 flex-wrap">
                          <span class="font-semibold">{{ app.nom }}</span>
                          <Tag v-if="app.pedagogique" value="Pédagogique" severity="info" />
                        </div>
                        <span v-if="app.description" class="text-sm text-muted-color">{{ app.description }}</span>
                      </div>
                      <ValidatedInput v-model="etat.modules[app.cle]" :name="`module-${app.cle}`" type="toggle" :input-attrs="{ 'aria-label': `Rendre ${app.nom} disponible` }" compact />
                    </div>
                  </div>
                </div>
              </StepPanel>

              <!-- 6. Super-administrateur -->
              <StepPanel value="6">
                <div class="flex flex-col gap-2 max-w-2xl">
                  <p class="mt-0">Ce compte a tous les droits sur l’instance : il crée les autres établissements, attribue les habilitations et règle les applications. Choisissez un mot de passe robuste.</p>
                  <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-4">
                    <ValidatedInput v-model="etat.administrateur.prenom" name="admin-prenom" label="Prénom" :rules="[validationRules.required, validationRules.maxLength(75)]" />
                    <ValidatedInput v-model="etat.administrateur.nom" name="admin-nom" label="Nom" :rules="[validationRules.required, validationRules.maxLength(75)]" />
                    <ValidatedInput v-model="etat.administrateur.mail" name="admin-mail" label="E-mail" type="email" :rules="[validationRules.required, validationRules.email]" />
                    <ValidatedInput v-model="etat.administrateur.username" name="admin-login" label="Login" :rules="[validationRules.required, regleLogin]" :input-attrs="{ autocomplete: 'username' }" />
                    <ValidatedInput v-model="etat.administrateur.password" name="admin-password" label="Mot de passe" type="password" :feedback="false"
                                    :rules="[validationRules.required, regleMotDePasse]" :input-attrs="{ autocomplete: 'new-password' }" />
                    <ValidatedInput v-model="etat.administrateur.confirmation" name="admin-confirmation" label="Confirmation" type="password" :feedback="false"
                                    :rules="[validationRules.required, validationRules.match(etat.administrateur.password)]" :input-attrs="{ autocomplete: 'new-password' }" />
                  </div>
                </div>
              </StepPanel>

              <!-- 7. Récapitulatif -->
              <StepPanel value="7">
                <div class="flex flex-col gap-3">
                  <dl class="grid grid-cols-1 sm:grid-cols-[14rem_1fr] gap-x-4 gap-y-2 m-0">
                    <dt class="font-semibold">Établissement</dt>
                    <dd class="m-0">{{ etat.etablissement.libelle }} ({{ etat.etablissement.pedagogique ? 'pédagogique' : 'administratif' }})</dd>
                    <dt class="font-semibold">Services et départements</dt>
                    <dd class="m-0">
                      <span v-for="(s, i) in structuresSaisies" :key="i">{{ i ? ', ' : '' }}{{ s.libelle }} ({{ s.type === 'service' ? 'service' : 'département' }})</span>
                    </dd>
                    <dt class="font-semibold">Année universitaire</dt>
                    <dd class="m-0">{{ etat.annee.libelle || `${etat.annee.annee}-${Number(etat.annee.annee) + 1}` }} (active)</dd>
                    <dt class="font-semibold">Applications disponibles</dt>
                    <dd class="m-0">{{ modulesOuverts.map(a => a.nom).join(', ') || 'Aucune' }}</dd>
                    <dt class="font-semibold">Super-administrateur</dt>
                    <dd class="m-0">{{ etat.administrateur.prenom }} {{ etat.administrateur.nom }} ({{ etat.administrateur.username }}, {{ etat.administrateur.mail }})</dd>
                  </dl>
                  <p class="m-0 text-muted-color text-sm">L’installation est enregistrée en une seule fois. Dès que ce compte existe, l’assistant se ferme définitivement.</p>
                </div>
              </StepPanel>
            </StepPanels>

            <div v-if="cle !== 'bienvenue'" class="flex flex-col gap-3 mt-4">
              <Message v-if="erreurs.length" severity="warn" :closable="false">
                <ul class="m-0 pl-4"><li v-for="erreur in erreurs" :key="erreur">{{ erreur }}</li></ul>
              </Message>
              <div class="flex justify-between gap-2">
                <Button label="Précédent" icon="pi pi-arrow-left" severity="secondary" :disabled="envoi || cle === 'etablissement'" @click="precedent" />
                <Button v-if="cle !== 'recapitulatif'" label="Suivant" icon="pi pi-arrow-right" icon-pos="right" :disabled="erreurs.length > 0" @click="suivant" />
                <Button v-else label="Installer" icon="pi pi-check" :loading="envoi" @click="installer" />
              </div>
            </div>
          </Stepper>
        </div>
      </div>
    </div>
  </main>
</template>

<style scoped>
/* Sept étapes sans défilement : sous 1280 px, seul le libellé de l'étape en cours reste affiché à côté des pastilles. */
@media (max-width: 1279px) {
  :deep(.p-step:not(.p-step-active) .p-step-title) { display: none; }
}
@media (max-width: 639px) {
  :deep(.p-step-title) { display: none; }
  :deep(.p-step) { padding-inline: 0; gap: 0.375rem; }
}
</style>
