export default [
    {
        path: '',
        alias: '/',
        component: () => import('@/views/DashboardView.vue'),
        name: 'QuestionnaireDashboard',
        meta: { title: 'Accueil Questionnaires', breadcrumb: [{ label: 'Dashboard', route: '/'}] },
    },
];
