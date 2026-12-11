<script setup>
import { computed, onMounted } from 'vue';
import { useSecurity } from '@stores';
import { etablissementSelectionne } from '@helpers/contexteEtablissement';
import StructureDepartementSelect from '../Structure/DepartementSelect.vue';

const security = useSecurity();
const selection = computed(() => security.currentDepartment?.id ?? null);

const normalizeColor = (color) => {
  if (!color || typeof color !== 'string') return '#3b82f6';
  const trimmed = color.trim();
  if (!trimmed) return '#3b82f6';
  return /^[0-9a-fA-F]{3,8}$/.test(trimmed) ? `#${trimmed}` : trimmed;
};

const singleDepartmentColor = computed(() => normalizeColor(security.departments[0]?.couleur));

const choisir = (id) => {
  if (id === null || id === undefined) return;
  sessionStorage.setItem('uniservices.departement', String(id));
  window.location.reload();
};

onMounted(() => {
  if (security.currentDepartment || security.departments.length === 0) return;
  // X-Departement n'est transmis qu'avec un établissement enregistré : attendre qu'EtablissementSelect l'ait fait,
  // sinon le département choisi est ignoré par le serveur et la page se recharge sans fin.
  if (!etablissementSelectionne()) return;
  const id = String(security.departments[0].id);
  // Département déjà transmis mais non retenu par le serveur : ne pas recharger une nouvelle fois.
  if (sessionStorage.getItem('uniservices.departement') === id) return;
  choisir(id);
});
</script>

<template>
  <div v-if="security.departments.length" class="layout-context-department">
    <span class="layout-context-label">Département</span>
    <StructureDepartementSelect
      v-if="security.departments.length > 1"
      :model-value="selection"
      :departements="security.departments"
      :filter="security.departments.length > 6"
      aria-label="Département actif"
      @change="choisir($event.value)"
    />
    <span v-else class="inline-flex items-center gap-2 font-semibold text-sm">
      <span
        class="w-2.5 h-2.5 rounded-full shrink-0"
        :style="{ backgroundColor: singleDepartmentColor }"
      />
      <span>{{ security.departments[0].libelle }}</span>
    </span>
  </div>
</template>
