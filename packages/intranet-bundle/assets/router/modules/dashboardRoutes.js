export default [
    {
        path: '',
        alias: '/',
        component: () => import('@/views/DashboardView.vue'),
        name: 'IntranetDashboard',
        meta: { title: 'Accueil Intranet', breadcrumb: [{ label: 'Dashboard', route: '/intranet' }] },
    },
    {
        path: 'widgets',
        redirect: { name: 'PortailDashboardWidgetsConfig', params: { bundle: 'portail' } },
        name: 'IntranetDashboardWidgetsConfig',
    },
];
