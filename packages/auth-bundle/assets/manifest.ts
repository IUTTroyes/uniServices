import LoginView from './views/LoginView.vue';
import AppPortail from './views/PortailView.vue';
import AppProfil from './views/ProfilView.vue';
import ConfigurationRoutes from './router/modules/configurationRoutes.js';
import ResetPasswordView from "./views/ResetPasswordView.vue";
import ResetPasswordConfirmView from "./views/ResetPasswordConfirmView.vue";
import LogoIut from "@images/logo/logo_iut.png";
import LayoutComponent from '@components/components/layout/AppLayout.vue';
import { registerWidgets } from './widgets/registerWidgets';

const authMenu = {
  label: 'Mon Espace',
  icon: 'pi pi-fw pi-user',
  items: [
    { label: 'Portail', icon: 'pi pi-fw pi-th-large', to: '/auth/portail' }
  ],
  bottomItems: [
    {
      label: 'Configuration',
      icon: 'pi pi-fw pi-sliders-h',
      to: '/auth/configuration/',
      permission: 'canAccessConfiguration'
    }
  ]
};

export default {
  name: 'auth',
  registerWidgets,
  routes: [
    {
      path: '/auth',
      redirect: '/auth/portail'
    },
    {
      path: '/auth/login',
      name: 'login',
      component: LoginView,
      meta: { public: true, title: 'Connexion' }
    },
    {
      // Première installation : le serveur ne l'accepte que sur une instance sans utilisateur, avec le jeton INSTALL_TOKEN.
      path: '/auth/installation',
      name: 'installation',
      component: () => import('./views/installation/InstallationView.vue'),
      meta: { public: true, title: 'Installation' }
    },
    {
      path: '/auth/reset-password',
      name: 'reset-password',
      component: ResetPasswordView,
      meta: { public: true }
    },
    {
      path: '/auth/reset-password/confirm',
      name: 'reset-password-confirm',
      component: ResetPasswordConfirmView,
      meta: { public: true }
    },
    {
      path: '/auth/portail',
      name: 'portail',
      component: AppPortail,
      props: route => ({
        logoUrl: LogoIut,
        appName: 'Uniservices',
      }),
      children: [
        {
          path: 'widgets/:bundle',
          component: () => import('@/components/Dashboard/DashboardWidgetsConfiguration.vue'),
          name: 'PortailDashboardWidgetsConfig',
        }
      ]
    },
    {
      path: '/auth/configuration/',
      component: LayoutComponent,
      props: route => ({
        logoUrl: LogoIut,
        appName: 'Uniservices',
        breadcrumbItems: typeof route.meta.breadcrumb === 'function'
          ? route.meta.breadcrumb(route)
          : (route.meta.breadcrumb || [])
      }),
      children: [
        ...ConfigurationRoutes
      ]
    },
    {
      path: '/auth/notifications',
      component: LayoutComponent,
      props: () => ({
        logoUrl: LogoIut,
        appName: 'Uniservices',
        breadcrumbItems: [{ label: 'Portail', route: '/portail' }, { label: 'Notifications', route: null }]
      }),
      children: [
        {
          path: '',
          name: 'notifications-preferences',
          component: () => import('@/views/NotificationPreferences.vue'),
        }
      ]
    },
    {
      path: '/auth/profil/acces',
      component: LayoutComponent,
      props: () => ({
        logoUrl: LogoIut,
        appName: 'Uniservices',
        breadcrumbItems: [{ label: 'Portail', route: '/portail' }, { label: 'Profil', route: '/profil' }, { label: 'Comprendre mes accès', route: null }]
      }),
      children: [
        {
          path: '',
          name: 'profil-acces',
          component: () => import('./views/AideAccesView.vue'),
        }
      ]
    },
    {
      path: '/auth/profil/mcp',
      component: LayoutComponent,
      props: () => ({
        logoUrl: LogoIut,
        appName: 'Uniservices',
        breadcrumbItems: [{ label: 'Portail', route: '/portail' }, { label: 'Profil', route: '/profil' }, { label: 'Accès MCP', route: null }]
      }),
      children: [
        {
          path: '',
          name: 'profil-mcp',
          component: () => import('./views/JetonsMcpView.vue'),
          meta: { permission: 'isPersonnel' },
        }
      ]
    },
    {
      path: '/auth/profil',
      component: AppProfil,
      props: route => ({
        logoUrl: LogoIut,
        appName: 'Profil',
      }),
    }
  ],
  menu: authMenu
};
