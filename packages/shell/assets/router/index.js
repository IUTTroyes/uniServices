import { createRouter, createWebHistory } from 'vue-router';
import { bundles } from '@bundles-registry';
import { useUsersStore, useSecurity } from '@stores';
import { hasPermission } from '@utils';
import { titreDePage } from '@utils/titrePage.js';
import { applyBundleTheme } from '../composables/useBundleTheme';
import { initializeAppData } from '@requests/initializeData';
import { PAGES_LEGALES } from '@utils/pagesLegales.js';

let privateDataInitialization;

// Gather routes from all registered bundles
// Chaque route d'un module porte son package (sauf auth, toujours actif) : le garde refuse un module désactivé.
const bundleRoutes = [];
bundles.forEach(bundle => {
  if (bundle.routes) {
    bundleRoutes.push(...bundle.routes.map(route => bundle.name === 'auth' || route.meta?.package
      ? route
      : { ...route, meta: { ...route.meta, package: bundle.name } }));
  }
});

const router = createRouter({
  history: createWebHistory('/app/'),
  routes: [
    {
      path: '/',
      redirect: '/auth/portail'
    },
    {
      path: '/login',
      redirect: '/auth/login'
    },
    {
      // Ancienne adresse, encore présente dans des favoris.
      path: '/reset-password',
      redirect: (to) => ({ path: '/auth/reset-password', query: to.query })
    },
    {
      path: '/portail',
      redirect: '/auth/portail'
    },
    {
      path: '/configuration',
      redirect: '/auth/configuration'
    },
    {
      path: '/profil',
      redirect: '/auth/profil'
    },
    ...bundleRoutes,
    ...PAGES_LEGALES.map(({ page, path, titre }) => ({
      path,
      component: () => import('@components/pages/PageLegale.vue'),
      props: { page },
      meta: { title: titre, public: true }
    })),
    {
      path: '/access',
      name: 'access',
      component: () => import('@components/pages/Access.vue'),
      meta: { title: 'Accès Refusé', public: true }
    },
    {
      path: '/404',
      component: () => import('@components/pages/NotFound.vue'),
      meta: { title: 'Page Introuvable', public: true }
    },
    {
      path: '/500',
      component: () => import('@components/pages/ServerError.vue'),
      meta: { title: 'Erreur Serveur', public: true }
    },
    // Catch-all route for 404
    {
      path: '/:pathMatch(.*)*',
      redirect: '/404'
    }
  ]
});

router.beforeEach(async (to, from) => {
  // Update document title
  document.title = titreDePage(to);

  const userStore = useUsersStore();

  // Handle logout parameter
  const urlParams = new URLSearchParams(window.location.search);
  if (urlParams.has('logout')) {
    await userStore.logout();
    return;
  }

  // Public routes
  if (to.meta.public) {
    if (to.path === '/auth/login' && userStore.isAuthInitialized && userStore.userId) {
      return '/auth/portail';
    }
    return true;
  }

  // Protected routes
  try {
    const authInfo = await userStore.initAuth();
    if (!authInfo?.userId) {
      // Redirect to login page inside the Shell
      return '/auth/login';
    }

    // Les routes publiques ne déclenchent aucune lecture des données privées.
    privateDataInitialization ??= initializeAppData();
    await privateDataInitialization;

    if (!userStore.isLoaded && !userStore.isLoading) {
      await userStore.getUser();
    }

    const security = useSecurity();
    if (!security.isLoaded && !security.isLoading) {
      await security.loadSecurityContext();
    }

    // Modules du personnel calculés par le serveur (établissement courant ; tous pour le super
    // administrateur). Les modules d'un étudiant ne listent que ses applications : le serveur reste seul juge.
    // « sansModule » : page ouverte depuis un e-mail ou une notification à des personnes à qui le module n'est pas
    // attribué (ex. chef de département invité à confirmer une liste). Le serveur limite ce qu'elles voient.
    const requiredPackage = to.meta.sansModule ? null : to.meta.package || to.matched.find(record => record.meta.package)?.meta.package;
    if (requiredPackage && userStore.isPersonnel && !security.hasPackage(requiredPackage)) {
      return { name: 'access' };
    }

    if (userStore.hasRole('SUPER_ADMIN')) {
      return true;
    }

    // Permission checks
    const requiredPermission = to.meta.permission || to.matched.find(record => record.meta.permission)?.meta.permission;
    if (requiredPermission && !hasPermission(requiredPermission)) {
      return { name: 'access' };
    }

    return true;
  } catch (error) {
    console.error('Auth error in router guard:', error);
    return '/auth/login';
  }
});

router.afterEach((to) => {
  applyBundleTheme(to);
});

export default router;
