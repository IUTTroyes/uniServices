<script setup>
import { computed, onMounted, ref } from 'vue';
import Button from 'primevue/button';
import InputText from 'primevue/inputtext';
import Tag from 'primevue/tag';
import { ButtonDelete, Card, EmptyState, ErrorState, HeaderComponent, ListSkeleton, ValidatedInput, validationRules } from '@components';
import { formatDateFr } from '@helpers/date';
import { showSuccess, showWarn } from '@helpers/toast';
import { createJetonMcpService, deleteJetonMcpService, getEtatMcpService, getJetonsMcpService } from '@/service/jetonMcpService.js';

const DUREES = [
  { label: '7 jours', value: 7 },
  { label: '30 jours', value: 30 },
  { label: '90 jours', value: 90 },
];

const etat = ref(null);
const jetons = ref([]);
const isLoading = ref(true);
const hasError = ref(false);
// Échec limité à la liste : un jeton qui vient d'être créé reste affiché.
const listeEnErreur = ref(false);
const enregistrement = ref(false);
const formulaire = ref({ libelle: '', dureeJours: 30 });
const erreurs = ref({});
// Affiché une seule fois, à la place du formulaire : le serveur n'en garde que l'empreinte.
const nouveau = ref(null);

const peutCreer = computed(() => !enregistrement.value && formulaire.value.libelle.trim() !== '' && Object.values(erreurs.value).every((e) => !e));
const expire = (jeton) => new Date(jeton.expireLe) <= new Date();
const date = (iso) => formatDateFr(iso, 'moyenneHeure', '');

const handleValidation = (champ, resultat) => {
  erreurs.value = { ...erreurs.value, [champ]: resultat.isValid ? null : resultat.errorMessage };
};

const charger = async () => {
  isLoading.value = true;
  hasError.value = false;
  try {
    [etat.value, jetons.value] = await Promise.all([getEtatMcpService(), getJetonsMcpService()]);
  } catch {
    hasError.value = true;
  } finally {
    isLoading.value = false;
  }
};

const rafraichir = async () => {
  try {
    jetons.value = await getJetonsMcpService();
    listeEnErreur.value = false;
  } catch {
    listeEnErreur.value = true;
  }
};

const creer = async () => {
  if (!peutCreer.value) return;
  enregistrement.value = true;
  try {
    nouveau.value = await createJetonMcpService({ ...formulaire.value });
    formulaire.value = { libelle: '', dureeJours: 30 };
    await rafraichir();
  } catch {
    // Le toast du service explique le refus ; la saisie reste en place.
  } finally {
    enregistrement.value = false;
  }
};

const revoquer = async (jeton) => {
  try {
    await deleteJetonMcpService(jeton.id);
  } catch {
    return;
  }
  if (nouveau.value?.id === jeton.id) nouveau.value = null;
  await rafraichir();
};

const copier = async (texte) => {
  try {
    await navigator.clipboard.writeText(texte);
    showSuccess(undefined, 'Copié', 2000);
  } catch {
    showWarn('Sélectionnez le texte et copiez-le manuellement.', 'Copie impossible', 4000);
  }
};

onMounted(charger);
</script>

<template>
  <HeaderComponent icon="pi pi-link" color="indigo" titre="Accès MCP" description="Interroger uniServices depuis votre assistant IA" back-url="/auth/profil" />

  <ListSkeleton v-if="isLoading" />
  <ErrorState v-else-if="hasError" message="Impossible de charger vos accès MCP." />
  <div v-else class="space-y-6">
    <EmptyState v-if="!etat?.actif" title="Serveur MCP non activé" description="Cette installation n’accepte pas de connexion MCP." icon="pi pi-link" compact />

    <template v-else>
      <Card title="Connecter un client" subtitle="Votre client doit accepter un serveur HTTP avec un en-tête d’autorisation." icon="pi pi-link" color="indigo">
        <div class="flex flex-col gap-3">
          <div class="flex flex-col gap-1">
            <label for="mcp-adresse" class="text-sm font-medium">Adresse du serveur</label>
            <div class="flex flex-col sm:flex-row gap-2">
              <InputText id="mcp-adresse" :model-value="etat.adresse" readonly class="flex-1 font-mono" @focus="$event.target.select()" />
              <Button label="Copier l’adresse" icon="pi pi-copy" severity="secondary" outlined @click="copier(etat.adresse)" />
            </div>
          </div>
          <p class="m-0 text-sm">En-tête à ajouter : <code>Authorization: Bearer &lt;votre jeton&gt;</code></p>
          <p class="m-0 text-sm text-muted-color">
            Un jeton permet de lire, avec vos droits, des totaux du prévisionnel et des stages, sans nom de personne.
            Ces données sont transmises au modèle de votre client. Ne partagez pas votre jeton.
          </p>
        </div>
      </Card>

      <Card v-if="nouveau" title="Votre nouveau jeton" subtitle="Copiez-le maintenant : il ne sera plus affiché." icon="pi pi-key" color="green" data-test="nouveau">
        <div class="flex flex-col gap-4">
          <div class="flex flex-col gap-1">
            <label for="mcp-jeton" class="text-sm font-medium">Jeton « {{ nouveau.libelle }} »</label>
            <div class="flex flex-col sm:flex-row gap-2">
              <InputText id="mcp-jeton" :model-value="nouveau.jeton" readonly class="flex-1 font-mono" @focus="$event.target.select()" />
              <Button label="Copier le jeton" icon="pi pi-copy" @click="copier(nouveau.jeton)" />
            </div>
          </div>
          <Button label="J’ai copié le jeton" severity="secondary" outlined class="self-start" @click="nouveau = null" />
        </div>
      </Card>
      <Card v-else title="Créer un jeton" icon="pi pi-plus" color="violet">
        <form class="flex flex-col md:flex-row md:items-start gap-4" @submit.prevent="creer">
          <ValidatedInput v-model="formulaire.libelle" name="libelle" label="Nom du jeton" type="text" placeholder="Ex. : VS Code, poste du bureau" :rules="[validationRules.required, validationRules.maxLength(80)]" class="flex-1" @validation="(r) => handleValidation('libelle', r)" />
          <ValidatedInput v-model="formulaire.dureeJours" name="dureeJours" label="Durée" type="select" :options="DUREES" :rules="[validationRules.required]" class="md:w-48" @validation="(r) => handleValidation('dureeJours', r)" />
          <Button type="submit" label="Créer" icon="pi pi-check" class="md:mt-7" :disabled="!peutCreer" :loading="enregistrement" />
        </form>
      </Card>
    </template>

    <Card v-if="etat?.actif || jetons.length || listeEnErreur" title="Vos jetons" icon="pi pi-list" color="blue">
      <div v-if="listeEnErreur" role="alert" class="flex flex-wrap items-center gap-3">
        <p class="m-0">La liste n’a pas pu être actualisée.</p>
        <Button label="Réessayer" icon="pi pi-refresh" severity="secondary" outlined size="small" @click="rafraichir" />
      </div>
      <EmptyState v-else-if="jetons.length === 0" title="Aucun jeton" description="Créez un jeton pour connecter un client." icon="pi pi-key" color="gray" compact />
      <ul v-else class="space-y-3 list-none p-0 m-0">
        <li v-for="jeton in jetons" :key="jeton.id" class="rounded-lg border border-surface p-3 flex items-center justify-between gap-3" data-test="jeton">
          <div class="min-w-0">
            <p class="m-0 font-semibold flex flex-wrap items-center gap-2 break-words">
              {{ jeton.libelle }}
              <Tag v-if="expire(jeton)" value="Expiré" severity="secondary" />
            </p>
            <p class="m-0 text-sm text-muted-color">
              {{ expire(jeton) ? 'A expiré' : 'Expire' }} le {{ date(jeton.expireLe) }} ·
              {{ jeton.utiliseLe ? `dernière utilisation : ${date(jeton.utiliseLe)}` : 'jamais utilisé' }}
            </p>
          </div>
          <ButtonDelete :tooltip="`Révoquer « ${jeton.libelle} »`" message="Le client qui utilise ce jeton perdra l’accès immédiatement. Révoquer ce jeton ?" @confirm-delete="revoquer(jeton)" />
        </li>
      </ul>
    </Card>
  </div>
</template>
