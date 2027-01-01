<script setup>
/** Consultation d'un enseignement (ressource, SAÉ, matière), ouverte notamment par la recherche globale. */
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { Card, EmptyState, ErrorState, HeaderComponent, Kpi, ListSkeleton } from '@components';
import { getEnseignementService } from '@requests';
import TexteStructure from '@/components/Enseignement/TexteStructure.vue';
import { enseignementCourant } from '@/utils/filArianeEnseignement.js';

const TYPES = {
  ressource: 'Ressource',
  sae: 'SAÉ',
  matiere: 'Matière',
};
const MODALITES_HORAIRES = ['CM', 'TD', 'TP', 'Projet'];

const route = useRoute();
const enseignement = ref(null);
const isLoading = ref(true);
const hasError = ref(false);

const type = computed(() => TYPES[enseignement.value?.type] ?? 'Enseignement');
const titre = computed(() => [enseignement.value?.codeEnseignement, enseignement.value?.libelle].filter(Boolean).join(' · ') || 'Enseignement');

const rubriques = computed(() => [
  ['Description', enseignement.value?.description],
  ['Objectif', enseignement.value?.objectif],
  ['Compétences visées', enseignement.value?.opt?.competences_visees],
  ['Contenu', enseignement.value?.opt?.contenu],
  ['Modalités', enseignement.value?.opt?.modalites],
  ['Prolongements', enseignement.value?.opt?.prolongements],
  ['Livrables', enseignement.value?.livrables],
  ['Prérequis', enseignement.value?.preRequis],
].filter(([, texte]) => texte?.trim()));

const semestres = computed(() => (enseignement.value?.semestresLibelles ?? []).join(', '));

const motsCles = computed(() => (enseignement.value?.motsCles ?? '').split(/[,;]/).map((mot) => mot.trim()).filter(Boolean));

const total = (cle) => MODALITES_HORAIRES.reduce((somme, modalite) => somme + Number(enseignement.value?.heures?.[modalite]?.[cle] ?? 0), 0);
const heures = computed(() => [['PN', 'Programme national'], ['IUT', 'Établissement']].map(([cle, origine]) => ({
  origine,
  ...Object.fromEntries(MODALITES_HORAIRES.map((modalite) => [modalite, Number(enseignement.value?.heures?.[modalite]?.[cle] ?? 0)])),
  total: total(cle),
})));

/** Une compétence par nom, avec sa couleur de référentiel (classes partagées « c1 » à « c6 »). */
const competences = computed(() => [...new Map([
  ...(enseignement.value?.enseignementUes ?? []).map((lien) => lien.ue?.competence),
  ...(enseignement.value?.apprentissageCritique ?? []).map((ac) => ac.niveau?.competence),
].filter((competence) => competence?.nomCourt).map((competence) => [competence.nomCourt, competence])).values()]);

const lies = computed(() => [
  ['Ressource parente', [enseignement.value?.parent]],
  ['Ressources rattachées', enseignement.value?.enfants ?? []],
  ['SAÉ associée', [enseignement.value?.sae]],
].map(([libelle, liste]) => [libelle, liste.filter((element) => element?.id)]).filter(([, liste]) => liste.length));

const charger = async (id) => {
  if (!id) return;
  isLoading.value = true;
  hasError.value = false;
  enseignementCourant.value = '';
  try {
    enseignement.value = await getEnseignementService(id);
    enseignementCourant.value = enseignement.value.codeEnseignement || enseignement.value.libelle;
  } catch {
    hasError.value = true;
  } finally {
    isLoading.value = false;
  }
};

watch(() => route.params.id, charger, { immediate: true });
onBeforeUnmount(() => { enseignementCourant.value = ''; });
</script>

<template>
  <div class="space-y-6">
    <HeaderComponent :titre="titre" :description="['Fiche de l’enseignement', type, semestres].filter(Boolean).join(' · ')" icon="pi pi-book" color="blue" />

    <ListSkeleton v-if="isLoading" />
    <ErrorState v-else-if="hasError" message="Impossible de charger cet enseignement. Il relève peut-être d’une autre année universitaire." />

    <template v-else>
      <div v-if="enseignement.mutualisee || enseignement.bonification || enseignement.suspendu" class="flex flex-wrap gap-2">
        <Tag v-if="enseignement.mutualisee" value="Mutualisée" severity="info" />
        <Tag v-if="enseignement.bonification" value="Bonification" severity="secondary" />
        <Tag v-if="enseignement.suspendu" value="Suspendu" severity="danger" />
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <Kpi :label="enseignement.semestresLibelles?.length > 1 ? 'Semestres' : 'Semestre'" :value="semestres || '—'" icon="pi pi-calendar" color="emerald" />
        <Kpi label="Volume (programme national)" :value="`${total('PN')} h`" icon="pi pi-clock" color="blue" />
        <Kpi label="Notes prévues" :value="enseignement.nbNotes ?? '—'" icon="pi pi-pencil" color="purple" />
        <Kpi label="Code Apogée" :value="enseignement.codeApogee || '—'" icon="pi pi-hashtag" color="gray" />
      </div>

      <div class="grid grid-cols-1 xl:grid-cols-3 gap-6 items-start">
        <div class="xl:col-span-2 space-y-6">
          <Card title="Présentation" icon="pi pi-align-left" color="blue">
            <div v-if="rubriques.length" class="flex flex-col gap-5">
              <section v-for="[libelle, texte] in rubriques" :key="libelle">
                <h2 class="text-base! font-semibold! mt-0! mb-2!">{{ libelle }}</h2>
                <TexteStructure :texte="texte" />
              </section>
            </div>
            <EmptyState v-else compact title="Aucune présentation saisie" icon="pi pi-align-left" />
          </Card>

          <Card title="Volume horaire" subtitle="En heures" icon="pi pi-clock" color="indigo">
            <DataTable :value="heures" size="small">
              <Column field="origine" header="Source" />
              <Column v-for="modalite in MODALITES_HORAIRES" :key="modalite" :field="modalite" :header="modalite" />
              <Column field="total" header="Total" class="font-semibold" />
            </DataTable>
          </Card>
        </div>

        <div class="space-y-6">
          <Card title="Compétences" icon="pi pi-sitemap" color="emerald">
            <div v-if="competences.length || enseignement.apprentissageCritique?.length" class="flex flex-col gap-4">
              <div v-if="competences.length" class="flex flex-wrap gap-2">
                <Tag v-for="competence in competences" :key="competence.nomCourt" :value="competence.nomCourt" :class="competence.couleur" class="font-bold" />
              </div>
              <ul v-if="enseignement.apprentissageCritique?.length" class="list-none p-0! m-0! flex flex-col gap-3 text-sm">
                <li v-for="ac in enseignement.apprentissageCritique" :key="ac.code">
                  <Tag :value="ac.code" :class="ac.niveau?.competence?.couleur" class="font-bold" />
                  <span class="block mt-1 text-muted-color">{{ ac.libelle }}</span>
                </li>
              </ul>
            </div>
            <EmptyState v-else compact title="Aucune compétence rattachée" icon="pi pi-sitemap" />
          </Card>

          <Card v-if="motsCles.length" title="Mots-clés" icon="pi pi-tags" color="amber">
            <div class="flex flex-wrap gap-2">
              <Tag v-for="mot in motsCles" :key="mot" :value="mot" severity="secondary" />
            </div>
          </Card>

          <Card v-if="lies.length" title="Enseignements liés" icon="pi pi-link" color="violet">
            <div class="flex flex-col gap-4 text-sm">
              <div v-for="[libelle, liste] in lies" :key="libelle">
                <div class="font-semibold mb-1">{{ libelle }}</div>
                <RouterLink v-for="element in liste" :key="element.id" :to="`/intranet/enseignements/${element.id}`" class="block underline">
                  {{ [element.codeEnseignement, element.libelle].filter(Boolean).join(' · ') }}
                </RouterLink>
              </div>
            </div>
          </Card>
        </div>
      </div>
    </template>
  </div>
</template>
