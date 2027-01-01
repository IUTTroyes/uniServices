<script setup>
import { ref, computed, watch } from 'vue';
import { useRoute } from 'vue-router';
import {
  HeaderComponent, Card, ActionButtonVertical, EmptyState, ErrorState, ListSkeleton,
  ButtonEdit, ButtonDelete, DepartementSelect, DepartementBadge, ValidatedInput, validationRules,
} from '@components';
import { useUsersStore } from '@stores';
import {
  getCategoriesGestionService, createCategorieService, updateCategorieService, deleteCategorieService,
} from '@/service/documentCategorieService';
import CategorieIcone from '@/components/Documents/CategorieIcone.vue';
import { ICONES, COULEUR_DEFAUT, couleurHex } from '@/service/utils/apparenceCategorie';
import ColorPicker from 'primevue/colorpicker';

const route = useRoute();
const userStore = useUsersStore();

/** Vue globale (super administrateur) : tous les départements ; sinon le seul département courant. */
const estGlobale = computed(() => route.meta.global === true);
const departementCourantId = computed(() => userStore.departementDefaut?.id ?? null);

const isLoading = ref(true);
const hasError = ref(false);
const categories = ref([]);
const departements = ref([]);
const filtreDepartement = ref('all');
const recherche = ref('');

/** Relation sérialisée en IRI ou en objet. */
const idDe = (relation) => {
  if (!relation) return null;
  if (typeof relation === 'string') return Number(relation.split('/').pop());
  return relation.id ?? null;
};

const parId = computed(() => new Map(categories.value.map((c) => [c.id, c])));

/** Catégorie et ses ancêtres, racine en tête (protégé contre les boucles héritées d'une reprise). */
const chaine = (categorie) => {
  const vus = new Set();
  const resultat = [];
  for (let c = categorie; c && !vus.has(c.id); c = parId.value.get(idDe(c.parent))) {
    vus.add(c.id);
    resultat.unshift(c);
  }
  return resultat;
};

const libelleDepartement = (id) => {
  if (!id) return 'Tout l’établissement';
  const departement = departements.value.find((d) => d.id === id);
  return departement?.libelle ?? `Département ${id}`;
};

const anomalie = (categorie) => {
  const parentId = idDe(categorie.parent);
  if (!parentId) return null;
  const parent = parId.value.get(parentId);
  if (!parent) return 'Parent introuvable';
  if (parent.departement && idDe(parent.departement) !== idDe(categorie.departement)) return 'Parent d’un autre département';
  return null;
};

const lignes = computed(() => {
  const texte = recherche.value.trim().toLowerCase();
  return categories.value
    .filter((c) => {
      const departementId = idDe(c.departement);
      if (!estGlobale.value) return departementCourantId.value !== null && departementId === departementCourantId.value;
      if (filtreDepartement.value === 'all') return true;
      return departementId === filtreDepartement.value;
    })
    .map((c) => ({
      ...c,
      chemin: chaine(c).map((a) => a.libelle).join(' / '),
      departementLibelle: libelleDepartement(idDe(c.departement)),
      departementObjet: idDe(c.departement)
        ? departements.value.find((d) => d.id === idDe(c.departement)) ?? { libelle: libelleDepartement(idDe(c.departement)) }
        : null,
      anomalie: anomalie(c),
    }))
    .filter((c) => !texte || c.chemin.toLowerCase().includes(texte))
    .sort((a, b) => a.chemin.localeCompare(b.chemin, 'fr'));
});

const charger = async () => {
  isLoading.value = true;
  hasError.value = false;
  try {
    categories.value = await getCategoriesGestionService();
  } catch (error) {
    console.error('Erreur chargement des catégories de documents:', error);
    hasError.value = true;
  } finally {
    isLoading.value = false;
  }
};

watch([estGlobale, departementCourantId], charger, { immediate: true });

// ---------- Formulaire ----------
const dialogue = ref(false);
const enregistrement = ref(false);
const formulaire = ref({});
const erreurs = ref({});

const valider = (champ, resultat) => { erreurs.value[champ] = !resultat.isValid; };
const invalide = computed(() => !formulaire.value.libelle?.trim() || Object.values(erreurs.value).some(Boolean));

const optionsDepartement = computed(() => [
  { label: 'Tout l’établissement', value: null },
  ...departements.value.map((d) => ({ label: d.libelle, value: d.id })),
]);

/** Ni elle-même, ni une descendante, ni une catégorie d'un autre département. */
const optionsParent = computed(() => categories.value
  .filter((c) => !chaine(c).some((a) => a.id === formulaire.value.id))
  .filter((c) => !c.departement || idDe(c.departement) === formulaire.value.departement)
  .filter((c) => !formulaire.value.partageInstance || c.partageInstance)
  .map((c) => ({ label: chaine(c).map((a) => a.libelle).join(' / '), value: c.id }))
  .sort((a, b) => a.label.localeCompare(b.label, 'fr')));

const ouvrir = (categorie = null) => {
  erreurs.value = {};
  const filtre = filtreDepartement.value === 'all' ? null : filtreDepartement.value;
  formulaire.value = {
    id: categorie?.id ?? null,
    libelle: categorie?.libelle ?? '',
    icon: categorie?.icon ?? 'pi pi-folder',
    color: categorie ? couleurHex(categorie.color) : COULEUR_DEFAUT,
    parent: idDe(categorie?.parent),
    departement: categorie ? idDe(categorie.departement) : (estGlobale.value ? filtre : departementCourantId.value),
    partageInstance: categorie?.partageInstance ?? false,
  };
  dialogue.value = true;
};

/** ColorPicker manipule « 1a3a5c » ; l'API enregistre « #1a3a5c ». */
const couleurSansDiese = computed({
  get: () => couleurHex(formulaire.value.color).slice(1),
  set: (valeur) => { formulaire.value.color = `#${valeur}`; },
});

const changerDepartement = (valeur) => {
  formulaire.value.departement = valeur;
  if (!optionsParent.value.some((o) => o.value === formulaire.value.parent)) formulaire.value.parent = null;
};

const enregistrer = async () => {
  if (invalide.value) return;
  enregistrement.value = true;
  const { id, libelle, icon, color, parent, departement, partageInstance } = formulaire.value;
  const data = {
    libelle: libelle.trim(),
    icon,
    color,
    parent: parent ? `/api/document_categories/${parent}` : null,
    departement: departement ? `/api/structure_departements/${departement}` : null,
    ...(estGlobale.value ? { partageInstance } : {}),
  };
  try {
    if (id) await updateCategorieService(id, data);
    else await createCategorieService(data);
    dialogue.value = false;
    await charger();
  } catch (error) {
    // Toast d'erreur affiché par apiCall.
    console.error('Erreur enregistrement de la catégorie:', error);
  } finally {
    enregistrement.value = false;
  }
};

const supprimer = async (categorie) => {
  try {
    await deleteCategorieService(categorie.id);
    await charger();
  } catch (error) {
    // Toast d'erreur affiché par apiCall.
    console.error('Erreur suppression de la catégorie:', error);
  }
};

const messageSuppression = (categorie) =>
  `Supprimer « ${categorie.libelle} » ? Ses documents sont conservés sans catégorie et ses sous-catégories remontent à la racine.`;
</script>

<template>
  <HeaderComponent
    icon="pi pi-folder-open"
    color="blue"
    :titre="estGlobale ? 'Toutes les catégories de documents' : 'Catégories de documents'"
    :description="estGlobale
      ? 'Catégories de tous les départements et de l’établissement courant.'
      : 'Catégories propres au département courant.'"
  >
    <template #actions>
      <ActionButtonVertical
        icon="pi pi-plus"
        label="Nouvelle catégorie"
        severity="primary"
        :disabled="!estGlobale && !departementCourantId"
        @click="ouvrir()"
      />
    </template>
  </HeaderComponent>

  <Card>
    <div class="flex flex-col sm:flex-row gap-3 mb-4">
      <InputText v-model="recherche" placeholder="Rechercher une catégorie" aria-label="Rechercher une catégorie" class="sm:w-80" />
      <DepartementSelect
        v-if="estGlobale"
        v-model="filtreDepartement"
        include-all
        include-global
        global-label="Tout l’établissement (sans département)"
        aria-label="Filtrer par département"
        class="sm:w-80"
        @loaded="departements = $event"
      />
    </div>

    <ErrorState v-if="hasError" />
    <ListSkeleton v-else-if="isLoading" :count="5" />
    <DataTable v-else :value="lignes" data-key="id" striped-rows paginator :rows="20" :rows-per-page-options="[20, 50, 100]">
      <template #empty>
        <EmptyState compact title="Aucune catégorie." icon="pi pi-folder" />
      </template>

      <Column header="Catégorie">
        <template #body="{ data }">
          <div class="flex items-center gap-2 flex-wrap">
            <CategorieIcone :icon="data.icon" :color="data.color" />
            <span class="font-semibold">{{ data.chemin }}</span>
            <Tag v-if="data.partageInstance" severity="info" value="Partagée" />
            <Tag v-if="data.isSystem" severity="secondary" value="Système" />
            <Tag v-if="data.anomalie" severity="warn" :value="data.anomalie" />
          </div>
        </template>
      </Column>
      <Column v-if="estGlobale" field="departementLibelle" header="Département" sortable>
        <template #body="{ data }">
          <DepartementBadge :departement="data.departementObjet" />
        </template>
      </Column>
      <Column field="documentCount" header="Documents" />
      <Column header="Actions">
        <template #body="{ data }">
          <div class="flex items-center justify-end gap-1">
            <ButtonEdit tooltip="Modifier la catégorie" @click="ouvrir(data)" />
            <ButtonDelete tooltip="Supprimer la catégorie" :message="messageSuppression(data)" @confirm-delete="supprimer(data)" />
          </div>
        </template>
      </Column>
    </DataTable>
  </Card>

  <Dialog v-model:visible="dialogue" modal :header="formulaire.id ? 'Modifier la catégorie' : 'Nouvelle catégorie'" class="w-full max-w-lg">
    <form @submit.prevent="enregistrer">
      <ValidatedInput
        v-model="formulaire.libelle"
        name="libelle"
        label="Libellé"
        :rules="[validationRules.required]"
        @validation="result => valider('libelle', result)"
      />
      <fieldset class="mb-4">
        <legend class="mb-2 font-medium">Icône</legend>
        <div class="flex flex-wrap gap-2">
          <Button
            v-for="icone in ICONES"
            :key="icone.value"
            v-tooltip.bottom="icone.libelle"
            type="button"
            :aria-label="icone.libelle"
            :aria-pressed="formulaire.icon === icone.value"
            :severity="formulaire.icon === icone.value ? 'primary' : 'secondary'"
            :outlined="formulaire.icon !== icone.value"
            :icon="icone.value"
            @click="formulaire.icon = icone.value"
          />
        </div>
      </fieldset>
      <div class="mb-4 flex items-center gap-3">
        <label for="categorie-couleur" class="font-medium">Couleur</label>
        <ColorPicker v-model="couleurSansDiese" input-id="categorie-couleur" />
        <span class="text-sm text-muted-color">{{ formulaire.color }}</span>
        <CategorieIcone :icon="formulaire.icon" :color="formulaire.color" class="text-2xl" />
      </div>
      <ValidatedInput
        v-if="estGlobale"
        :model-value="formulaire.departement"
        name="departement"
        label="Département"
        type="select"
        :options="optionsDepartement"
        @update:model-value="changerDepartement"
      />
      <ValidatedInput
        v-model="formulaire.parent"
        name="parent"
        label="Catégorie parente"
        type="select"
        placeholder="Aucune (racine)"
        :options="optionsParent"
        show-clear
        filter
      />
      <ValidatedInput
        v-if="estGlobale"
        v-model="formulaire.partageInstance"
        name="partageInstance"
        label="Partagée avec toute l’instance"
        type="toggle"
      />
      <div class="flex justify-end gap-2">
        <Button type="button" label="Annuler" severity="secondary" outlined @click="dialogue = false" />
        <Button type="submit" label="Enregistrer" icon="pi pi-check" :loading="enregistrement" :disabled="invalide" />
      </div>
    </form>
  </Dialog>
</template>
