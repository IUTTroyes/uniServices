<script setup>
import { computed, onMounted, ref } from 'vue';
import ErrorState from '../ErrorState.vue';
import SimpleSkeleton from '../../loader/SimpleSkeleton.vue';
import { getInformationsLegalesService } from '../../../requests/informationsLegalesService.js';
import { STATUTS_ACCESSIBILITE } from '../../../utils/pagesLegales.js';

const props = defineProps({
  page: { type: String, required: true },
});

const infos = ref(null);
const isLoading = ref(true);
const hasError = ref(false);

const etablissement = computed(() => infos.value?.etablissement);
const adresse = computed(() => {
  const a = etablissement.value?.adresse;
  if (!a) return '';
  return [a.adresse, a.complement1, a.complement2, [a.codePostal, a.ville].filter(Boolean).join(' ')].filter(Boolean).join(', ');
});
const statut = computed(() => STATUTS_ACCESSIBILITE.find(s => s.value === infos.value?.accessibilite_statut)?.label);
const texte = computed(() => ({
  mentions: infos.value?.mentions_legales,
  donnees: infos.value?.donnees_personnelles,
  accessibilite: infos.value?.accessibilite,
})[props.page]);

onMounted(async () => {
  try {
    infos.value = await getInformationsLegalesService();
  } catch (error) {
    hasError.value = true;
    console.error('Erreur lors du chargement de la page légale :', error);
  } finally {
    isLoading.value = false;
  }
});
</script>

<template>
  <div class="flex flex-col gap-6">
    <SimpleSkeleton v-if="isLoading" />
    <ErrorState v-else-if="hasError" />
    <template v-else>
      <section v-if="page === 'mentions' && etablissement" class="flex flex-col gap-1">
        <h2 class="text-lg! font-bold m-0!">Éditeur du service</h2>
        <p>{{ etablissement.libelle }}<template v-if="etablissement.universite"> - {{ etablissement.universite }}</template></p>
        <p v-if="adresse">{{ adresse }}</p>
        <p v-if="etablissement.telephone">Téléphone : {{ etablissement.telephone }}</p>
        <p v-if="etablissement.site_web">Site web : {{ etablissement.site_web }}</p>
        <p v-if="etablissement.directeur">Direction de la publication : {{ etablissement.directeur }}</p>
      </section>

      <template v-if="page === 'donnees'">
        <section class="flex flex-col gap-2">
          <h2 class="text-lg! font-bold m-0!">Responsable du traitement</h2>
          <p v-if="etablissement">{{ etablissement.universite || etablissement.libelle }}</p>
          <p v-if="infos.contact_rgpd">Contact pour vos données : <a :href="`mailto:${infos.contact_rgpd}`" class="underline">{{ infos.contact_rgpd }}</a></p>
        </section>
        <section class="flex flex-col gap-2">
          <h2 class="text-lg! font-bold m-0!">Vos droits</h2>
          <p>Vous pouvez demander l'accès à vos données, leur rectification, leur effacement ou la limitation de leur traitement, et vous opposer à celui-ci, dans les conditions prévues par le RGPD. Vous pouvez aussi saisir la CNIL.</p>
        </section>
        <section class="flex flex-col gap-2">
          <h2 class="text-lg! font-bold m-0!">Cookies</h2>
          <p>La connexion utilise des cookies nécessaires au fonctionnement du service.</p>
        </section>
      </template>

      <section v-if="page === 'accessibilite'" class="flex flex-col gap-2">
        <p class="font-bold">Accessibilité : {{ statut }}</p>
        <p v-if="infos.contact_support">Pour signaler une difficulté d'accès : <a :href="`mailto:${infos.contact_support}`" class="underline">{{ infos.contact_support }}</a></p>
      </section>

      <p v-if="texte" class="whitespace-pre-line">{{ texte }}</p>
      <p v-else class="text-muted-color">Les informations complémentaires de cette page n'ont pas encore été renseignées.</p>
    </template>
  </div>
</template>
