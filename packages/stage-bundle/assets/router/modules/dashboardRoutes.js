export default [
    {
        path: '',
        alias: '/',
        component: () => import('@/views/DashboardView.vue'),
        name: 'StageDashboard',
        meta: {
            title: 'Accueil Stages',
            breadcrumb: [{ label: 'Dashboard', route: '/' }]
        },
    },
    {
        path: 'demande',
        component: () => import('@/views/Etudiant/ConventionRequestView.vue'),
        name: 'ConventionRequest',
        meta: {
            breadcrumb: [
                { label: 'Dashboard', route: '/' },
                { label: 'Demande de Convention', route: null, icon: 'pi pi-file-edit' }
            ]
        },
    },
    {
        path: 'etudiant',
        component: () => import('@/views/Etudiant/EtudiantDashboardView.vue'),
        name: 'EtudiantDashboard',
        meta: {
            breadcrumb: [
                { label: 'Dashboard', route: '/' },
                { label: 'Espace Étudiant', route: null, icon: 'pi pi-user' }
            ]
        },
    },
    {
        path: 'enseignant',
        component: () => import('@/views/Enseignant/EnseignantDashboardView.vue'),
        name: 'EnseignantDashboard',
        meta: {
            permission: 'isPersonnel',
            breadcrumb: [
                { label: 'Dashboard', route: '/' },
                { label: 'Espace Tuteur', route: null, icon: 'pi pi-users' }
            ]
        },
    },
    {
        path: 'responsable',
        component: () => import('@/views/Responsable/ResponsableDashboardView.vue'),
        name: 'ResponsableDashboard',
        meta: {
            permission: 'canCoordinateStages',
            breadcrumb: [
                { label: 'Dashboard', route: '/' },
                { label: 'Espace Responsable', route: null, icon: 'pi pi-shield' }
            ]
        },
    },
    {
        path: 'responsable/periode/:id',
        component: () => import('@/views/Responsable/ResponsableDashboardView.vue'),
        name: 'ResponsablePeriodDashboard',
        meta: {
            permission: 'canCoordinateStages',
            breadcrumb: (route) => [
                { label: 'Dashboard', route: '/' },
                { label: 'Espace Responsable', route: '/stage/responsable', icon: 'pi pi-shield' },
                { label: 'Détails Période', route: null, icon: 'pi pi-calendar' }
            ]
        },
    },
    {
        path: 'responsable/suivis',
        component: () => import('@/views/Responsable/SuivisEnseignantsView.vue'),
        name: 'SuivisEnseignants',
        meta: {
            permission: 'canCoordinateStages',
            breadcrumb: [
                { label: 'Dashboard', route: '/' },
                { label: 'Espace Responsable', route: '/stage/responsable', icon: 'pi pi-shield' },
                { label: 'Suivis par enseignant', route: null, icon: 'pi pi-users' }
            ]
        },
    },
    {
        path: 'admin/templates',
        component: () => import('@/views/SuperAdmin/TemplateEditorView.vue'),
        name: 'TemplateEditor',
        meta: {
            permission: 'isSuperAdmin',
            breadcrumb: [
                { label: 'Dashboard', route: '/' },
                { label: 'Modèles de Conventions', route: null, icon: 'pi pi-cog' }
            ]
        },
    },
    {
        path: 'configuration',
        component: () => import('@/views/Configuration/StageConfigurationView.vue'),
        name: 'StageConfiguration',
        meta: {
            permission: 'isAdminDepartement',
            breadcrumb: [
                { label: 'Dashboard', route: '/stage' },
                { label: 'Configuration', route: null, icon: 'pi pi-sliders-h' }
            ]
        }
    }
];
