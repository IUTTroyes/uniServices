import { getApplicationMeta } from './applicationColors';

// Catalogue partagé par les contrôles et la simulation de rôles.
// `calcule` : rôle déduit de la catégorie du personnel (et du prévisionnel pour Enseignant), jamais attribué.
export const  AVAILABLE_ROLES = [
  { property: 'isEnseignant', label: 'Enseignant', role: 'ROLE_TEACHER', scope: 'personnel', calcule: true },
  { property: 'isBiatss', label: 'BIATSS', role: 'ROLE_BIATSS', scope: 'personnel', calcule: true },
  { property: 'isSuperAdmin', label: 'Super administrateur', role: 'SUPER_ADMIN', scope: 'instance' },
  { property: 'isEtabAdmin', label: 'Administrateur de l’établissement', role: 'ROLE_ETAB_ADMIN', scope: 'etablissement' },
  { property: 'isDirecteurIut', label: 'Directeur de l’IUT', role: 'ROLE_DIRECTEUR_IUT', scope: 'etablissement' },
  { property: 'isChefServicesAdministratifs', label: 'Chef des services administratifs', role: 'ROLE_CHEF_SERVICES_ADMINISTRATIFS', scope: 'etablissement' },
  { property: 'isChefDepartement', label: 'Chef de département', role: 'ROLE_CHEF_DEPARTEMENT', scope: 'departement' },
  { property: 'isDirecteurEtudes', label: 'Directeur des études', role: 'ROLE_DIRECTEUR_ETUDES', scope: 'departement' },
  { property: 'isRespParcours', label: 'Responsable de parcours', role: 'ROLE_RESP_PARCOURS', scope: 'diplome' },
  { property: 'isRespService', label: 'Responsable de service', role: 'ROLE_RESP_SERVICE', scope: 'service' },
  { property: 'isScolarite', label: 'Service scolarité', role: 'ROLE_SCOLARITE', scope: 'etablissement' },
  { property: 'isAssistant', label: 'Assistant de formation', role: 'ROLE_ASSISTANT', scope: 'departement' },
  { property: 'isNote', label: 'Responsable des notes', role: 'ROLE_NOTES_MANAGER', scope: 'departement' },
  { property: 'isAbsence', label: 'Responsable des absences', role: 'ROLE_ABSENCE', scope: 'departement' },
  { property: 'isEdt', label: 'Responsable des emplois du temps', role: 'ROLE_EDT', scope: 'departement' },
  { property: 'isRelaiComm', label: 'Référent communication', role: 'ROLE_RELAI_COMM', scope: 'etablissement' },
  { property: 'isEdusign', label: 'Référent Edusign', role: 'ROLE_EDUSIGN', scope: 'departement' },
  { property: 'isStage', label: 'Responsable des stages', role: 'ROLE_STAGE_MANAGER', scope: 'departement' },
  { property: 'isReferentPortfolio', label: 'Référent Portfolio', role: 'ROLE_REFERENT_PORTFOLIO', scope: 'departement' },
  { property: 'isPrevisionnelHrs', label: 'Heures du prévisionnel (HRS)', role: 'ROLE_PREVISIONNEL_HRS', scope: 'etablissement' },
  { property: 'isDocumentManager', label: 'Gestionnaire des documents', role: 'ROLE_DOCUMENT_MANAGER', scope: 'etablissement' },
];

export const ROLE_MAP = Object.fromEntries(AVAILABLE_ROLES.map(({ property, role }) => [property, role]));

// Fonctions de direction de l'établissement : attribuées sur le rattachement d'établissement (Configuration > Accès).
export const IUT_DIRECTION_ROLES = ['ROLE_DIRECTEUR_IUT', 'ROLE_CHEF_SERVICES_ADMINISTRATIFS'];

/** Niveaux d'attribution déclarés par le registre (PermissionDefinition::NIVEAUX), dans l'ordre d'affichage. */
export const NIVEAUX_ATTRIBUTION = [
  { cle: 'instance', libelle: 'Rôles d’instance' },
  { cle: 'etablissement', libelle: 'Rôles d’établissement' },
  { cle: 'service', libelle: 'Rôles de service' },
  { cle: 'departement', libelle: 'Rôles de département' },
];

/**
 * Regroupe les rôles du catalogue serveur (`{ role, label, package, niveaux, calcule }`) par niveau d'attribution,
 * puis par module à l'intérieur. Seuls les niveaux demandés sont retenus ; les rôles calculés n'apparaissent jamais.
 * Le serveur refuse de toute façon un rôle attribué à un niveau qu'il ne déclare pas.
 *
 * @param {Array|Object} roles liste, ou objet `{ module: roles[] }` (catalogue par module)
 * @param {string[]} niveaux clés de NIVEAUX_ATTRIBUTION
 * @param {(role: object) => boolean} [garder] filtre supplémentaire (rôles réservés, etc.)
 * @returns {{ cle: string, libelle: string, modules: { module: string, libelle: string, roles: object[] }[] }[]}
 */
export const grouperRolesParNiveau = (roles, niveaux, garder = () => true) => {
  const liste = Array.isArray(roles) ? roles : Object.values(roles ?? {}).flat();
  return NIVEAUX_ATTRIBUTION.filter(({ cle }) => niveaux.includes(cle)).map(({ cle, libelle }) => {
    const parModule = new Map();
    for (const role of liste) {
      if (role.calcule || !(role.niveaux ?? []).includes(cle) || !garder(role)) continue;
      if (!parModule.has(role.package)) parModule.set(role.package, []);
      parModule.get(role.package).push(role);
    }
    const modules = [...parModule].map(([module, rolesDuModule]) => ({ module, libelle: getApplicationMeta(module).shortLabel, roles: rolesDuModule }));
    return { cle, libelle, modules };
  }).filter(groupe => groupe.modules.length > 0);
};
