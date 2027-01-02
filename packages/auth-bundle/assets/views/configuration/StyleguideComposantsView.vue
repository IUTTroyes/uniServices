<script setup>
import { computed, ref } from 'vue';
import Select from 'primevue/select';
import ToggleSwitch from 'primevue/toggleswitch';
import { Card, DateRangeInput, DepartementBadge, DepartementSelect, HeaderComponent, PersonnelSelect } from '@components';
import { useUsersStore } from '@stores';

const userStore = useUsersStore();

// PersonnelSelect
const perimetre = ref('departement');
const categorie = ref('tous');
const multiple = ref(false);
const inclureMoi = ref(true);
const personne = ref(null);
const personnes = ref([]);
const basculerMultiple = () => { personne.value = null; personnes.value = []; };

const codePersonnel = computed(() => {
  const attributs = ['v-model="responsable"'];
  if (perimetre.value !== 'departement') attributs.push(`perimetre="${perimetre.value}"`);
  if (categorie.value !== 'tous') attributs.push(`categorie="${categorie.value}"`);
  if (multiple.value) attributs.push('multiple');
  if (inclureMoi.value) attributs.push('inclure-moi');
  return `<PersonnelSelect\n  ${attributs.join('\n  ')}\n/>`;
});

// DepartementSelect, DepartementBadge, DateRangeInput
const departement = ref(null);
const plage = ref({ debut: '', fin: '' });

const proprietes = {
  personnel: [
    ['v-model', 'IRI ou identifiant ; tableau avec multiple', 'null'],
    ['perimetre', "'departement' ou 'tous' (établissement, dans la limite des droits)", "'departement'"],
    ['departement', 'Identifiant du département ; sinon celui du bandeau', 'null'],
    ['categorie', "'tous', 'enseignant' ou 'biatss'", "'tous'"],
    ['multiple', 'Sélection de plusieurs personnes', 'false'],
    ['inclure-moi', 'Propose la personne connectée même hors du périmètre', 'false'],
    ['personnels', 'Liste fournie par le parent : aucun chargement de liste', 'null'],
    ['option-value', "'iri' ou 'id'", "'iri'"],
    ['show-clear, filter, disabled, invalid, input-id, placeholder, aria-label', 'Comportements PrimeVue', '—'],
    ['@change, @loaded, @error', 'Choix, liste chargée, échec du chargement', '—'],
  ],
  departement: [
    ['v-model', 'Identifiant, IRI ou objet selon option-value', 'null'],
    ['departements, source', "Liste fournie, ou chargée ('all', 'user', 'administration')", "null, 'all'"],
    ['include-all, include-global', 'Ajoute « Tous les départements » ou l’établissement', 'false'],
  ],
  plage: [
    ['v-model:start, v-model:end', "Chaînes 'AAAA-MM-JJ'", "''"],
    ['required, allow-same-day', 'Dates obligatoires ; plage d’un jour autorisée', 'false'],
    ['min, max', 'Bornes de la plage', "''"],
  ],
};
</script>

<template>
  <div class="space-y-6">
    <HeaderComponent
      titre="Composants métier"
      description="Des composants PrimeVue préconfigurés : ils chargent leurs données et évitent de réécrire la même chose d’un écran à l’autre."
      icon="pi pi-box"
      show-back
      back-url="/configuration/styleguide"
    />

    <Card title="PersonnelSelect">
      <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="flex flex-col gap-3">
          <label class="text-sm font-semibold" for="sg-personnel">Aperçu</label>
          <PersonnelSelect
            v-if="multiple"
            v-model="personnes"
            input-id="sg-personnel"
            multiple
            :perimetre="perimetre"
            :categorie="categorie"
            :inclure-moi="inclureMoi"
          />
          <PersonnelSelect
            v-else
            v-model="personne"
            input-id="sg-personnel"
            show-clear
            :perimetre="perimetre"
            :categorie="categorie"
            :inclure-moi="inclureMoi"
          />
          <p class="text-xs text-muted-color">
            Périmètre départemental : {{ userStore.departementDefaut?.libelle || 'aucun département sélectionné' }}.
          </p>
          <pre class="bg-slate-950 text-slate-200 p-4 rounded-xl overflow-x-auto text-xs"><code>{{ codePersonnel }}</code></pre>
        </div>
        <div class="flex flex-col gap-3">
          <label class="text-sm font-semibold" for="sg-perimetre">Périmètre</label>
          <Select v-model="perimetre" input-id="sg-perimetre" option-label="label" option-value="value"
            :options="[{ label: 'Département', value: 'departement' }, { label: 'Établissement', value: 'tous' }]" />
          <label class="text-sm font-semibold" for="sg-categorie">Catégorie</label>
          <Select v-model="categorie" input-id="sg-categorie" option-label="label" option-value="value"
            :options="[{ label: 'Tous', value: 'tous' }, { label: 'Enseignants', value: 'enseignant' }, { label: 'BIATSS', value: 'biatss' }]" />
          <div class="flex items-center gap-2">
            <ToggleSwitch v-model="multiple" input-id="sg-multiple" @change="basculerMultiple" />
            <label for="sg-multiple" class="text-sm">Sélection multiple</label>
          </div>
          <div class="flex items-center gap-2">
            <ToggleSwitch v-model="inclureMoi" input-id="sg-moi" />
            <label for="sg-moi" class="text-sm">Me proposer hors périmètre</label>
          </div>
        </div>
      </div>
    </Card>

    <Card title="DepartementSelect et DepartementBadge">
      <div class="flex flex-wrap items-center gap-4">
        <DepartementSelect v-model="departement" aria-label="Département" option-value="object" include-all class="w-72" />
        <DepartementBadge :departement="departement && departement !== 'all' ? departement : null" empty-label="Tout l’établissement" />
      </div>
    </Card>

    <Card title="DateRangeInput">
      <div class="max-w-xl">
        <DateRangeInput v-model:start="plage.debut" v-model:end="plage.fin" name="sg-plage" required />
      </div>
    </Card>

    <Card v-for="(lignes, cle) in proprietes" :key="cle"
      :title="`Paramètres de ${{ personnel: 'PersonnelSelect', departement: 'DepartementSelect', plage: 'DateRangeInput' }[cle]}`">
      <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse text-sm">
          <thead>
            <tr class="border-b border-slate-200 dark:border-slate-700">
              <th scope="col" class="py-2 px-3">Paramètre</th>
              <th scope="col" class="py-2 px-3">Rôle</th>
              <th scope="col" class="py-2 px-3">Défaut</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
            <tr v-for="[nom, role, defaut] in lignes" :key="nom">
              <td class="py-2 px-3 font-mono text-xs">{{ nom }}</td>
              <td class="py-2 px-3">{{ role }}</td>
              <td class="py-2 px-3 font-mono text-xs">{{ defaut }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </Card>
  </div>
</template>
