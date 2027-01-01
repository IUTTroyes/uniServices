import dashboardRoutes from './router/modules/dashboardRoutes.js';
import Logo from "@images/logo/logo_intranet_iut_troyes.svg";
import LayoutComponent from '@components/components/layout/AppLayout.vue';
import './assets/forms.css';

const stageMenu = {
  label: 'Stages',
  icon: 'pi pi-fw pi-briefcase',
  items: [
    { label: 'Tableau de Bord', icon: 'pi pi-fw pi-home', to: '/stage/' },
    { label: 'Espace Étudiant', icon: 'pi pi-fw pi-user', to: '/stage/etudiant', permission: 'isEtudiant' },
    { label: 'Demande de Convention', icon: 'pi pi-fw pi-file-edit', to: '/stage/demande', permission: 'isEtudiant' },
    { label: 'Espace Tuteur', icon: 'pi pi-fw pi-users', to: '/stage/enseignant', permission: 'isPersonnel' },
    { label: 'Espace Responsable', icon: 'pi pi-fw pi-shield', to: '/stage/responsable', permission: 'ROLE_STAGE_MANAGER' },
    { label: 'Suivis par enseignant', icon: 'pi pi-fw pi-chart-bar', to: '/stage/responsable/suivis', permission: 'ROLE_STAGE_MANAGER' },
    { label: 'Modèles de Convention', icon: 'pi pi-fw pi-cog', to: '/stage/admin/templates', permission: 'SUPER_ADMIN' },
  ],
  bottomItems: [
    {
      label: 'Configuration',
      icon: 'pi pi-fw pi-sliders-h',
      to: '/stage/configuration',
      permission: 'isAdminDepartement'
    }
  ]
};

export default {
  name: 'stages',
  routes: [
    // Formulaire d'évaluation du tuteur en entreprise : public (lien à usage unique reçu par e-mail, sans compte)
    {
      path: '/stage-evaluation/:jeton',
      name: 'StageEvaluationEntreprise',
      component: () => import('./views/Public/EvaluationEntrepriseView.vue'),
      meta: { public: true, title: 'Évaluation du stagiaire' }
    },
    {
      path: '/stage',
      component: LayoutComponent,
      props: route => ({
        logoUrl: Logo,
        appName: 'Stage',
        breadcrumbItems: typeof route.meta.breadcrumb === 'function'
          ? route.meta.breadcrumb(route)
          : (route.meta.breadcrumb || [])
      }),
      children: [
        ...dashboardRoutes
      ]
    }
  ],
  menu: stageMenu
};
