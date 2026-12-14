<script setup>
import { computed, onMounted } from 'vue';
import { useSecurity } from '@stores';
import { etablissementSelectionne } from '@helpers/contexteEtablissement';
import StructureDepartementSelect from '../Structure/DepartementSelect.vue';

const security = useSecurity();
const departements = computed(() => security.departments.filter(departement => departement.actif !== false));
const selection = computed(() => departements.value.find(departement =>
  String(departement.id) === String(security.currentDepartment?.id)
)?.id ?? null);
const normalizeColor = (color) => {
  if (!color || typeof color !== 'string') return '#3b82f6';
  const trimmed = color.trim();
  if (!trimmed) return '#3b82f6';
  return /^[0-9a-fA-F]{3,8}$/.test(trimmed) ? `#${trimmed}` : trimmed;
};

const singleDepartmentColor = computed(() => normalizeColor(departements.value[0]?.couleur));

const choisir = (id) => {
  if (id === null || id === undefined) return;
  sessionStorage.setItem('uniservices.departement', String(id));
  window.location.reload();
};

onMounted(() => {
  if (selection.value !== null || departements.value.length === 0) return;
  // X-Departement n'est transmis qu'avec un établissement enregistré : attendre qu'EtablissementSelect l'ait fait,
  // sinon le département choisi est ignoré par le serveur et la page se recharge sans fin.
  if (!etablissementSelectionne()) return;
  const id = String(departements.value[0].id);
  // Département déjà transmis mais non retenu par le serveur : ne pas recharger une nouvelle fois.
  if (sessionStorage.getItem('uniservices.departement') === id) return;
  choisir(id);
});
</script>

<template>
  <div v-if="departements.length" class="layout-context-department">
    <span class="layout-context-label">Département</span>
    <StructureDepartementSelect
      v-if="departements.length > 1"
      :model-value="selection"
      :departements="departements"
      :filter="departements.length > 6"
      aria-label="Département actif"
      @change="choisir($event.value)"
    />
    <span v-else class="inline-flex items-center gap-2 font-semibold text-sm">
      <span
        class="w-2.5 h-2.5 rounded-full shrink-0"
        :style="{ backgroundColor: singleDepartmentColor }"
      />
      <span>{{ departements[0].libelle }}</span>
    </span>
  </div>
</template>
