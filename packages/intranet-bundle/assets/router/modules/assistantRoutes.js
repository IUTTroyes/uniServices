export default [
  {
    path: 'assistant',
    component: () => import('@/views/AssistantView.vue'),
    meta: {
      permission: 'canUseAssistant',
      breadcrumb: [
        { label: 'Dashboard', route: '/intranet' },
        { label: 'Assistant', route: null, icon: 'pi pi-comments' }
      ]
    }
  }
]
