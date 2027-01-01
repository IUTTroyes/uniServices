<script setup>
/** Palette de recherche globale : modèle « combobox + liste » dans une fenêtre modale, entièrement au clavier. */
import { computed, inject, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import Dialog from 'primevue/dialog';
import InputText from 'primevue/inputtext';
import ErrorState from '../ErrorState.vue';
import EmptyState from '../EmptyState.vue';
import ListSkeleton from '../../loader/ListSkeleton.vue';
import { rechercherService } from '@requests/rechercheService.js';
import { useUsersStore, useSecurity, useAccessibiliteStore } from '@stores';
import { hasPermission } from '@utils/permissions';
import { CLE_BUNDLES } from '@utils/distribution.js';
import { construirePages, filtrerPages } from './indexPages.js';
import { ajouterRecent, effacerRecents, lireRecents } from './recents.js';

const LONGUEUR_MINIMALE = 2;
const APERCU = 5;
const DELAI_MS = 250;

const visible = defineModel('visible', { type: Boolean, default: false });

const router = useRouter();
const bundles = inject(CLE_BUNDLES, []);
const userStore = useUsersStore();
const security = useSecurity();
const accessibilite = useAccessibiliteStore();

const saisie = ref('');
/** Catégorie dépliée par « Voir tout » ; null : vue d'ensemble. */
const categorie = ref(null);
const groupesServeur = ref([]);
const isLoading = ref(false);
const hasError = ref(false);
const indexActif = ref(0);
const champ = ref(null);
const liste = ref(null);
let minuterie = null;
let demande = 0;
let focusPrecedent = null;
const recents = ref([]);
/** Département actif renvoyé par le serveur, et choix de chercher au-delà pour cette ouverture. */
const departement = ref(null);
const tousDepartements = ref(false);

const compte = computed(() => userStore.user?.id ? `${userStore.isPersonnel ? 'personnel' : 'etudiant'}-${userStore.user.id}` : null);
const estExterne = (lien) => /^https?:\/\//i.test(lien);
/** Un récent n'est reproposé que si sa page l'est encore, ou si son module est toujours ouvert à la personne. */
const recentAccessible = (element) => {
  if (element.type === 'page') return pages.value.some((page) => page.lien === element.lien);
  if (estExterne(element.lien)) return true;
  const paquet = router.resolve(element.lien).meta?.package;
  return !paquet || security.hasPackage(paquet);
};

/** Même repli que le sélecteur de département, la couleur étant saisie avec ou sans « # ». */
const couleur = (valeur) => valeur ? `#${String(valeur).trim().replace(/^#/, '')}` : '#3b82f6';

/** Dit toujours sur quoi porte la recherche, limitée ou élargie. */
const mentionPortee = computed(() => {
  const { libelle, limite, elargissement } = departement.value ?? {};
  if (limite) {
    return libelle
      ? `Résultats du département ${libelle}.`
      : 'Aucun département de rattachement : seuls les résultats communs sont proposés.';
  }
  return `Résultats de ${elargissement === 'mes' ? 'vos' : 'tous les'} départements.`;
});

const saisieValide = computed(() => saisie.value.trim().length >= LONGUEUR_MINIMALE);

const actions = computed(() => [
  { type: 'page', id: 'profil', titre: 'Mon profil', sousTitre: 'Mon compte', icone: 'pi pi-user', lien: '/auth/profil' },
  { type: 'page', id: 'notifications', titre: 'Notifications', sousTitre: 'Mon compte', icone: 'pi pi-bell', lien: '/auth/notifications' },
  { type: 'page', id: 'accessibilite', titre: 'Accessibilité et affichage', sousTitre: 'Mon compte', icone: 'pi pi-eye', lien: '#accessibilite', action: () => { accessibilite.panneauOuvert = true; } },
]);

const pages = computed(() => {
  if (!visible.value) return [];
  return [
    ...construirePages({
      bundles,
      router,
      hasPermission,
      hasPackage: security.hasPackage,
      isPersonnel: userStore.isPersonnel,
    }),
    ...actions.value,
  ];
});

const groupes = computed(() => {
  if (!saisieValide.value) {
    const resultats = saisie.value.trim() ? [] : recents.value.filter(recentAccessible);
    return resultats.length ? [{ type: 'recent', libelle: 'Récemment ouverts', total: resultats.length, resultats }] : [];
  }
  const trouvees = filtrerPages(pages.value, saisie.value);
  const tous = [
    ...(trouvees.length ? [{ type: 'page', libelle: 'Pages et actions', total: trouvees.length, resultats: trouvees }] : []),
    ...groupesServeur.value,
  ];
  return categorie.value ? tous.filter((groupe) => groupe.type === categorie.value) : tous;
});

/** Groupes affichés, chaque option portant son rang dans la liste (navigation au clavier). */
const affichage = computed(() => {
  let rang = 0;
  const option = (contenu) => ({ ...contenu, rang: rang++ });
  const resultat = groupes.value.map((groupe) => {
    const montres = categorie.value || groupe.type === 'recent' ? groupe.resultats : groupe.resultats.slice(0, APERCU);
    const options = montres.map((element) => option({ cle: `${groupe.type}-${element.type}-${element.id}`, element }));
    if (groupe.type === 'recent') {
      options.push(option({ cle: 'effacer-recents', effacer: true, titre: 'Effacer les éléments récents' }));
    } else if (!categorie.value && groupe.total > montres.length) {
      options.push(option({ cle: `voir-${groupe.type}`, voirTout: groupe.type, titre: `Voir tout : ${groupe.libelle} (${groupe.total})` }));
    }
    return { ...groupe, options, tronque: categorie.value && groupe.total > montres.length ? montres.length : null };
  });
  const retour = categorie.value ? option({ cle: 'retour', retour: true, titre: 'Revenir à toutes les catégories' }) : null;
  const elargissement = departement.value?.elargissement;
  const portee = saisieValide.value && elargissement
    ? option({
      cle: 'portee',
      portee: true,
      titre: departement.value.limite
        ? `Chercher dans ${elargissement === 'tous' ? 'tous les' : 'mes'} départements`
        : `Limiter au département ${departement.value.libelle}`,
    })
    : null;
  const fin = [retour, portee].filter(Boolean);
  return { groupes: resultat, fin, options: [...resultat.flatMap((groupe) => groupe.options), ...fin] };
});

const total = computed(() => groupes.value.reduce((somme, groupe) => somme + groupe.total, 0));
const idOption = (option) => `recherche-option-${option.cle}`;
const optionActive = computed(() => affichage.value.options[indexActif.value] ?? null);

const annonce = computed(() => {
  if (!saisieValide.value || isLoading.value) return '';
  const compte = total.value === 0 ? 'Aucun résultat' : `${total.value} résultat${total.value > 1 ? 's' : ''}`;
  return hasError.value ? `${compte}. La recherche dans les données a échoué.` : compte;
});

const chercher = async () => {
  const numero = ++demande;
  hasError.value = false;
  try {
    const reponse = await rechercherService(saisie.value.trim(), categorie.value === 'page' ? null : categorie.value, tousDepartements.value);
    if (numero !== demande) return;
    groupesServeur.value = reponse?.groupes ?? [];
    departement.value = reponse?.departement ?? null;
  } catch {
    if (numero !== demande) return;
    groupesServeur.value = [];
    hasError.value = true;
  } finally {
    if (numero === demande) isLoading.value = false;
  }
};

const programmer = (delai) => {
  clearTimeout(minuterie);
  // Toute réponse encore attendue porte sur une saisie dépassée.
  demande++;
  if (!saisieValide.value) {
    groupesServeur.value = [];
    isLoading.value = false;
    hasError.value = false;
    return;
  }
  isLoading.value = true;
  minuterie = setTimeout(chercher, delai);
};

watch(saisie, () => {
  categorie.value = null;
  indexActif.value = 0;
  groupesServeur.value = [];
  programmer(DELAI_MS);
});

const deplier = (type) => {
  categorie.value = type;
  indexActif.value = 0;
  if (type !== 'page') programmer(0);
};

const replier = () => {
  categorie.value = null;
  indexActif.value = 0;
  programmer(0);
};

const choisir = (option) => {
  if (!option) return;
  if (option.voirTout) return deplier(option.voirTout);
  if (option.retour) return replier();
  if (option.portee) {
    tousDepartements.value = !tousDepartements.value;
    categorie.value = null;
    indexActif.value = 0;
    groupesServeur.value = [];
    programmer(0);
    return;
  }
  if (option.effacer) {
    effacerRecents(compte.value);
    recents.value = [];
    indexActif.value = 0;
    return;
  }
  const { element } = option;
  ajouterRecent(compte.value, element);
  // La cible prend le focus : ne pas le rendre au déclencheur.
  focusPrecedent = null;
  visible.value = false;
  // Les actions ne sont pas des adresses : on les retrouve par leur identifiant, y compris depuis les récents.
  const action = element.action ?? actions.value.find((a) => a.lien === element.lien && a.action)?.action;
  if (action) action();
  else if (estExterne(element.lien)) window.open(element.lien, '_blank', 'noopener,noreferrer');
  else router.push(element.lien);
};

const deplacer = async (pas) => {
  const nombre = affichage.value.options.length;
  if (!nombre) return;
  indexActif.value = (indexActif.value + pas + nombre) % nombre;
  await nextTick();
  liste.value?.querySelector('[aria-selected="true"]')?.scrollIntoView?.({ block: 'nearest' });
};

const auClavier = (event) => {
  if (event.isComposing) return;
  if (event.key === 'ArrowDown') { event.preventDefault(); deplacer(1); }
  else if (event.key === 'ArrowUp') { event.preventDefault(); deplacer(-1); }
  else if (event.key === 'Enter') { event.preventDefault(); choisir(optionActive.value); }
};

const raccourci = (event) => {
  if (!(event.ctrlKey || event.metaKey) || event.altKey || event.shiftKey || event.key.toLowerCase() !== 'k') return;
  event.preventDefault();
  visible.value = !visible.value;
};

watch(visible, (ouvert) => {
  if (ouvert) {
    focusPrecedent = document.activeElement;
    saisie.value = '';
    categorie.value = null;
    indexActif.value = 0;
    recents.value = lireRecents(compte.value);
    tousDepartements.value = false;
    departement.value = null;
  } else {
    clearTimeout(minuterie);
    demande++;
    saisie.value = '';
    groupesServeur.value = [];
    isLoading.value = false;
    hasError.value = false;
  }
});

const placerFocus = () => champ.value?.$el?.focus();
const rendreFocus = () => {
  focusPrecedent?.focus?.();
  focusPrecedent = null;
};

onMounted(() => document.addEventListener('keydown', raccourci));
onBeforeUnmount(() => {
  document.removeEventListener('keydown', raccourci);
  clearTimeout(minuterie);
});
</script>

<template>
  <Dialog v-model:visible="visible" modal dismissable-mask position="top" header="Recherche" :draggable="false"
    :style="{ width: '40rem' }" :breakpoints="{ '767px': '95vw' }" @show="placerFocus" @after-hide="rendreFocus">
    <div class="flex flex-col gap-3">
      <InputText ref="champ" v-model="saisie" role="combobox" autocomplete="off" spellcheck="false" fluid autofocus
        placeholder="Une page, un nom, un enseignement, un document…" aria-label="Rechercher dans l’application" aria-autocomplete="list"
        aria-controls="recherche-liste" :aria-expanded="affichage.options.length > 0"
        :aria-activedescendant="optionActive ? idOption(optionActive) : undefined" @keydown="auClavier" />

      <p class="sr-only" role="status" data-test="recherche-annonce">{{ annonce }}</p>

      <div class="max-h-[60vh] overflow-y-auto">
        <p v-if="!saisieValide" class="m-0! p-2 text-sm text-muted-color">
          Saisissez au moins {{ LONGUEUR_MINIMALE }} caractères. Flèches pour parcourir, Entrée pour ouvrir, Échap pour fermer.
        </p>

        <p v-if="saisieValide && departement" class="m-0! px-2 pt-2 text-sm text-muted-color">
          {{ mentionPortee }}
        </p>

        <div id="recherche-liste" ref="liste" role="listbox" aria-label="Résultats">
          <div v-for="groupe in affichage.groupes" :key="groupe.type" role="group" :aria-labelledby="`recherche-groupe-${groupe.type}`">
            <div :id="`recherche-groupe-${groupe.type}`" role="presentation" class="px-2 pt-3 pb-1 text-xs font-semibold uppercase text-muted-color">
              {{ groupe.libelle }}<template v-if="groupe.tronque"> — {{ groupe.tronque }} premiers sur {{ groupe.total }}, précisez la saisie</template>
            </div>
            <div v-for="option in groupe.options" :id="idOption(option)" :key="option.cle" role="option"
              :aria-selected="option.rang === indexActif" class="recherche-option flex items-center gap-3 rounded-lg p-2 cursor-pointer"
              :class="option.rang === indexActif ? 'bg-surface-100 dark:bg-surface-800 outline-2 outline-primary' : ''"
              @click="choisir(option)" @mousemove="indexActif = option.rang">
              <template v-if="option.element">
                <i :class="option.element.icone" aria-hidden="true"></i>
                <span class="flex min-w-0 flex-col">
                  <span class="truncate">{{ option.element.titre }}</span>
                  <span class="truncate text-xs text-muted-color">{{ option.element.sousTitre }}</span>
                </span>
                <!-- Au-delà d'un seul département, chacun est nommé avec sa couleur, comme dans le sélecteur. -->
                <span v-if="!departement?.limite && option.element.departements?.length" class="ml-auto flex flex-wrap justify-end gap-1">
                  <span v-for="d in option.element.departements" :key="d.libelle"
                    class="inline-flex items-center gap-1 rounded-full border border-surface-200 dark:border-surface-700 px-2 py-0.5 text-xs">
                    <span class="size-2 rounded-full" :style="{ backgroundColor: couleur(d.couleur) }" aria-hidden="true"></span>
                    {{ d.libelle }}
                  </span>
                </span>
              </template>
              <span v-else class="text-sm underline">{{ option.titre }}</span>
            </div>
          </div>
          <div v-for="option in affichage.fin" :id="idOption(option)" :key="option.cle" role="option"
            :aria-selected="option.rang === indexActif" class="recherche-option rounded-lg p-2 mt-2 text-sm underline cursor-pointer"
            :class="option.rang === indexActif ? 'bg-surface-100 dark:bg-surface-800 outline-2 outline-primary' : ''"
            @click="choisir(option)" @mousemove="indexActif = option.rang">
            {{ option.titre }}
          </div>
        </div>

        <ListSkeleton v-if="isLoading" />
        <ErrorState v-else-if="hasError" compact :show-navigation="false" message="La recherche dans les données a échoué. Réessayez." />
        <EmptyState v-else-if="saisieValide && total === 0" compact title="Aucun résultat" description="Essayez un autre mot ou un nom." />
      </div>
    </div>
  </Dialog>
</template>
