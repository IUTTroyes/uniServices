<script setup>
import { computed, nextTick, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import Button from 'primevue/button';
import Dialog from 'primevue/dialog';
import Drawer from 'primevue/drawer';
import InputText from 'primevue/inputtext';
import Menu from 'primevue/menu';
import { useToast } from 'primevue/usetoast';
import { EmptyState, ErrorState, HeaderComponent, ListSkeleton, ProfilEtudiant } from '@components';
import { useAnneeUnivStore, useSecurity, useUsersStore } from '@stores';
import { getStatutText } from '@utils';
import { estInstalle } from '@utils/distribution.js';
import ViewPersonnelDialog from '@/components/Personnel/dialogs/ViewPersonnelDialog.vue';
import ChoixPuces from '@/components/Trombinoscope/ChoixPuces.vue';
import TrombiPhoto from '@/components/Trombinoscope/TrombiPhoto.vue';
import { depuisAdresse, filtrer, groupesDe, indexer, rangees, rechercher, sections, situation, versAdresse, versCsv } from '@/composables/trombinoscope';
import { exportListingSemestreService, exportTrombinoscopeSemestreService } from '@/service/listingExportService.js';
import { getTrombinoscopeService } from '@/service/trombinoscopeService.js';

const CLE_CHOIX = 'trombinoscope.choix';
const LIBELLES = { CM: 'CM', TD: 'TD', TP: 'TP', autre: 'Autres' };

const route = useRoute();
const router = useRouter();
const toast = useToast();
const usersStore = useUsersStore();
const anneeUnivStore = useAnneeUnivStore();
const security = useSecurity();

const donnees = ref({ etudiants: [], semestres: [], groupes: [], personnels: [] });
const isLoading = ref(true);
const hasError = ref(false);
const onglet = ref('etudiants');
const saisie = ref('');
const semestre = ref(null);
const choix = ref({});
const statuts = ref([]);
const replies = ref(new Set());

const estEtudiant = computed(() => usersStore.isEtudiant);
const departementId = computed(() => usersStore.departementDefaut?.id);
// Compte chargé mais aucun département : ne pas laisser le squelette tourner.
const sansDepartement = computed(() => Boolean(usersStore.user?.id) && !departementId.value);
const anneeId = computed(() => anneeUnivStore.selectedAnneeUniv?.id ?? anneeUnivStore.anneeUniv?.id ?? null);
const index = computed(() => indexer(donnees.value.groupes));

const semestresTries = computed(() => [...donnees.value.semestres].sort((a, b) => a.ordre - b.ordre));
const rangeesGroupes = computed(() => rangees(donnees.value.etudiants, index.value, semestre.value, choix.value));

const statutsDisponibles = computed(() => [...new Set(donnees.value.personnels.map((p) => p.statut).filter(Boolean))]
  .map((id) => ({ id, libelle: getStatutText(id) })));

const personnelsFiltres = computed(() => donnees.value.personnels
  .filter((p) => !statuts.value.length || statuts.value.includes(p.statut)));

const recherche = computed(() => saisie.value.trim() !== '');

// Une recherche porte sur tout le département, quels que soient l'onglet et les filtres.
const blocs = computed(() => {
  if (recherche.value) {
    return [
      { cle: 'etudiants', titre: 'Étudiants', type: 'etudiant', personnes: rechercher(donnees.value.etudiants, saisie.value) },
      { cle: 'personnels', titre: 'Personnel', type: 'personnel', personnes: rechercher(donnees.value.personnels, saisie.value) },
    ].filter((bloc) => bloc.personnes.length);
  }
  if (onglet.value === 'personnels') {
    return personnelsFiltres.value.length
      ? [{ cle: 'personnels', titre: 'Personnel', type: 'personnel', personnes: personnelsFiltres.value }]
      : [];
  }
  return sections(donnees.value.etudiants, index.value, donnees.value.semestres, semestre.value, choix.value)
    .map((section) => ({ ...section, type: 'etudiant' }));
});

const total = computed(() => new Set(blocs.value.flatMap((bloc) => bloc.personnes.map((p) => `${bloc.type}-${p.id}`))).size);

const pluriel = (nombre, singulier, autre = `${singulier}s`) => `${nombre} ${nombre > 1 ? autre : singulier}`;

const libelleTotal = computed(() => {
  if (recherche.value) return pluriel(total.value, 'résultat');
  return onglet.value === 'personnels'
    ? pluriel(total.value, 'membre du personnel', 'membres du personnel')
    : pluriel(total.value, 'étudiant');
});

// En recherche et côté personnel, le titre du bloc dit déjà de qui il s'agit.
const effectif = (bloc) => (bloc.type === 'etudiant' && !recherche.value
  ? pluriel(bloc.personnes.length, 'étudiant')
  : bloc.personnes.length);

// Photos des étudiants : jamais pour un étudiant (règle RGPD), le serveur ne les envoie pas.
const enVignettes = (type) => type === 'personnel' || !estEtudiant.value;

const detail = (type, personne) => (type === 'personnel'
  ? getStatutText(personne.statut)
  : situation(personne, index.value, donnees.value.semestres, recherche.value ? null : semestre.value));

// ---- Écrire à un groupe, avec la messagerie si elle est active

const messagerieActive = computed(() => estInstalle('message') && security.hasPackage('message'));
const peutEcrire = (bloc) => Boolean(bloc.groupe) && !estEtudiant.value && messagerieActive.value;
const ecrire = (bloc) => router.push({ path: '/message/nouveau', query: { groupe: bloc.groupe } });

// ---- Choix et mémorisation

const choisirSemestre = (id) => {
  semestre.value = id;
  choix.value = {};
};

const choisirGroupe = (type, id) => {
  const suivant = { ...choix.value, [type]: id };
  // Un niveau supérieur remet à zéro les niveaux inférieurs.
  if (type === 'CM') Object.assign(suivant, { TD: null, TP: null });
  if (type === 'TD') suivant.TP = null;
  choix.value = suivant;
};

const lireMemoire = () => {
  try {
    return JSON.parse(localStorage.getItem(CLE_CHOIX)) ?? null;
  } catch {
    return null;
  }
};

// À l'ouverture : l'adresse d'abord, sinon un étudiant arrive sur son TD et un personnel sur son dernier choix.
const choixInitial = (partage = null) => {
  const { etudiants, semestres } = donnees.value;
  const connu = (id) => id === null || semestres.some((s) => s.id === id);
  const memoire = partage && connu(partage.semestre)
    ? { ...partage, departement: departementId.value }
    : lireMemoire();
  if (memoire?.departement === departementId.value && connu(memoire.semestre)) {
    semestre.value = memoire.semestre;
    choix.value = memoire.choix ?? {};
    // Un groupe disparu (autre année) ne doit pas vider la page.
    if (!filtrer(etudiants, index.value, semestre.value, choix.value).length) choix.value = {};
    return;
  }
  const moi = estEtudiant.value ? etudiants.find((e) => e.id === usersStore.user?.id) : null;
  if (moi) {
    const mien = [...semestresTries.value].reverse().find((s) => moi.inscriptions.some((i) => i.semestre === s.id));
    semestre.value = mien?.id ?? null;
    const td = mien ? groupesDe(moi, index.value, mien.id).find((g) => g.type === 'TD') : null;
    choix.value = td ? { TD: td.id } : {};
    return;
  }
  semestre.value = semestresTries.value[0]?.id ?? null;
  choix.value = {};
};

watch([semestre, choix], () => {
  if (isLoading.value) return;
  localStorage.setItem(CLE_CHOIX, JSON.stringify({ departement: departementId.value, semestre: semestre.value, choix: choix.value }));
});

const filtresEnAdresse = () => versAdresse({ onglet: onglet.value, semestre: semestre.value, choix: choix.value, statuts: statuts.value });

// Remplacement sans entrée d'historique : « Retour » quitte la page au lieu de défaire les filtres.
watch([onglet, semestre, choix, statuts, isLoading], () => {
  if (isLoading.value || hasError.value) return;
  router.replace({ query: { ...route.query, ...filtresEnAdresse() } });
});

// Retour à l'affichage d'ouverture, sans le dernier choix mémorisé.
const reinitialiser = () => {
  localStorage.removeItem(CLE_CHOIX);
  saisie.value = '';
  statuts.value = [];
  replies.value = new Set();
  choixInitial();
};

let demande = 0;
const charger = async () => {
  if (!departementId.value || !anneeId.value) return;
  const courante = ++demande;
  isLoading.value = true;
  hasError.value = false;
  try {
    const reponse = await getTrombinoscopeService(departementId.value);
    if (courante !== demande) return;
    donnees.value = reponse;
    const partage = depuisAdresse(route.query);
    onglet.value = partage.onglet;
    statuts.value = partage.statuts;
    choixInitial(partage.semestre === undefined ? null : partage);
    ouvrirDepuisAdresse();
  } catch {
    if (courante === demande) hasError.value = true;
  } finally {
    if (courante === demande) isLoading.value = false;
  }
};

watch([departementId, anneeId], charger, { immediate: true });
if (!anneeId.value) anneeUnivStore.getCurrentAnneeUniv?.();

const basculer = (cle) => {
  const suivant = new Set(replies.value);
  if (!suivant.delete(cle)) suivant.add(cle);
  replies.value = suivant;
};

// ---- Volet d'une personne

const selection = ref(null);
const etroit = window.matchMedia?.('(max-width: 767px)');
const surMobile = ref(etroit?.matches ?? false);
etroit?.addEventListener?.('change', (e) => { surMobile.value = e.matches; });

const voisins = computed(() => (selection.value
  ? blocs.value.find((bloc) => bloc.cle === selection.value.bloc)?.personnes ?? []
  : []));
const position = computed(() => voisins.value.findIndex((p) => p.id === selection.value?.personne.id));

const ouvrir = (bloc, personne) => { selection.value = { bloc: bloc.cle, type: bloc.type, personne }; };
const deplacer = (pas) => {
  const suivante = voisins.value[position.value + pas];
  if (suivante) selection.value = { ...selection.value, personne: suivante };
};

const ficheEtudiant = ref(null);
const fichePersonnel = ref(null);
const ouvrirFiche = () => {
  const { type, personne } = selection.value;
  selection.value = null;
  if (type === 'etudiant') ficheEtudiant.value = personne.id;
  else fichePersonnel.value = personne;
};

// Fiche demandée par la recherche globale (?fiche=etudiant-12 ou personnel-7), quel que soit le département affiché.
const ouvrirDepuisAdresse = async () => {
  const trouve = /^(etudiant|personnel)-(\d+)$/.exec(String(route.query.fiche ?? ''));
  if (!trouve) return;
  ficheEtudiant.value = null;
  fichePersonnel.value = null;
  await nextTick();
  const id = Number(trouve[2]);
  if (!estEtudiant.value) {
    if (trouve[1] === 'etudiant') ficheEtudiant.value = id;
    else fichePersonnel.value = { id };
  }
  // Retiré de l'adresse : la même fiche peut être redemandée.
  await router.replace({ query: { ...route.query, ...(isLoading.value ? {} : filtresEnAdresse()), fiche: undefined } });
};
watch(() => route.query.fiche, ouvrirDepuisAdresse, { immediate: true });

// Balayage horizontal du volet : personne précédente ou suivante.
let depart = null;
const debutBalayage = (e) => { depart = e.changedTouches[0]; };
const finBalayage = (e) => {
  if (!depart) return;
  const dx = e.changedTouches[0].clientX - depart.clientX;
  const dy = e.changedTouches[0].clientY - depart.clientY;
  depart = null;
  if (Math.abs(dx) > 50 && Math.abs(dx) > 2 * Math.abs(dy)) deplacer(dx < 0 ? 1 : -1);
};

// ---- Exports (personnel, grand écran)

const menuExports = ref(null);

const exporter = async (action) => {
  try {
    await action();
    toast.add({ severity: 'success', summary: 'Export', detail: 'Le fichier a été téléchargé.', life: 3000 });
  } catch (error) {
    toast.add({ severity: 'error', summary: 'Erreur d’export', detail: error?.message || 'Impossible de générer le fichier.', life: 4000 });
  }
};

const exporterCsv = () => {
  const lignes = blocs.value.flatMap((bloc) => bloc.personnes.map((p) => [
    p.prenom, p.nom, p.mail, p.numEtudiant, detail(bloc.type, p), p.bureau, p.telephone,
  ]));
  const csv = versCsv(['Prénom', 'Nom', 'Email', 'Numéro étudiant', 'Semestre et groupes ou statut', 'Bureau', 'Téléphone'], lignes);
  const url = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8;' }));
  const lien = document.createElement('a');
  lien.href = url;
  lien.download = `trombinoscope_${new Date().toISOString().slice(0, 10)}.csv`;
  lien.click();
  URL.revokeObjectURL(url);
};

const actionsExport = computed(() => {
  // Le groupe le plus fin choisi.
  const groupe = choix.value.autre || choix.value.TP || choix.value.TD || choix.value.CM || null;
  const parSemestre = onglet.value === 'etudiants' && !recherche.value && semestre.value;
  return [
    ...(parSemestre ? [
      { label: 'Trombinoscope (PDF)', icon: 'pi pi-file-pdf', command: () => exporter(() => exportTrombinoscopeSemestreService(semestre.value, null, groupe)) },
      { label: 'Listing d’émargement (Excel)', icon: 'pi pi-file-excel', command: () => exporter(() => exportListingSemestreService(semestre.value, 'xlsx', null, groupe)) },
    ] : []),
    { label: 'Liste affichée (CSV)', icon: 'pi pi-download', command: exporterCsv },
  ];
});
</script>

<template>
  <div class="flex flex-col gap-4">
    <HeaderComponent icon="pi pi-users" titre="Trombinoscope" description="Les étudiants et le personnel de votre département" />

    <!-- Figée en haut de la zone de défilement ; le retrait négatif couvre sa marge intérieure. -->
    <div class="sticky top-[calc(-1*var(--ui-space-3))] z-20 flex flex-col gap-2 rounded-2xl border border-gray-200 bg-white p-3 shadow-sm md:gap-3 md:p-4">
      <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
        <div role="group" aria-label="Population" class="grid grid-cols-2 rounded-lg bg-gray-100 p-1">
          <button
            v-for="o in [{ id: 'etudiants', libelle: 'Étudiants' }, { id: 'personnels', libelle: 'Personnel' }]"
            :key="o.id"
            type="button"
            :aria-pressed="onglet === o.id"
            :class="['rounded-md px-4 py-1.5 text-sm cursor-pointer', onglet === o.id ? 'bg-white font-bold text-primary-700 shadow-sm' : 'text-gray-600']"
            @click="onglet = o.id; saisie = ''"
          >
            {{ o.libelle }}
          </button>
        </div>
        <div class="flex items-center gap-2 sm:flex-1">
          <InputText v-model="saisie" type="search" class="min-w-0 flex-1" placeholder="Rechercher dans tout le département" aria-label="Rechercher une personne" />
          <!-- Icône seule sur téléphone, pour ne pas ajouter une ligne à la barre figée. -->
          <Button type="button" icon="pi pi-filter-slash" severity="secondary" text aria-label="Réinitialiser les filtres" title="Réinitialiser les filtres" :disabled="isLoading" @click="reinitialiser" />
        </div>
        <div v-if="!estEtudiant" class="hidden md:block">
          <Button type="button" icon="pi pi-download" label="Exporter" severity="secondary" outlined aria-haspopup="true" @click="menuExports.toggle($event)" />
          <Menu ref="menuExports" :model="actionsExport" popup />
        </div>
      </div>

      <template v-if="!recherche && !isLoading && !hasError">
        <template v-if="onglet === 'etudiants'">
          <ChoixPuces libelle="Semestre" :options="semestresTries" :model-value="semestre" @update:model-value="choisirSemestre" />
          <ChoixPuces
            v-for="rangee in rangeesGroupes"
            :key="rangee.type"
            :libelle="LIBELLES[rangee.type]"
            :options="rangee.options"
            :model-value="choix[rangee.type] ?? null"
            @update:model-value="(id) => choisirGroupe(rangee.type, id)"
          />
        </template>
        <ChoixPuces v-else-if="statutsDisponibles.length" libelle="Statut" :options="statutsDisponibles" v-model="statuts" multiple />
      </template>
    </div>

    <EmptyState v-if="sansDepartement" title="Aucun département" description="Aucun département n’est rattaché à votre compte." />
    <ListSkeleton v-else-if="isLoading" />
    <ErrorState v-else-if="hasError" message="Impossible de charger le trombinoscope." />
    <EmptyState
      v-else-if="!blocs.length"
      :title="recherche ? 'Aucun résultat' : 'Personne à afficher'"
      :description="recherche ? 'Aucune personne du département ne correspond à votre saisie.' : 'Aucune inscription pour ces critères.'"
    />

    <template v-else>
      <p class="!m-0 text-base font-semibold text-gray-800" aria-live="polite">{{ libelleTotal }}</p>

      <section v-for="bloc in blocs" :key="bloc.cle" :aria-label="bloc.titre" class="flex flex-col gap-2">
        <div class="flex items-center justify-between gap-2">
        <h2 class="!m-0 !text-base !font-bold">
          <button type="button" class="flex items-center gap-2 cursor-pointer" :aria-expanded="!replies.has(bloc.cle)" @click="basculer(bloc.cle)">
            <i :class="['pi text-xs', replies.has(bloc.cle) ? 'pi-chevron-right' : 'pi-chevron-down']" aria-hidden="true" />
            {{ bloc.titre }}
            <span class="font-normal text-gray-700">· {{ effectif(bloc) }}</span>
          </button>
        </h2>
          <Button v-if="peutEcrire(bloc)" type="button" icon="pi pi-envelope" label="Écrire au groupe" size="small" text :aria-label="`Écrire au groupe ${bloc.titre}`" @click="ecrire(bloc)" />
        </div>

        <template v-if="!replies.has(bloc.cle)">
          <!-- Les cartes du personnel sont plus larges : bureau et mail y sont écrits. -->
          <ul v-if="enVignettes(bloc.type)" :class="['m-0 grid list-none gap-2 p-0', bloc.type === 'personnel' ? 'grid-cols-2 sm:grid-cols-3 md:grid-cols-4 xl:grid-cols-6 2xl:grid-cols-8' : 'grid-cols-3 sm:grid-cols-4 md:grid-cols-6 xl:grid-cols-8 2xl:grid-cols-10']">
            <li v-for="personne in bloc.personnes" :key="personne.id" class="flex min-w-0 flex-col rounded-xl border border-gray-200 bg-white p-2 text-center shadow-sm hover:border-primary-400 hover:shadow-md">
              <button type="button" class="w-full rounded-lg cursor-pointer focus-visible:ring-2 focus-visible:ring-primary-500" @click="ouvrir(bloc, personne)">
                <TrombiPhoto :personne="personne" :dossier="bloc.type === 'personnel' ? 'photos_personnels' : 'photos_etudiants'" class="aspect-[4/5] w-full text-xl" />
                <span class="mt-1 block break-words text-xs leading-tight">{{ personne.prenom }}<br /><span class="font-bold">{{ personne.nom }}</span></span>
              </button>
              <template v-if="bloc.type === 'personnel'">
                <!-- Ligne toujours présente, même vide, pour aligner les mails d'une carte à l'autre. -->
                <span class="mt-1 block min-h-4 break-words text-xs text-gray-600">{{ personne.bureau ? `Bureau ${personne.bureau}` : '' }}</span>
                <a v-if="personne.mail" :href="`mailto:${personne.mail}`" class="mt-1 block break-all text-xs text-primary-700">{{ personne.mail }}</a>
              </template>
            </li>
          </ul>

          <!-- Étudiant regardant des étudiants : liste sans photos. -->
          <ul v-else class="m-0 grid list-none grid-cols-1 gap-x-4 rounded-2xl border border-gray-200 bg-white px-3 py-1 md:grid-cols-2 xl:grid-cols-3">
            <li v-for="personne in bloc.personnes" :key="personne.id" class="flex items-center gap-3 border-b border-gray-100 py-2">
              <button type="button" class="flex min-w-0 flex-1 items-center gap-3 text-left cursor-pointer" @click="ouvrir(bloc, personne)">
                <TrombiPhoto :personne="personne" dossier="photos_etudiants" class="h-10 w-10 shrink-0 text-sm" />
                <span class="min-w-0">
                  <span class="block truncate text-sm font-bold">{{ personne.prenom }} {{ personne.nom }}</span>
                  <span class="block truncate text-xs text-gray-600">{{ detail(bloc.type, personne) }}</span>
                </span>
              </button>
              <a v-if="personne.mail" :href="`mailto:${personne.mail}`" class="p-2 text-primary-700" :aria-label="`Écrire à ${personne.prenom} ${personne.nom}`">
                <i class="pi pi-envelope" aria-hidden="true" />
              </a>
            </li>
          </ul>
        </template>
      </section>
    </template>

    <Drawer
      :visible="selection !== null"
      :position="surMobile ? 'bottom' : 'right'"
      :header="selection ? `${selection.personne.prenom} ${selection.personne.nom}` : ''"
      :style="surMobile ? { height: 'auto', maxHeight: '90vh' } : { width: '22rem' }"
      @update:visible="(v) => { if (!v) selection = null; }"
    >
      <div v-if="selection" class="flex flex-col items-center gap-3 text-center" @keydown.left="deplacer(-1)" @keydown.right="deplacer(1)" @touchstart.passive="debutBalayage" @touchend.passive="finBalayage">
        <TrombiPhoto
          :personne="selection.personne"
          :dossier="selection.type === 'personnel' ? 'photos_personnels' : 'photos_etudiants'"
          class="h-48 w-40 text-3xl"
        />
        <p class="m-0 text-sm text-gray-600">{{ detail(selection.type, selection.personne) }}</p>
        <p v-if="selection.personne.bureau" class="m-0 text-sm"><i class="pi pi-building mr-1" aria-hidden="true" />Bureau {{ selection.personne.bureau }}</p>
        <a v-if="selection.personne.telephone" :href="`tel:${selection.personne.telephone}`" class="text-sm text-primary-700">
          <i class="pi pi-phone mr-1" aria-hidden="true" />{{ selection.personne.telephone }}
        </a>
        <a v-if="selection.personne.mail" :href="`mailto:${selection.personne.mail}`" class="break-all text-sm text-primary-700">
          <i class="pi pi-envelope mr-1" aria-hidden="true" />{{ selection.personne.mail }}
        </a>
        <Button v-if="!estEtudiant" type="button" icon="pi pi-id-card" label="Fiche complète" class="w-full" @click="ouvrirFiche" />
        <div class="flex w-full justify-between">
          <Button type="button" icon="pi pi-chevron-left" label="Précédent" text :disabled="position <= 0" @click="deplacer(-1)" />
          <Button type="button" icon="pi pi-chevron-right" icon-pos="right" label="Suivant" text :disabled="position >= voisins.length - 1" @click="deplacer(1)" />
        </div>
      </div>
    </Drawer>

    <Dialog
      header=" "
      :visible="ficheEtudiant !== null"
      modal
      :style="{ width: '90vw' }"
      :breakpoints="{ '1199px': '75vw', '575px': '95vw' }"
      dismissable-mask
      @update:visible="(v) => { if (!v) ficheEtudiant = null; }"
    >
      <ProfilEtudiant v-if="ficheEtudiant !== null" :key="ficheEtudiant" :etudiantId="ficheEtudiant" :isVisible="true" />
    </Dialog>

    <ViewPersonnelDialog
      :isVisible="fichePersonnel !== null"
      :personnel="fichePersonnel"
      @update:visible="(v) => { if (!v) fichePersonnel = null; }"
    />
  </div>
</template>
