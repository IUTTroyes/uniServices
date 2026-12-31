export default [
    {
        path: '',
        alias: '/',
        component: () => import('@/views/DashboardView.vue'),
        name: 'HelpdeskDashboard',
        meta: {
            permission: 'isPersonnel',
            title: 'Accueil HelpDesk',
            breadcrumb: [{ label: 'Dashboard', route: '/'}] },
    },
    {
        path: 'service',
        component: () => import('@/views/PersonnelService/DashboardServiceView.vue'),
        name: 'DashboardService',
        meta: { permission: 'isPersonnelService', title: 'Tickets du service', breadcrumb: [{ label: 'DashboardService', route: null}] },
    },
];
