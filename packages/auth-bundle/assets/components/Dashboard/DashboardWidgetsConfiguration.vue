<script setup>
import { computed, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { useConfirm } from 'primevue/useconfirm';
import { usePortailDashboardStore } from '@/stores/portailDashboardStore.js';
import ApplicationBadge from '@components/components/Application/ApplicationBadge.vue';
import PortailEspaceSelect from '@/components/Dashboard/PortailEspaceSelect.vue';

const router = useRouter();
const confirm = useConfirm();
const portail = usePortailDashboardStore();
const widgets = ref([]);
const loading = ref(false);
const saving = ref(false);

const espaceLabel = computed(() => portail.espace?.libelle || 'votre espace');

onMounted(async () => {
  await getBundleWidgets();
});

const getBundleWidgets = async () => {
  loading.value = true;
  try {
    widgets.value = (await portail.chargerDisponibles()).map(widget => ({ ...widget }));
  } catch (error) {
    console.error(error);
  } finally {
    loading.value = false;
  }
};

// Affiche ou masque un widget : un widget affiché rejoint la fin de la disposition.
const updateWidget = async (widget) => {
  saving.value = true;
  try {
    const affiches = widgets.value.filter(item => item.enabled && item.code !== widget.code);
    await portail.enregistrer(widget.enabled ? affiches : [...affiches, widget]);
    await getBundleWidgets();
  } catch (error) {
    console.error(error);
  } finally {
    saving.value = false;
  }
};

const executer = async (action) => {
  saving.value = true;
  try {
    await action();
    await getBundleWidgets();
  } catch (error) {
    console.error(error);
  } finally {
    saving.value = false;
  }
};

const copierVersAutresEspaces = () => {
  confirm.require({
    message: `La disposition de ${espaceLabel.value} remplacera celle de vos ${portail.autresEspaces} autre(s) espace(s). Les widgets non disponibles dans un espace y seront ignorés.`,
    header: 'Appliquer à mes autres espaces',
    icon: 'pi pi-exclamation-triangle',
    rejectProps: { label: 'Annuler', severity: 'secondary', outlined: true },
    acceptProps: { label: 'Appliquer', severity: 'primary' },
    accept: () => executer(() => portail.copierVersAutresEspaces()),
  });
};

const reinitialiser = () => {
  confirm.require({
    message: `Votre disposition de ${espaceLabel.value} sera remplacée par la disposition par défaut.`,
    header: 'Revenir à la disposition par défaut',
    icon: 'pi pi-exclamation-triangle',
    rejectProps: { label: 'Annuler', severity: 'secondary', outlined: true },
    acceptProps: { label: 'Rétablir', severity: 'danger' },
    accept: () => executer(() => portail.reinitialiser()),
  });
};
</script>

<template>
  <div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-4 card card-body">
      <div>
        <div class="text-xl font-semibold">Personnaliser mon Portail</div>
        <div class="text-sm text-color-secondary">Choisissez les widgets de votre Portail pour {{ espaceLabel }}.</div>
        <PortailEspaceSelect class="mt-2" @change="getBundleWidgets"/>
      </div>
      <div class="flex flex-wrap gap-2">
        <Button v-if="portail.autresEspaces > 0" icon="pi pi-clone" label="Appliquer à mes autres espaces" size="small"
                :disabled="saving || loading" @click="copierVersAutresEspaces"/>
        <Button v-if="portail.personnalise" icon="pi pi-replay" label="Disposition par défaut" severity="secondary" size="small"
                :disabled="saving || loading" @click="reinitialiser"/>
        <Button icon="pi pi-chevron-left" label="Retour au Portail" severity="secondary" size="small" @click="router.push({ name: 'portail' })"/>
      </div>
    </div>

    <div v-if="loading" class="card">
      Chargement des widgets...
    </div>

    <div v-else class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">
      <div v-for="widget in widgets" :key="widget.key" class="card">
        <div class="mb-2 flex items-center justify-between gap-2 card-header">
          <div class="flex flex-col">
            <div class="font-semibold">{{ widget.label }}</div>
            <div v-if="widget.bundle" class="mt-1">
              <ApplicationBadge :app="widget.bundle" size="xs" show-dot />
            </div>
          </div>
          <Badge :value="widget.enabled ? 'Actif' : 'Inactif'" :severity="widget.enabled ? 'success' : 'danger'" />
        </div>
        <div class="card-body">
          <div class="mb-4 text-sm text-color-secondary">
            Taille : <strong>{{ widget.colSpan }} × {{ widget.rowSpan }}</strong> (colonnes × lignes)
          </div>

          <Button
              :severity="widget.enabled ? 'danger' : 'primary'"
              :disabled="saving"
              @click="updateWidget(widget)"
          >
            {{ widget.enabled ? 'Masquer' : 'Afficher' }}
          </Button>
        </div>
      </div>
    </div>
  </div>
</template>
