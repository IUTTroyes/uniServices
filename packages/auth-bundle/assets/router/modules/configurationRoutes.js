import ConfigurationView from '../../views/ConfigurationView.vue'
import ListAnneeUniv from '../../views/configuration/annee_univ/ListAnneeUniv.vue';
import NewAnneeUniv from "../../views/configuration/annee_univ/NewAnneeUniv.vue";
import AnneeUnivDiplomes from "../../views/configuration/annee_univ/AnneeUnivDiplomes.vue";
import EditAnneeUniv from "../../views/configuration/annee_univ/EditAnneeUniv.vue";
import AideAccesGlobaleView from '../../views/configuration/AideAccesGlobaleView.vue'
import GestionAccesView from '../../views/configuration/GestionAccesView.vue'
import EmailsView from "../../views/configuration/emails/EmailsView.vue";
import EmailEditView from "../../views/configuration/emails/EmailEditView.vue";

export default [
  // Configuration des établissements (super administrateur). Les anciennes adresses redirigent vers la liste.
  {
    path: 'etablissements',
    component: () => import('../../views/configuration/etablissements/EtablissementsListView.vue'),
    name: 'etablissements',
    meta: {
      permission: 'canAccessConfiguration',
      breadcrumb: [{ label: 'Portail', route: '/portail' }, { label: 'Configuration', route: '/configuration' }, { label: 'Établissements', route: null }]
    },
  },
  {
    path: 'etablissements/:id(\\d+|commune)',
    component: () => import('../../views/configuration/etablissements/EtablissementFicheView.vue'),
    name: 'etablissement-fiche',
    meta: {
      permission: 'canAccessConfiguration',
      breadcrumb: [{ label: 'Portail', route: '/portail' }, { label: 'Configuration', route: '/configuration' }, { label: 'Établissements', route: '/auth/configuration/etablissements' }, { label: 'Fiche', route: null }]
    },
  },
  {
    path: 'ma-structure',
    component: () => import('../../views/configuration/etablissements/MaStructureView.vue'),
    name: 'ma-structure',
    meta: {
      permission: 'canManageStructureMembers',
      breadcrumb: [{ label: 'Portail', route: '/portail' }, { label: 'Ma structure', route: null }]
    },
  },
  ...['organisation', 'organisation-personnels', 'etablissement', 'services', 'integrations'].map(path => ({
    path,
    redirect: '/auth/configuration/etablissements',
  })),
  {
    path: '',
    component: ConfigurationView,
    name: 'Configuration',
    meta: {
      permission: 'canAccessConfiguration',
      breadcrumb: [{ label: 'Portail', route: '/portail' }, {
        label: 'Configuration',
        route: null
      }]
    },
  },
  {
    path: 'annees-universitaires',
    component: ListAnneeUniv,
    name: 'annee-universitaire',
    meta: {
      permission: 'isSuperAdmin',
      breadcrumb: [{ label: 'Portail', route: '/portail' }, {
        label: 'Configuration',
        route: '/configuration'
      }, {
        label: 'Année universitaire',
        route: null
      }],
    }
  },
  {
    path: 'annee-universitaire/new',
    component: NewAnneeUniv,
    name: 'annee-universitaire-new',
    meta: {
      permission: 'isSuperAdmin',
      breadcrumb: [{ label: 'Portail', route: '/portail' }, {
        label: 'Configuration',
        route: '/configuration'
      }, {
        label: 'Nouvelle année universitaire',
        route: null
      }]
    }
  },
  {
    path: 'annee-universitaire/:id/diplomes',
    component: AnneeUnivDiplomes,
    name: 'annee-universitaire-diplomes',
    meta: {
      permission: 'isSuperAdmin',
      breadcrumb: [{ label: 'Portail', route: '/portail' }, {
        label: 'Configuration',
        route: '/configuration'
      }, {
        label: 'Diplômes',
        route: null
      }]
    }
  },
  {
    path: 'annee-universitaire/:id/edit',
    component: EditAnneeUniv,
    name: 'annee-universitaire-edit',
    meta: {
      permission: 'isSuperAdmin',
      breadcrumb: [{ label: 'Portail', route: '/portail' }, {
        label: 'Configuration',
        route: '/configuration'
      }, {
        label: 'Modifier l\'année universitaire',
        route: null
      }]
    }
  },
  {
    path: 'gestion-acces',
    component: GestionAccesView,
    name: 'gestion-acces',
    meta: {
      // Super administrateur, ou administrateur de l'établissement (limité par le serveur à son établissement).
      permission: 'canAccessConfiguration',
      breadcrumb: [{ label: 'Portail', route: '/portail' }, {
        label: 'Configuration',
        route: '/configuration'
      }, {
        label: 'Gestion des accès',
        route: null
      }]
    },
  },
  {
    path: 'aide-acces',
    component: AideAccesGlobaleView,
    name: 'aide-acces',
    meta: {
      permission: 'canAccessConfiguration',
      breadcrumb: [{ label: 'Portail', route: '/portail' }, {
        label: 'Configuration',
        route: '/configuration'
      }, {
        label: 'Rôles et accès',
        route: null
      }]
    },
  },
  {
    path: 'gestion-acces-etudiants',
    component: () => import('../../views/configuration/GestionAccesEtudiantsView.vue'),
    name: 'gestion-acces-etudiants',
    meta: {
      permission: 'canAccessConfiguration',
      breadcrumb: [{ label: 'Portail', route: '/portail' }, {
        label: 'Configuration',
        route: '/configuration'
      }, {
        label: 'Gestion des accès étudiants',
        route: null
      }]
    },
  },
  {
    path: 'emails',
    component: EmailsView,
    name: 'emails-configuration',
    meta: {
      permission: 'isSuperAdmin',
      breadcrumb: [{ label: 'Portail', route: '/portail' }, {
        label: 'Configuration',
        route: '/configuration'
      }, {
        label: 'Modèles de mails',
        route: null
      }]
    },
  },
  {
    path: 'emails/habillage',
    component: () => import('../../views/configuration/emails/EmailHabillageView.vue'),
    name: 'emails-habillage',
    meta: {
      permission: 'isSuperAdmin',
      breadcrumb: [{ label: 'Portail', route: '/portail' }, {
        label: 'Configuration',
        route: '/configuration'
      }, {
        label: 'Modèles de mails',
        route: '/auth/configuration/emails'
      }, {
        label: 'Habillage',
        route: null
      }]
    },
  },
  {
    path: 'emails/:key/edit',
    component: EmailEditView,
    name: 'email-edit',
    meta: {
      permission: 'isSuperAdmin',
      breadcrumb: [{ label: 'Portail', route: '/portail' }, {
        label: 'Configuration',
        route: '/configuration'
      }, {
        label: 'Modèles de mails',
        route: '/auth/configuration/emails'
      }, {
        label: 'Édition',
        route: null
      }]
    },
  },
  {
    path: 'styleguide/composants',
    component: () => import('../../views/configuration/StyleguideComposantsView.vue'),
    name: 'styleguide-composants',
    meta: {
      permission: 'canAccessConfiguration',
      breadcrumb: [{ label: 'Portail', route: '/portail' }, {
        label: 'Configuration',
        route: '/configuration'
      }, {
        label: 'Documentation Composants',
        route: '/configuration/styleguide'
      }, {
        label: 'Composants métier',
        route: null
      }]
    }
  },
  {
    path: 'styleguide',
    component: () => import('../../views/configuration/StyleguideView.vue'),
    name: 'styleguide',
    meta: {
      permission: 'canAccessConfiguration',
      breadcrumb: [{ label: 'Portail', route: '/portail' }, {
        label: 'Configuration',
        route: '/configuration'
      }, {
        label: 'Documentation Composants',
        route: null
      }]
    }
  },
  {
    path: 'pilotage',
    component: () => import('../../views/configuration/PilotageView.vue'),
    name: 'pilotage',
    meta: {
      permission: 'isSuperAdmin',
      breadcrumb: [{ label: 'Portail', route: '/portail' }, {
        label: 'Configuration',
        route: '/configuration'
      }, {
        label: 'Pilotage',
        route: null
      }]
    },
  },
  {
    path: 'scheduler',
    component: () => import('../../views/configuration/scheduler/ListSchedulerTasks.vue'),
    name: 'scheduler-list',
    meta: {
      permission: 'isSuperAdmin',
      breadcrumb: [{ label: 'Portail', route: '/portail' }, {
        label: 'Configuration',
        route: '/configuration'
      }, {
        label: 'Planificateur',
        route: null
      }]
    },
  },
  {
    path: 'scheduler/new',
    component: () => import('../../views/configuration/scheduler/EditSchedulerTask.vue'),
    name: 'scheduler-new',
    meta: {
      permission: 'isSuperAdmin',
      breadcrumb: [{ label: 'Portail', route: '/portail' }, {
        label: 'Configuration',
        route: '/configuration'
      }, {
        label: 'Planificateur',
        route: '/auth/configuration/scheduler'
      }, {
        label: 'Nouveau',
        route: null
      }]
    },
  },
  {
    path: 'scheduler/:id/edit',
    component: () => import('../../views/configuration/scheduler/EditSchedulerTask.vue'),
    name: 'scheduler-edit',
    meta: {
      permission: 'isSuperAdmin',
      breadcrumb: [{ label: 'Portail', route: '/portail' }, {
        label: 'Configuration',
        route: '/configuration'
      }, {
        label: 'Planificateur',
        route: '/auth/configuration/scheduler'
      }, {
        label: 'Édition',
        route: null
      }]
    },
  }
]
