<script setup>
import { useLayout } from './composables/layout.js';
import { computed, onMounted, onBeforeUnmount, ref, watch } from 'vue';
import { AVAILABLE_ROLES } from "@utils/permissions";
import Logo from '@components/components/Logo.vue';
import { useUsersStore, useSecurity, useAccessibiliteStore } from "@stores";
import Tag from 'primevue/tag';
import { useRoute, useRouter } from 'vue-router';
import { tools } from '@config/uniServices.js';
import { estInstalle } from '../../../utils/distribution.js';
import noImage from "@images/photos_etudiants/noimage.png";
import { PermissionGuard } from "@components";
import ApplicationBadge from '../Application/ApplicationBadge.vue';
import NotificationBell from './NotificationBell.vue';
import { useNotificationStore } from '@stores/notificationStore';
import RechercheGlobale from '../Recherche/RechercheGlobale.vue';
import DepartementSelect from './DepartementSelect.vue';
import EtablissementSelect from './EtablissementSelect.vue';
import AnneeUniversitaireSelect from './AnneeUniversitaireSelect.vue';
import { normalizeAppSlug } from '@utils';
import { getMessagesNonLusService } from '@requests/messagerieService.js';

const userStore = useUsersStore();
const route = useRoute();
const router = useRouter();

const hasError = ref(false);

const menuOuvert = ref(false);
const boutonMenu = ref(null);
const menuBarre = ref(null);
const fermerMenuAuClicExterieur = event => {
  if (!menuOuvert.value || boutonMenu.value?.contains(event.target) || menuBarre.value?.contains(event.target)) return;
  menuOuvert.value = false;
};
const fermerMenuAvecEchap = event => {
  if (event.key !== 'Escape' || !menuOuvert.value) return;
  menuOuvert.value = false;
  boutonMenu.value?.focus();
};
onMounted(() => {
  document.addEventListener('click', fermerMenuAuClicExterieur);
  document.addEventListener('keydown', fermerMenuAvecEchap);
});
onBeforeUnmount(() => {
  document.removeEventListener('click', fermerMenuAuClicExterieur);
  document.removeEventListener('keydown', fermerMenuAvecEchap);
});
watch(() => route.fullPath, () => { menuOuvert.value = false; });

const header = ref(null);
let headerObserver;
const departementLabel = computed(() => userStore.departementDefaut?.libelle || 'Aucun département sélectionné');
const canChangeDepartement = computed(() => userStore.userType === 'personnels' && userStore.departementsNotDefaut?.length > 0);
const deptItems = computed(() => (Array.isArray(userStore.departements) ? userStore.departements : []).map(departement => ({
  label: departement.libelle,
  icon: departement.id === userStore.departementDefaut?.id ? 'pi pi-check' : 'pi pi-building',
  disabled: departement.id === userStore.departementDefaut?.id,
  command: () => changeDepartement(departement.id)
})));

onMounted(() => {
  // Include wrapped department names when positioning content below the header.
  const updateHeaderHeight = () => {
    document.documentElement.style.setProperty('--layout-header-height', `${header.value.getBoundingClientRect().height}px`);
  };
  updateHeaderHeight();
  headerObserver = new ResizeObserver(updateHeaderHeight);
  headerObserver.observe(header.value);
});
onBeforeUnmount(() => {
  headerObserver?.disconnect();
  document.documentElement.style.removeProperty('--layout-header-height');
});
const selectableRoles = AVAILABLE_ROLES.filter(role => role.role !== 'SUPER_ADMIN');
const selectedRoles = computed({
  get: () => userStore.temporaryRoles ?? [],
  set: roles => userStore.setTemporaryRoles(roles),
});

const unreadMessagesCount = ref(0);
const messagerieInstallee = estInstalle('message');
const notificationStore = useNotificationStore();
const enAttente = computed(() => notificationStore.nonLues > 0 || unreadMessagesCount.value > 0);

const fetchUnreadMessages = async () => {
  if (!userStore.user || !messagerieInstallee) return;
  try {
    const res = await getMessagesNonLusService();
    unreadMessagesCount.value = res?.unreadCount ?? 0;
  } catch (_) {
    // Ignore silensieusement si non authentifié ou indisponible
  }
};

const goToMessages = () => {
  router.push('/message');
};

onMounted(fetchUnreadMessages);

watch(() => userStore.user, fetchUnreadMessages);

const props = defineProps({
  appName: {
    type: String,
    required: true
  },
  logoUrl: {
    type: String,
    required: false
  },
});

const { onMenuToggle, isDarkTheme } = useLayout();
const accessibilite = useAccessibiliteStore();
const toggleDarkMode = () => accessibilite.modifier({ theme: isDarkTheme.value ? 'clair' : 'sombre' });

const rechercheOuverte = ref(false);
// Raccourci affiché selon le système ; Ctrl et Cmd sont acceptés partout.
const raccourciRecherche = /Mac|iPhone|iPad/.test(navigator.userAgent) ? '⌘K' : 'Ctrl+K';

const toolsMenu = ref();
const security = useSecurity();
const profileMenu = ref();
const deptMenu = ref();
const rolesMenu = ref();

const profileItems = ref([
  {
    label: 'Options',
    items: [
      {
        label: 'Profil',
        icon: 'pi pi-user',
        command: () => {
          router.push('/profil');
        }
      },
      {
        label: 'Notifications',
        icon: 'pi pi-bell',
        command: () => {
          router.push('/auth/notifications');
        }
      },
      {
        label: 'Paramètres',
        icon: 'pi pi-cog'
      },
      {
        label: 'Déconnexion',
        icon: 'pi pi-sign-out',
        command: () => {
          localStorage.removeItem('selectedAnneeUniv');
          // Invalide le refresh token et supprime les cookies côté serveur, puis redirige vers la connexion.
          userStore.logout();
        }
      }
    ]
  }
]);

const toggleProfileMenu = (event) => {
  profileMenu.value.toggle(event);
};

const toggleToolsMenu = (event) => {
  toolsMenu.value.toggle(event);
};

const toggleDeptMenu = (event) => {
  deptMenu.value.toggle(event);
};

const toggleRolesMenu = (event) => {
  rolesMenu.value.toggle(event);
};

const changeDepartement = async (departementId) => {
  try {
    await userStore.changeDepartement(departementId);
  } catch (error) {
    hasError.value = true;
    console.error('Error changing department:', error);
  }
};

const initiales = computed(() => {
  if (userStore.user && userStore.user.name) {
    return userStore.user.name.split(' ').map(n => n[0]).join('');
  }
  return '';
});

const isEnabled = (item) => {
  const userApps = (userStore.applications || []).map(normalizeAppSlug);
  const slug = normalizeAppSlug(item.urlSlug || item.name || item);
  return userApps.includes(slug);
};

const activeTools = computed(() => {
  return (tools || []).filter(item => isEnabled(item));
});

// L'accès au simulateur dépend des droits réels, même pendant une simulation vide.
const showRolesMenu = computed(() => userStore.isPersonnel && userStore.rolesActifs.includes('SUPER_ADMIN'));
</script>

<template>
  <header ref="header" class="layout-header">
  <div class="layout-topbar">
    <div class="layout-topbar-logo-container">
      <button v-if="route.name !== 'portail'" class="layout-menu-button layout-topbar-action" aria-label="Menu" @click="onMenuToggle">
        <i class="pi pi-bars"></i>
      </button>

      <router-link to="/" class="layout-topbar-logo">
        <Logo :logo-url="logoUrl" alt="" class="rounded-xl p-2" /> <span class="text-lg">{{ appName }}</span>
      </router-link>
    </div>

    <div v-if="route.name !== 'portail'" class="layout-topbar-search hidden lg:block">
      <button type="button" class="flex w-60 items-center gap-2 rounded-lg border border-surface-300 dark:border-surface-600 bg-transparent px-3 py-2 text-muted-color cursor-pointer"
        aria-haspopup="dialog" :aria-expanded="rechercheOuverte" aria-keyshortcuts="Control+K Meta+K" data-test="ouvrir-recherche" @click="rechercheOuverte = true">
        <i class="pi pi-search" aria-hidden="true"></i>
        <span class="flex-1 text-left">Rechercher</span>
        <kbd class="text-xs" aria-hidden="true">{{ raccourciRecherche }}</kbd>
      </button>
    </div>

    <div class="layout-topbar-actions">
      <button v-if="route.name !== 'portail'" type="button" class="layout-topbar-action lg:hidden!" aria-label="Rechercher"
        aria-haspopup="dialog" :aria-expanded="rechercheOuverte" @click="rechercheOuverte = true">
        <i class="pi pi-search" aria-hidden="true"></i>
      </button>

      <button ref="boutonMenu" class="layout-topbar-menu-button layout-topbar-action relative" type="button"
        :aria-label="enAttente ? 'Autres actions (éléments non lus)' : 'Autres actions'"
        aria-controls="topbar_menu" :aria-expanded="menuOuvert" @click="menuOuvert = !menuOuvert">
        <i class="pi pi-ellipsis-v" aria-hidden="true"></i>
        <!-- Petit écran : la cloche et la messagerie sont repliées dans ce menu. -->
        <b v-if="enAttente" data-test="pastille-menu" aria-hidden="true"
          class="absolute top-1 right-1 h-2.5 w-2.5 rounded-full bg-red-500 pointer-events-none"></b>
      </button>

      <!-- Sur petit écran, le menu reste fermé tant qu'il n'est pas demandé. -->
      <div id="topbar_menu" ref="menuBarre" class="layout-topbar-menu lg:block" :class="menuOuvert ? 'animate-scalein' : 'hidden'">
        <div class="layout-topbar-menu-content">
          <router-link :to="{ name: 'portail' }" v-if="route.name !== 'portail'"
            class="layout-topbar-action layout-topbar-action-text">
            <i class="pi pi-arrow-left text-primary"></i>
            <span>Portail</span>
          </router-link>

          <button v-if="route.name !== 'portail'" type="button" class="layout-topbar-action layout-topbar-action-text"
            @click="toggleToolsMenu" aria-haspopup="true" aria-controls="tools_menu">
            <i class="pi pi-box text-primary"></i>
            <span>Applications</span>
          </button>
          <Menu ref="toolsMenu" id="tools_menu" :model="activeTools" :popup="true">
            <template #item="{ item, props }">
              <a v-if="item.url && isEnabled(item)" :href="item.url" v-ripple v-bind="props.action" class="flex items-center w-full">
                <ApplicationBadge :app="item.urlSlug || item" show-icon full-width />
                <Tag v-if="security.isPackageDesactive(normalizeAppSlug(item.urlSlug || item.name))" value="Désactivé" severity="secondary"
                  class="ml-2 shrink-0 text-[10px]" v-tooltip.left="'Module désactivé : visible car vous êtes super administrateur'" />
              </a>
            </template>
          </Menu>

          <button v-if="showRolesMenu" type="button" class="layout-topbar-action layout-topbar-action-text"
            @click="toggleRolesMenu" aria-haspopup="true" aria-controls="roles_menu">
            <i class="pi pi-shield text-primary"></i>
            <span>{{ userStore.isSimulatingRoles ? `Rôles (${selectedRoles.length})` : 'Rôles' }}</span>
          </button>
          <Popover v-if="showRolesMenu" ref="rolesMenu" id="roles_menu">
            <div class="w-80 max-w-[calc(100vw-3rem)] flex flex-col gap-3">
              <div>
                <p class="m-0! font-semibold">Simuler des rôles</p>
                <p class="mt-1! mb-0! text-sm text-muted-color">Cumulez les fonctions pour vérifier les accès affichés. Les droits enregistrés restent inchangés.</p>
              </div>
              <p class="m-0! text-xs text-muted-color" aria-live="polite">{{ userStore.isSimulatingRoles ? `${selectedRoles.length} rôle(s) simulé(s)` : 'Droits réels du compte actifs' }}</p>
              <div class="max-h-80 overflow-y-auto flex flex-col gap-1" role="group" aria-label="Rôles à simuler">
                <label v-for="role in selectableRoles" :key="role.role" :for="`simulate-${role.role}`" class="flex items-center gap-3 p-2 rounded-lg hover:bg-surface-100 dark:hover:bg-surface-800 cursor-pointer">
                  <!-- Exception ValidatedInput : simulation de rôles dans un menu de la barre. -->
                  <Checkbox v-model="selectedRoles" :input-id="`simulate-${role.role}`" :value="role.role" />
                  <span class="text-sm">{{ role.label }}</span>
                </label>
              </div>
              <p v-if="userStore.isSimulatingRoles && !selectedRoles.length" class="m-0! text-xs text-muted-color">Aucun rôle métier simulé. Le type de compte reste inchangé.</p>
              <Button label="Rétablir mes droits réels" icon="pi pi-refresh" severity="secondary" size="small" :disabled="!userStore.isSimulatingRoles" @click="userStore.clearTemporaryRole()" />
            </div>
          </Popover>

          <button
            v-if="messagerieInstallee"
            type="button"
            class="layout-topbar-action relative"
            @click="goToMessages"
            :aria-label="unreadMessagesCount > 0 ? `Messagerie interne : ${unreadMessagesCount} non lu(s)` : 'Messagerie interne'"
          >
            <i class="pi pi-inbox"></i>
            <!-- <b> et non <span> : la barre du haut masque les <span> de ses boutons. -->
            <b
              v-if="unreadMessagesCount > 0"
              aria-hidden="true"
              class="absolute -top-1 -right-1 bg-red-500 text-white text-[10px] font-bold rounded-full h-4 min-w-4 px-1 flex items-center justify-center pointer-events-none"
            >
              {{ unreadMessagesCount > 99 ? '99+' : unreadMessagesCount }}
            </b>
            <span>Messages</span>
          </button>
          <EtablissementSelect v-if="userStore.userType === 'personnels'" />
      <NotificationBell />
          <button type="button" class="layout-topbar-action" aria-haspopup="dialog" aria-label="Accessibilité"
            v-tooltip.bottom="'Accessibilité'" data-test="ouvrir-accessibilite" @click="accessibilite.panneauOuvert = true">
            <i class="pi pi-eye" aria-hidden="true"></i>
            <span>Accessibilité</span>
          </button>
          <div class="layout-config-menu">
            <button type="button" class="layout-topbar-action" @click="toggleDarkMode"
              :aria-label="isDarkTheme ? 'Passer au thème clair' : 'Passer au thème sombre'">
              <i :class="['pi', { 'pi-moon': isDarkTheme, 'pi-sun': !isDarkTheme }]"></i>
            </button>
          </div>
          <Button severity="secondary" rounded @click="toggleProfileMenu" aria-haspopup="true"
            aria-controls="profile_menu" aria-label="Mon compte" class="layout-topbar-action p-0!">
            <template v-if="userStore.userPhoto">
              <img :src="userStore.userPhoto" alt="photo de profil" class="rounded-full max-w-12 mx-auto">
            </template>
            <template v-else>
              <span class="text-gray-700 text-xl">{{ initiales }}</span>
            </template>
          </Button>
          <Menu ref="profileMenu" id="profile_menu" :model="profileItems" :popup="true" />
        </div>
      </div>

    </div>
  </div>
  <section class="layout-context" aria-label="Contexte de travail">
    <DepartementSelect v-if="userStore.userType === 'personnels'" />
    <div v-else class="layout-context-department">
      <span class="layout-context-label">Département</span>
      <button v-if="canChangeDepartement" type="button" class="layout-context-switch"
        @click="toggleDeptMenu" aria-haspopup="true" aria-controls="dept_menu"
        :aria-label="`Département : ${departementLabel}. Changer de département`">
        <i class="pi pi-building" aria-hidden="true"></i>
        <span>{{ departementLabel }}</span>
        <i class="pi pi-chevron-down" aria-hidden="true"></i>
      </button>
      <div v-else class="layout-context-name">
        <i class="pi pi-building" aria-hidden="true"></i>
        <span>{{ departementLabel }}</span>
      </div>
      <Menu ref="deptMenu" id="dept_menu" :model="deptItems" :popup="true" class="layout-department-menu" />
    </div>
    <PermissionGuard permission="isPersonnel">
      <AnneeUniversitaireSelect />
    </PermissionGuard>
  </section>
  <RechercheGlobale v-model:visible="rechercheOuverte" />
  </header>
</template>
