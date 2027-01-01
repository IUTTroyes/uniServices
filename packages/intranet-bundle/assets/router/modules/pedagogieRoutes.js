import PedagogieView from '@/views/PedagogieView.vue'
import PlanCoursEditView from '@/views/PlanCours/Personnel/PlanCoursEditView.vue'
import { filArianeEnseignement } from '@/utils/filArianeEnseignement.js'

export default [
  {
    path: 'enseignements/:id',
    component: () => import('@/views/Enseignement/FicheEnseignementView.vue'),
    meta: { breadcrumb: filArianeEnseignement }
  },
  {
    path: 'pedagogie',
    component: PedagogieView,
    meta: {
      permission: 'isEnseignant',
      breadcrumb: [
        { label: 'Dashboard', route: '/intranet' },
        { label: 'Pédagogie', route: null, icon: 'pi pi-book' }
      ]
    }
  },
  {
    path: 'plan-de-cours',
    redirect: to => ({ path: '/intranet/pedagogie', query: to.query }),
  },
  {
    path: 'pedagogie/plans-de-cours/edit/:id',
    alias: 'plan-de-cours/edit/:id',
    component: PlanCoursEditView,
    meta: {
      permission: 'isEnseignant',
      breadcrumb: [
        { label: 'Dashboard', route: '/intranet' },
        { label: 'Pédagogie', route: '/intranet/pedagogie', icon: 'pi pi-book' },
        { label: 'Plans de cours', route: '/intranet/pedagogie?tab=plans' },
        { label: 'Édition', route: null }
      ]
    }
  }
]
