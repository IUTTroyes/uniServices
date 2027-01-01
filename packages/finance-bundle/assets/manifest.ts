import FinanceDashboardView from './views/FinanceDashboardView.vue';
import DemandeAchatDetailView from './views/DemandeAchatDetailView.vue';
import Logo from "@images/logo/logo_intranet_iut_troyes.svg";
import LayoutComponent from '@components/components/layout/AppLayout.vue';

const financeMenu = {
  label: 'Finances & Achats',
  icon: 'pi pi-fw pi-wallet',
  items: [
    { label: 'Tableau de bord', icon: 'pi pi-fw pi-chart-bar', to: '/finance' },
    { label: 'Analyse', icon: 'pi pi-fw pi-chart-pie', to: '/finance/analyse' },
    { label: 'Budgets', icon: 'pi pi-fw pi-money-bill', to: '/finance/budgets' },
    { label: 'Nouvelle demande', icon: 'pi pi-fw pi-plus-circle', to: '/finance/demande/nouveau', permission: 'ROLE_FINANCE_DEMANDEUR' },
    { label: 'Fournisseurs', icon: 'pi pi-fw pi-building', to: '/finance/fournisseurs' },
  ],
  bottomItems: [
    {
      label: 'Configuration',
      icon: 'pi pi-fw pi-sliders-h',
      to: '/finance/configuration',
      permission: 'ROLE_FINANCE_MANAGER'
    }
  ]
};

export default {
  name: 'finance',
  routes: [
    {
      path: '/finance',
      component: LayoutComponent,
      props: route => ({
        logoUrl: Logo,
        appName: 'Finances & Achats',
        breadcrumbItems: typeof route.meta.breadcrumb === 'function'
          ? route.meta.breadcrumb(route)
          : (route.meta.breadcrumb || [])
      }),
      children: [
        {
          path: '',
          name: 'finance_dashboard',
          component: FinanceDashboardView,
          meta: {
            title: 'Tableau de bord financier',
            breadcrumb: [{ label: 'Finances', route: '/finance' }, { label: 'Tableau de bord', route: null }]
          }
        },
        {
          path: 'demande/nouveau',
          name: 'finance_demande_new',
          component: DemandeAchatDetailView,
          meta: {
            title: 'Nouvelle demande',
            breadcrumb: [{ label: 'Finances', route: '/finance' }, { label: 'Nouvelle demande', route: null }]
          }
        },
        {
          path: 'demande/:id',
          name: 'finance_detail',
          component: DemandeAchatDetailView,
          props: true,
          meta: {
            title: 'Détail Demande',
            breadcrumb: [{ label: 'Finances', route: '/finance' }, { label: 'Détail de la commande', route: null }]
          }
        },
        {
          path: 'analyse',
          name: 'finance_analyse',
          component: () => import('./views/FinanceAnalyseView.vue'),
          meta: {
            title: 'Analyse des achats',
            breadcrumb: [{ label: 'Finances', route: '/finance' }, { label: 'Analyse', route: null }]
          }
        },
        {
          path: 'budgets',
          name: 'finance_budgets',
          component: () => import('./views/BudgetsView.vue'),
          meta: {
            title: 'Budgets',
            breadcrumb: [{ label: 'Finances', route: '/finance' }, { label: 'Budgets', route: null }]
          }
        },
        {
          path: 'fournisseurs',
          name: 'finance_fournisseurs',
          component: () => import('./views/FournisseursView.vue'),
          meta: {
            title: 'Fournisseurs',
            breadcrumb: [{ label: 'Finances', route: '/finance' }, { label: 'Fournisseurs', route: null }]
          }
        },
        {
          path: 'configuration',
          name: 'finance_configuration',
          component: () => import('./views/Configuration/FinanceConfigurationView.vue'),
          meta: {
            permission: 'ROLE_FINANCE_MANAGER',
            title: 'Configuration des Finances',
            breadcrumb: [{ label: 'Finances', route: '/finance' }, { label: 'Configuration', route: null, icon: 'pi pi-sliders-h' }]
          }
        }
      ]
    }
  ],
  menu: financeMenu
};
