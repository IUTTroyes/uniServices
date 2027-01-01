<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { useRouter, useRoute } from 'vue-router';
import { TopbarComponent, ListSkeleton, ErrorState, HeaderComponent, PermissionGuard } from '@components';
import WidgetCard from '@/components/Dashboard/WidgetCard.vue';
import PortailEspaceSelect from '@/components/Dashboard/PortailEspaceSelect.vue';
import { getApplicationMeta, normalizeAppSlug } from '@utils';
import { tools } from '@config/uniServices.js';
import { getWidgetDataByCodeService } from '@requests';
import { getActualitesService } from '@/service/siteIutService.js';
import { useUsersStore, useAnneeUnivStore, useEtablissementStore, useSecurity } from "@stores";
import Tag from 'primevue/tag';
import { usePortailDashboardStore } from "@/stores/portailDashboardStore.js";
import { formatDateLong } from "@helpers/date";
import { estInstalle } from "@utils/distribution";
import { hasPermission } from "@utils/permissions";

const router = useRouter();
const route = useRoute();
const userStore = useUsersStore();
const security = useSecurity();
const anneeUnivStore = useAnneeUnivStore();
const date = new Date();
const etablissementStore = useEtablissementStore();
const departementLabel = computed(() => userStore.departementDefaut?.libelle || 'votre département');
const portail = usePortailDashboardStore();
const espaceLabel = computed(() => portail.espace?.libelle || departementLabel.value);

defineProps({
  appName: {
    type: String,
    required: true,
  },
  logoUrl: {
    type: String,
    required: false,
    default: '',
  },
});

const peutGererFormations = computed(() => estInstalle('formation') && hasPermission('canViewAdministration'));

const bundleColorClasses = {
  violet: 'border-violet-400 hover:bg-violet-400/10',
  teal: 'border-teal-400 hover:bg-teal-400/10',
  green: 'border-green-400 hover:bg-green-400/10',
  blue: 'border-blue-400 hover:bg-blue-400/10',
  orange: 'border-orange-400 hover:bg-orange-400/10',
  lime: 'border-lime-400 hover:bg-lime-400/10',
  yellow: 'border-yellow-400 hover:bg-yellow-400/10',
  rose: 'border-rose-400 hover:bg-rose-400/10',
};

const activatedBundles = computed(() => {
  const userApps = (userStore.applications || []).map(normalizeAppSlug);
  return (tools || [])
    .filter((bundle) => {
      const slug = normalizeAppSlug(bundle.urlSlug || bundle.name);
      return userApps.includes(slug);
    })
    .map((bundle) => ({ ...bundle, meta: getApplicationMeta(bundle.urlSlug) }))
    .sort((a, b) => Number(b.urlSlug === 'intranet') - Number(a.urlSlug === 'intranet'));
});
const isLoadingBundles = ref(false);
const widgets = ref([]);
const isLoadingWidgets = ref(false);
const hasErrorBundles = ref(false);
const hasErrorWidgets = ref(false);
const widgetData = ref({});
const selectedAnneeUniversitaireId = computed(() => anneeUnivStore.selectedAnneeUniv?.id ?? null);
const etablissement = ref([]);

onMounted(async () => {
  isLoadingBundles.value = true;
  try {
    await userStore.getUser(true);
    etablissement.value = await etablissementStore.etablissement;
    await getWidgets();
  } catch (error) {
    console.error(error);
    hasErrorBundles.value = true;
  } finally {
    isLoadingBundles.value = false;
  }
});

// Disposition affichée : widgets dans l'ordre, avec leur taille. Chaque modification enregistre la liste entière.
const enregistrerDisposition = async (liste) => {
  liste.forEach((item, position) => { item.position = position; });
  widgets.value = liste;
  try {
    await portail.enregistrer(liste, false);
  } catch (error) {
    console.error(error);
    await getWidgets();
  }
};

const updateWidgetSpan = async (widget, spanType, newValue) => {
  // colSpan : de 1 à 4 (largeur de la grille) ; rowSpan : au moins 1
  const value = spanType === 'colSpan' ? Math.min(4, Math.max(1, newValue)) : Math.max(1, newValue);
  await enregistrerDisposition(widgets.value.map(item => (item.code === widget.code ? { ...item, [spanType]: value } : item)));
};

const toggleWidget = async (widget) => {
  await enregistrerDisposition(widgets.value.filter(item => item.code !== widget.code));
};

const moveWidget = async (widget, direction) => {
  const sorted = [...widgets.value].sort((a, b) => a.position - b.position);
  const index = sorted.findIndex((item) => item.code === widget.code);
  const targetIndex = index + direction;
  if (index === -1 || targetIndex < 0 || targetIndex >= sorted.length) return;
  const [movedWidget] = sorted.splice(index, 1);
  sorted.splice(targetIndex, 0, movedWidget);
  await enregistrerDisposition(sorted);
};

const loadWidgetData = async (code) => {
  try {
    widgetData.value[code] = await getWidgetDataByCodeService(code, portail.params);
  } catch(error) {
    console.error(error)
  }
};

const getWidgets = async () => {
  isLoadingWidgets.value = true;
  hasErrorWidgets.value = false;
  try {
    widgetData.value = {};
    widgets.value = [...await portail.chargerAffiches()];
    await Promise.all(widgets.value.map(({ code }) => loadWidgetData(code)));
  } catch (error) {
    console.error(error);
    hasErrorWidgets.value = true;
  } finally {
    isLoadingWidgets.value = false;
  }
};

// Recharger les widgets quand on revient de la page de configuration
watch(() => route.path, async (newPath, oldPath) => {
  if (oldPath?.includes('/portail/widgets') && !newPath.includes('/portail/widgets')) {
    isLoadingWidgets.value = true;
    try {
      await getWidgets();
    } finally {
      isLoadingWidgets.value = false;
    }
  }
});
</script>

<template>
  <main class="portal-page">
    <TopbarComponent :app-name :logo-url/>

    <RouterView class="mx-4 lg:mx-10"/>
    <div v-if="!route.path.includes('/portail/widgets')" class="px-4 lg:px-10">
      <!-- Colonne des applications en rem : elle s’élargit avec la taille du texte choisie. -->
      <div class="grid grid-cols-1 lg:grid-cols-[minmax(13rem,1fr)_5fr] gap-4">
        <aside class="min-w-0 portal-column pb-8">
          <div class="card card-body h-full overflow-y-auto flex flex-col">
            <div class="flex flex-col gap-4">
              <div class="flex items-center justify-between gap-3">
                <h2 id="portail-applications-title" class="m-0! text-base! font-semibold">Vos applications pour ce département</h2>
              </div>
              <p class="m-0! text-sm text-muted-color">Les applications disponibles dépendent de vos droits dans le département {{ departementLabel }}.</p>
              <ListSkeleton v-if="isLoadingBundles"/>
              <ErrorState v-else-if="hasErrorBundles" compact :show-navigation="false" message="Impossible de charger vos applications."/>
              <nav v-else-if="activatedBundles.length" aria-labelledby="portail-applications-title" class="flex flex-col gap-3">
                <a
                    v-for="bundle in activatedBundles"
                    :key="bundle.urlSlug"
                    :href="bundle.url"
                    :class="[
                      'flex items-center gap-3 p-1.5 border rounded-md transition-colors duration-200',
                      bundleColorClasses[bundle.color] ?? 'border-surface-300 hover:bg-surface-300/20]',
                    ]"
                >
                  <span class="flex items-center justify-center shrink-0 w-10 h-10 border rounded-md text-lg" :class="bundle.meta.iconBgClasses" aria-hidden="true">
                    <i :class="bundle.icon || 'pi pi-th-large'" />
                  </span>
                  <span class="flex flex-col gap-1 min-w-0">
                    <span class="font-semibold text-sm">{{ bundle.name }}</span>
                    <Tag v-if="security.isPackageDesactive(bundle.urlSlug)" value="Désactivé" severity="secondary" class="self-start text-[10px]"
                      v-tooltip.bottom="'Module désactivé : visible car vous êtes super administrateur'" />
                  </span>
                  <i class="pi pi-arrow-right ml-auto shrink-0 text-muted-color text-xs" aria-hidden="true" />
                </a>

                <div v-if="hasPermission('canAccessConfiguration')" class="flex flex-col gap-4">
                  <a @click="router.push('/configuration')" class="flex items-center gap-3 p-1.5 border rounded-md transition-colors duration-200 hover:bg-surface-400/20 hover:cursor-pointer">
              <span class="flex items-center justify-center shrink-0 w-10 h-10 border rounded-md text-lg bg-surface-100 text-surface-800" aria-hidden="true">
                <i class="pi pi-cog" />
                </span>
                    <span class="flex flex-col gap-1 min-w-0">
                <span class="font-semibold text-sm">Configuration</span>
              </span>
                    <i class="pi pi-arrow-right ml-auto shrink-0 text-muted text-xs" aria-hidden="true" />
                  </a>
                </div>
                <PermissionGuard v-else permission="canManageStructureMembers">
                  <a @click="router.push('/auth/configuration/ma-structure')" class="flex items-center gap-3 p-1.5 border rounded-md transition-colors duration-200 hover:bg-surface-400/20 hover:cursor-pointer">
                    <span class="flex items-center justify-center shrink-0 w-10 h-10 border rounded-md text-lg bg-surface-100 text-surface-800" aria-hidden="true">
                      <i class="pi pi-sitemap" />
                    </span>
                    <span class="flex flex-col gap-1 min-w-0">
                      <span class="font-semibold text-sm">Ma structure</span>
                    </span>
                    <i class="pi pi-arrow-right ml-auto shrink-0 text-muted text-xs" aria-hidden="true" />
                  </a>
                </PermissionGuard>
              </nav>
              <Message v-else severity="info">
                Aucune application accessible dans le département {{ departementLabel }}. Contactez votre administrateur pour faire vérifier vos accès.
              </Message>
              <!-- Accès selon le rôle, indépendamment des paquets activés. -->
              <router-link v-if="peutGererFormations" to="/formation" class="flex items-center gap-3 p-1.5 border rounded-md transition-colors duration-200 hover:bg-surface-400/20">
                <span class="flex items-center justify-center shrink-0 w-10 h-10 border rounded-md text-lg bg-surface-100 text-surface-800" aria-hidden="true">
                  <i class="pi pi-sitemap" />
                </span>
                <span class="font-semibold text-sm">Formations</span>
                <i class="pi pi-arrow-right ml-auto shrink-0 text-muted-color text-xs" aria-hidden="true" />
              </router-link>
            </div>
          </div>
        </aside>

        <section class="min-w-0 portal-column pb-8">
          <div class="h-full overflow-y-auto">
            <HeaderComponent
                icon="pi pi-home"
                :titre="`Espace ${espaceLabel}`"
                description="Accédez à vos applications et personnalisez votre tableau de bord"
            />
            <div v-if="!userStore.isLoading" class="flex items-center justify-between mb-4">
              <div class="flex items-center">
                <div class="w-20 h-20 bg-primary-400 rounded-full flex items-center justify-center shrink-0">
                  <template v-if="userStore.userPhoto">
                    <img :src="userStore.userPhoto" alt="photo de profil" class="rounded-full" />
                  </template>
                  <template v-else>
                    <span class="text-gray-700 text-xl">{{ initiales }}</span>
                  </template>
                </div>
                <div class="ml-4">
                  <h2 class="text-2xl! mb-0! font-bold flex items-center gap-2">
                    <span class="font-light">Bonjour,</span> {{ userStore.user.prenom }}
                  </h2>
                  <small class="text-gray-500">{{ formatDateLong(date) }}</small>
                </div>
              </div>
              <div class="card flex justify-between items-center gap-6 m-0! p-4!">
                <div>
                  <div class="text-xl font-semibold">Mon dashboard</div>
                  <div class="text-sm text-color-secondary">Personnalisez vos widgets.</div>
                  <PortailEspaceSelect class="mt-2" @change="getWidgets"/>
                </div>
                <Button icon="pi pi-cog" label="Configurer" size="small" @click="router.push({name: 'PortailDashboardWidgetsConfig', params: {bundle: 'portail'}})"/>
              </div>
            </div>
            <ListSkeleton v-if="isLoadingWidgets"/>
            <ErrorState v-else-if="hasErrorWidgets" compact :show-navigation="false" message="Impossible de charger vos widgets."/>
            <div v-else class="dashboard-grid">
              <WidgetCard
                  v-for="widget in widgets"
                  :key="widget.code"
                  :widget="widget"
                  :data="widgetData[widget.code]"
                  :first="widget.position == 0 ? true : false"
                  :last="widget.position == widgets.length - 1 ? true : false"
                  @move="moveWidget"
                  @updateSpan="updateWidgetSpan"
                  @toggle="toggleWidget"
                  :is-portail = true
              />
            </div>

            <div class="flex justify-between mt-4 gap-4">
              <div class="card w-2/3">
                <header class="card-header flex justify-between items-center w-full">
                  <div class="flex flex-col items-start">
                    <h2 class="m-0! text-xl!">
                      <i class="pi pi-link text-primary"></i> Liens utiles
                    </h2>
                  </div>
                  <PermissionGuard permission="isSuperAdmin">
                    <Button severity="primary" size="small" icon="pi pi-pencil" label="Modifier"/>
                  </PermissionGuard>
                </header>
                <div class="card-body flex items-start justify-around gap-4">
                  <div class="w-full flex flex-col items-center justify-center bg-surface-200/20 rounded-md p-2">
                    <i class="pi pi-book text-2xl! text-primary"></i>
                    <div class="font-bold">Documentation</div>
                    <Button severity="primary" size="small" icon="pi pi-external-link" label="Accéder"/>
                  </div>
                  <div class="w-full flex flex-col items-center justify-center bg-surface-200/20 rounded-md p-2">
                    <i class="pi pi-crown text-2xl! text-primary"></i>
                    <div class="font-bold">Site de l'URCA</div>
                    <Button severity="primary" size="small" icon="pi pi-external-link" label="Accéder"/>
                  </div>
                  <div class="w-full flex flex-col items-center justify-center bg-surface-200/20 rounded-md p-2">
                    <i class="pi pi-building-columns text-2xl! text-primary"></i>
                    <div class="font-bold">Site de l'IUT</div>
                    <Button severity="primary" size="small" icon="pi pi-external-link" label="Accéder"/>
                  </div>
                </div>
              </div>
              <div class="card w-1/3">
                <header class="card-header flex justify-between items-center w-full">
                  <div class="flex flex-col items-start">
                    <h2 class="m-0! text-xl!"><i class="pi pi-users text-primary"></i> Contacts</h2>
                  </div>
                  <Button severity="primary" size="small" icon="pi pi-plus" label="Voir plus"/>
                </header>
                <div class="card-body flex items-start justify-around gap-4">
                  <div class="w-full flex flex-col items-center justify-center">
                    <p class="uppercase text-xs font-bold mb-0! text-muted-color">département</p>
                    <div class="font-bold">Chef de département</div>
                    <div>
                      JOHN DOE
                    </div>
                    <div class="text-sm text-muted-color">
                      john.doe@univ-reims.fr
                    </div>
                  </div>
                  <div class="w-full flex flex-col items-center justify-center">
                    <p class="uppercase text-xs font-bold mb-0! text-muted-color">département</p>
                    <div class="font-bold">Support administratif</div>
                    <div>
                      JOHN DOE
                    </div>
                    <div class="text-sm text-muted-color">
                      john.doe@univ-reims.fr
                    </div>
                  </div>
                  <div class="w-full flex flex-col items-center justify-center">
                    <p class="uppercase text-xs font-bold mb-0! text-muted-color">établissement</p>
                    <div class="font-bold">Support technique</div>
                    <div>
                      CYNDEL HEROLT
                    </div>
                    <div class="text-sm text-muted-color">
                      cyndel.herolt@univ-reims.fr
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </section>
      </div>
    </div>
  </main>
</template>

<style scoped>
.portal-page {
  padding-top: calc(var(--layout-header-height, 4rem) + 2rem);
}

@media (min-width: 1024px) {
  .portal-column {
    height: calc(100dvh - var(--layout-header-height, 4rem) - 2rem);
  }
}

.dashboard-grid {
  display: grid;
  grid-template-columns: repeat(4, 1fr);
  grid-auto-rows: 1fr;
  gap: 1rem;
  overflow-y: auto;
}
</style>
