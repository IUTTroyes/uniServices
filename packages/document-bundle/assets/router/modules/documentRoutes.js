export default [
    {
        path: 'documents',
        component: () => import('@/views/DocumentsView.vue'),
        name: 'Documents',
        meta: { breadcrumb: [{ label: 'Dashboard', route: '/'}, { label: 'Documents', route: null, icon: 'pi pi-folder'}] },
    },
    {
        path: 'documents/configuration',
        component: () => import('@/views/Configuration/DocumentConfigurationView.vue'),
        name: 'DocumentConfiguration',
        meta: {
            permission: 'isAdminDepartement',
            breadcrumb: [{ label: 'Documents', route: '/documents'}, { label: 'Configuration', route: null, icon: 'pi pi-sliders-h'}]
        },
    },
    {
        path: 'documents/categories',
        component: () => import('@/views/Configuration/DocumentCategoriesView.vue'),
        name: 'DocumentCategories',
        meta: {
            permission: 'isAdminDepartement',
            breadcrumb: [{ label: 'Documents', route: '/documents'}, { label: 'Catégories', route: null, icon: 'pi pi-folder-open'}]
        },
    },
    {
        path: 'documents/categories/globales',
        component: () => import('@/views/Configuration/DocumentCategoriesView.vue'),
        name: 'DocumentCategoriesGlobales',
        meta: {
            permission: 'isSuperAdmin',
            global: true,
            breadcrumb: [{ label: 'Documents', route: '/documents'}, { label: 'Toutes les catégories', route: null, icon: 'pi pi-folder-open'}]
        },
    },
    {
        path: '',
        component: () => import('@/views/DocumentsView.vue'),
        name: 'DocumentsRoot',
        meta: { breadcrumb: [{ label: 'Dashboard', route: '/'}, { label: 'Documents', route: null, icon: 'pi pi-folder'}] },
    },
];
