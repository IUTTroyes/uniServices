<script setup>
import { computed, ref, watch } from 'vue';
import Select from 'primevue/select';
import MultiSelect from 'primevue/multiselect';
import { getPersonnelService, getPersonnelsService } from '@requests/user_services/personnelService';
import { useUsersStore } from '@stores';

const props = defineProps({
  // IRI ou identifiant (selon optionValue) ; tableau avec `multiple`.
  modelValue: { type: [String, Number, Array], default: null },
  multiple: { type: Boolean, default: false },
  // 'departement' : les personnels d'un département ; 'tous' : tout ce que le serveur laisse voir (l'établissement).
  perimetre: { type: String, default: 'departement', validator: (v) => ['departement', 'tous'].includes(v) },
  // Département visé ; à défaut, celui sélectionné dans le bandeau.
  departement: { type: [Number, String], default: null },
  categorie: { type: String, default: 'tous', validator: (v) => ['tous', 'enseignant', 'biatss'].includes(v) },
  // Liste fournie par le parent : aucun chargement de liste.
  personnels: { type: Array, default: null },
  optionValue: { type: String, default: 'iri', validator: (v) => ['iri', 'id'].includes(v) },
  // Propose la personne connectée même hors du périmètre.
  inclureMoi: { type: Boolean, default: false },
  placeholder: { type: String, default: '' },
  showClear: { type: Boolean, default: false },
  filter: { type: Boolean, default: true },
  disabled: { type: Boolean, default: false },
  invalid: { type: Boolean, default: false },
  inputId: { type: String, default: undefined },
  ariaLabel: { type: String, default: undefined },
});

const emit = defineEmits(['update:modelValue', 'change', 'loaded', 'error']);

const charges = ref([]);
const horsListe = ref([]);
const chargement = ref(false);
const enErreur = ref(false);

const moi = () => {
  try {
    return useUsersStore();
  } catch {
    return null;
  }
};

const departementVise = computed(() => (props.perimetre === 'tous' ? null : props.departement ?? moi()?.departementDefaut?.id ?? null));
const identifiant = (valeur) => Number(String(valeur).split('/').pop());
const versOption = (p) => {
  const id = p.id ?? identifiant(p['@id']);
  const iri = p['@id'] ?? `/api/personnels/${id}`;
  return {
    value: props.optionValue === 'id' ? id : iri,
    label: `${p.prenom ?? ''} ${p.nom ?? ''}`.trim() || `Personnel ${id}`,
    tri: `${p.nom ?? ''} ${p.prenom ?? ''}`,
  };
};

const options = computed(() => {
  const liste = new Map();
  const ajouter = (p) => {
    if (!p) return;
    const option = versOption(p);
    if (!liste.has(option.value)) liste.set(option.value, option);
  };
  (props.personnels ?? charges.value).forEach(ajouter);
  if (props.inclureMoi) ajouter(moi()?.user);
  horsListe.value.forEach(ajouter);
  return [...liste.values()].sort((a, b) => a.tri.localeCompare(b.tri, 'fr'));
});

let demande = 0;
const charger = async () => {
  if (props.personnels !== null) return;
  const numero = ++demande;
  charges.value = [];
  enErreur.value = false;
  // Périmètre départemental sans département : rien à proposer, surtout pas tout l'établissement.
  if (props.perimetre === 'departement' && !departementVise.value) return;
  chargement.value = true;
  try {
    const params = { pagination: false };
    if (departementVise.value) params.departement = departementVise.value;
    if (props.categorie !== 'tous') params[props.categorie] = true;
    const liste = (await getPersonnelsService(params)) ?? [];
    if (numero !== demande) return;
    charges.value = liste;
    emit('loaded', liste);
  } catch (error) {
    if (numero !== demande) return;
    enErreur.value = true;
    emit('error', error);
  } finally {
    if (numero === demande) chargement.value = false;
  }
};

// Une personne déjà choisie reste affichée avec son nom, même hors du périmètre (autre département, départ…).
const completer = async () => {
  if (chargement.value) return;
  const choisis = [props.modelValue].flat().filter((v) => v !== null && v !== undefined && v !== '');
  const manquants = choisis.filter((v) => !options.value.some((o) => o.value === v));
  for (const valeur of manquants) {
    const id = identifiant(valeur);
    let personne;
    try {
      personne = await getPersonnelService(id);
    } catch {
      personne = { id };
    }
    if (!horsListe.value.some((p) => p.id === id)) horsListe.value.push({ ...personne, id });
  }
};

watch([departementVise, () => props.perimetre, () => props.categorie], charger, { immediate: true });
watch([() => props.modelValue, chargement], completer, { immediate: true });

const composant = computed(() => (props.multiple ? MultiSelect : Select));
const message = computed(() => (enErreur.value ? 'Impossible de charger les personnels' : 'Aucun personnel disponible'));
const valeur = computed(() => (props.multiple ? [props.modelValue ?? []].flat() : props.modelValue));
</script>

<template>
  <component
    :is="composant"
    :model-value="valeur"
    :options="options"
    option-label="label"
    option-value="value"
    :placeholder="placeholder || (multiple ? 'Sélectionner des personnels' : 'Sélectionner un personnel')"
    :show-clear="showClear"
    :filter="filter"
    filter-placeholder="Rechercher un personnel..."
    :disabled="disabled"
    :invalid="invalid"
    :loading="chargement"
    :input-id="inputId"
    :aria-label="ariaLabel"
    :empty-message="message"
    empty-filter-message="Aucun personnel trouvé"
    v-bind="multiple ? { display: 'chip', maxSelectedLabels: 3, selectedItemsLabel: '{0} personnes' } : {}"
    fluid
    @update:model-value="(v) => emit('update:modelValue', v)"
    @change="(e) => emit('change', e)"
  />
</template>
