<script setup>
import { aUneDemande, dateFr, etatDepuisStatut, statutConvention, etatBrouillon } from '@/utils/stage';
import { messageErreurApi } from '@/utils/erreurApi';
import { ref, computed, onMounted, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useToast } from 'primevue/usetoast';
import { useUsersStore } from '@stores';
import { hasPermission } from '@utils/permissions';

const userStore = useUsersStore();
import {
  getStagePeriodesService,
  createStagePeriodeService,
  updateStagePeriodeService,
  deleteStagePeriodeService,
  getStageEtudiantsService,
  createStageEtudiantService,
  updateStageEtudiantService,
  deleteStageEtudiantService
} from '@/service/stage_service';
import { getPersonnelsService } from '@requests/user_services/personnelService';
import { getAnneesUniversitairesService } from '@requests/structure_services/anneeUnivService';
import { getSemestresService } from '@requests/structure_services/semestreService';
import { updateEtudiantService } from '@requests/user_services/etudiantService';
import { getEtudiantScolariteSemestresService } from '@requests/etudiant_services/etudiantScolariteSemestreService';

import StudentsTab from './components/StudentsTab.vue';
import PeriodsTab from './components/PeriodsTab.vue';
import StatsTab from './components/StatsTab.vue';
import PeriodFormDialog from './components/PeriodFormDialog.vue';
import PeriodInfoTab from './components/PeriodInfoTab.vue';
import Select from 'primevue/select';
import Button from 'primevue/button';


import {
  ChartBarIcon,
  UserPlusIcon,
  ArrowDownTrayIcon,
  UserGroupIcon,
  CalendarIcon,
  ChatBubbleLeftRightIcon,
  CheckCircleIcon,
  ClockIcon,
  MagnifyingGlassIcon,
  TableCellsIcon,
  Squares2X2Icon,
  BellIcon,
  XMarkIcon,
  EnvelopeIcon,
  UsersIcon,
  PlusIcon,
  ArrowLeftIcon,
  ArrowRightIcon,
  DocumentIcon,
  Cog6ToothIcon,
} from '@heroicons/vue/24/outline';

import { HeaderComponent, ActionButtonVertical, Kpi, SimpleSkeleton, Card, EmptyState, ErrorState, DepartementSelect, PermissionGuard } from '@components';
import AlerteResponsablesSansRole from '../../components/AlerteResponsablesSansRole.vue';

const toast = useToast();
const route = useRoute();
const router = useRouter();

const activeTab = ref('students'); // 'students' | 'info' | 'stats'
const selectedPeriodId = ref(null); // Default null, will set after load
const viewMode = ref('dashboard'); // 'dashboard' | 'period'

// Périodes gérées par l'utilisateur (API : geres=1), tous départements confondus…
const allPeriods = ref([]);
// …et le département affiché : celui de l'utilisateur par défaut, modifiable avec le sélecteur.
const selectedDepartementId = ref(null);
const departementOptions = computed(() => {
  const options = new Map();
  allPeriods.value.forEach(p => {
    if (p.departementId && !options.has(p.departementId)) {
      options.set(p.departementId, {
        id: p.departementId,
        libelle: p.departementLibelle || `Département ${p.departementId}`,
        couleur: p.departementCouleur ?? null,
      });
    }
  });
  return [...options.values()].sort((a, b) => a.libelle.localeCompare(b.libelle));
});
const periods = computed(() => (selectedDepartementId.value
  ? allPeriods.value.filter(p => p.departementId === selectedDepartementId.value)
  : allPeriods.value));
const periodIds = computed(() => new Set(periods.value.map(p => p.id)));
const students = ref([]);
const semesterStudentsMap = ref({});
const isLoadingSemesterStudents = ref(false);

const mapVueStatusToBackend = etatDepuisStatut;

const mapStageEtudiantToVue = (se) => {
  const etu = se.etudiant || {};
  const ent = se.entreprise || {};
  const resp = ent.responsable || {};
  const tut = se.tuteur || {};
  const tutUniv = se.tuteurUniversitaire || {};

  const hasStage = aUneDemande(se.etatStage);
  const conventionStatus = statutConvention(se.etatStage);
  const formatDate = dateFr;

  const datesStr = (se.dateDebutStage && se.dateFinStage)
    ? `${formatDate(se.dateDebutStage)} au ${formatDate(se.dateFinStage)}`
    : '-';

  const salaryStr = se.gratificationMontant ? `${se.gratificationMontant.toFixed(2)} €/h` : '-';
  const supervisorName = tut.prenom ? `${tut.civilite || 'M.'} ${tut.prenom} ${tut.nom}` : '-';
  const academicTutorName = tutUniv.prenom ? `${tutUniv.civilite || 'M.'} ${tutUniv.prenom} ${tutUniv.nom}` : 'Non affecté';
  const isSame = !!(tut.nom && resp.nom && tut.nom === resp.nom && tut.prenom === resp.prenom);

  return {
    id: se.id,
    studentId: etu.id || null,
    studentName: `${etu.prenom || ''} ${etu.nom || ''}`.trim() || 'Étudiant inconnu',
    periodId: typeof se.stagePeriode === 'object' && se.stagePeriode !== null
      ? se.stagePeriode.id
      : (typeof se.stagePeriode === 'string'
        ? parseInt(se.stagePeriode.split('/').pop(), 10)
        : null),
    hasStage: hasStage,
    company: ent.raisonSociale || '-',
    siret: ent.siret || '',
    dates: datesStr,
    subject: se.sujetStage || '-',
    activities: se.activites || '',
    supervisor: supervisorName,
    salary: salaryStr,
    gratificationMontant: se.gratificationMontant ?? null,
    gratificationPeriode: se.gratificationPeriode || 'H',
    conventionStatus: conventionStatus,
    brouillon: etatBrouillon(se),
    tutor: academicTutorName,
    tutorIri: tutUniv['@id'] || '',
    inputAuthorized: !['ETAT_STAGE_INCOMPLET', 'ETAT_STAGE_DISPENSE'].includes(se.etatStage),
    dispense: se.etatStage === 'ETAT_STAGE_DISPENSE',
    motifDispense: se.motifDispense || '',
    reportUploaded: !!se.reportUploaded,
    reportName: se.reportName || '',

    studentPhone: etu.tel1 || '',
    studentEmail: etu.mailPerso || '',
    insuranceCompany: se.assuranceCompagnie || '',
    insurancePolicyNumber: se.assuranceNumero || '',
    companyPhone: resp.telephone || '',
    companyAddress: ent.adresse || { adresse: '', complement1: '', complement2: '', ville: '', codePostal: '', pays: 'France' },
    signatoryCivilite: resp.civilite || '',
    signatoryPrenom: resp.prenom || '',
    signatoryNom: resp.nom || '',
    signatoryTitle: resp.fonction || '',
    signatoryEmail: resp.email || '',
    signatoryPhone: resp.telephone || '',
    tuteurSameAsSignatory: isSame,
    supervisorCivilite: tut.civilite || '',
    supervisorPrenom: tut.prenom || '',
    supervisorNom: tut.nom || '',
    supervisorFunction: tut.fonction || '',
    supervisorEmail: tut.email || '',
    supervisorPhone: tut.telephone || '',
    startDate: se.dateDebutStage ? se.dateDebutStage.substring(0, 10) : '',
    endDate: se.dateFinStage ? se.dateFinStage.substring(0, 10) : '',
    weeklyHours: se.dureeHebdomadaire || 35,
    salaryAmount: se.gratificationMontant || 0,
    amenagementStage: se.amenagementStage || ''
  };
};

const fetchAllStudents = async () => {
  try {
    // Dossiers du seul département affiché (le serveur filtre déjà selon les droits).
    // Sans « pagination: false », l'API ne renvoie que les 30 premiers dossiers.
    const params = { pagination: false };
    if (selectedDepartementId.value) {
      params.departement = selectedDepartementId.value;
    }
    const data = await getStageEtudiantsService(params);
    students.value = (data || []).map(mapStageEtudiantToVue);
    hasError.value = false;
  } catch (error) {
    console.error('Erreur lors du chargement des étudiants:', error);
    hasError.value = true;
  }
};

const fetchStudentsForSemesters = async (semestreIds, anneeUnivId) => {
  const missingIds = (semestreIds || []).filter(id => id && !semesterStudentsMap.value[id]);
  if (missingIds.length === 0) return;

  isLoadingSemesterStudents.value = true;
  try {
    await Promise.all(missingIds.map(async (semId) => {
      try {
        const params = {
          semestre: semId,
          pagination: false
        };
        if (anneeUnivId) {
          params.anneeUniversitaire = anneeUnivId;
        }
        const data = await getEtudiantScolariteSemestresService(params, '/manage-groupes');
        const list = Array.isArray(data) ? data : [];
        semesterStudentsMap.value[semId] = list.map(item => {
          const etu = item.etudiant || {};
          return {
            id: etu.id,
            nom: etu.nom || '',
            prenom: etu.prenom || '',
            mailUniv: etu.mailUniv || '',
            numEtudiant: etu.numEtudiant || '',
            groupes: item.groupes || []
          };
        }).filter(e => e.id);
      } catch (e) {
        console.error(`Erreur chargement étudiants pour le semestre ${semId}:`, e);
        semesterStudentsMap.value[semId] = [];
      }
    }));
  } finally {
    isLoadingSemesterStudents.value = false;
  }
};

const syncRouteState = async () => {
  const periodIdParam = route.params.id;
  if (periodIdParam) {
    const pId = parseInt(periodIdParam, 10);
    selectedPeriodId.value = pId;
    viewMode.value = 'period';
    const curPeriod = periods.value.find(p => p.id === pId);
    if (curPeriod) {
      const deptId = curPeriod.departementId || userStore.departementDefaut?.id;
      if (deptId) {
        await loadPersonnelsForDepartment(deptId);
      }
      if (curPeriod.semestreIds && curPeriod.semestreIds.length > 0) {
        await fetchStudentsForSemesters(curPeriod.semestreIds, curPeriod.anneeUniversitaireId);
      }
    }
  } else {
    viewMode.value = 'dashboard';
    selectedPeriodId.value = null;
  }
};

// Changement de département : on revient au tableau de bord de ce département.
const changeDepartement = async (deptId) => {
  selectedDepartementId.value = deptId;
  if (viewMode.value === 'period') {
    router.push({ name: 'ResponsableDashboard' });
  }
  selectedPeriodId.value = periods.value[0]?.id ?? null;
  await fetchAllStudents();
  if (deptId) {
    await loadPersonnelsForDepartment(deptId);
  }
};

watch(() => route.params.id, () => {
  syncRouteState();
});

watch(selectedPeriodId, async (newId) => {
  if (newId && viewMode.value === 'period' && parseInt(route.params.id, 10) !== newId) {
    router.push({ name: 'ResponsablePeriodDashboard', params: { id: newId } });
  }
  if (newId) {
    const curPeriod = periods.value.find(p => p.id === newId);
    if (curPeriod) {
      const deptId = curPeriod.departementId || userStore.departementDefaut?.id;
      if (deptId) {
        await loadPersonnelsForDepartment(deptId);
      }
      if (curPeriod.semestreIds && curPeriod.semestreIds.length > 0) {
        await fetchStudentsForSemesters(curPeriod.semestreIds, curPeriod.anneeUniversitaireId);
      }
    }
  }
});

const enterPeriod = (period) => {
  router.push({ name: 'ResponsablePeriodDashboard', params: { id: period.id } });
};

// Reactive states from backend
const dbPersonnels = ref([]);
const dbAnneeUnivs = ref([]);
const dbSemestres = ref([]);
const isLoading = ref(true);
const hasError = ref(false);

const loadPersonnelsForDepartment = async (deptId) => {
  const targetDeptId = deptId || userStore.departementDefaut?.id;
  try {
    const params = { itemsPerPage: 300 };
    if (targetDeptId) {
      params.departement = targetDeptId;
    }
    const list = await getPersonnelsService(params);
    dbPersonnels.value = list || [];
  } catch (err) {
    console.error('Erreur chargement personnels du département:', err);
  }
};

const versEnseignant = (p) => {
  const civ = p.civilite || 'M.';
  return {
    id: p.id,
    iri: p['@id'],
    prenom: p.prenom || '',
    nom: p.nom || '',
    civilite: civ,
    fullName: `${civ} ${p.prenom} ${p.nom}`.trim(),
    shortName: `${p.prenom} ${p.nom}`.trim(),
    email: p.mailUniv || ''
  };
};
const parNom = (a, b) => a.shortName.localeCompare(b.shortName, 'fr');

const teachers = computed(() => dbPersonnels.value.map(versEnseignant).sort(parNom));

const getSemestreIdFromIriOrObj = (sem) => {
  if (!sem) return null;
  if (typeof sem === 'number') return sem;
  if (typeof sem === 'object' && sem.id) return sem.id;
  if (typeof sem === 'string') {
    const parts = sem.split('/');
    return parseInt(parts[parts.length - 1], 10) || null;
  }
  return null;
};

const mapPeriodToVue = (backendPeriod) => {
  let datesStr = '';
  if (backendPeriod.dateDebut && backendPeriod.dateFin) {
    const debut = new Date(backendPeriod.dateDebut).toLocaleDateString('fr-FR');
    const fin = new Date(backendPeriod.dateFin).toLocaleDateString('fr-FR');
    datesStr = `${debut} au ${fin}`;
  }

  const semProgId = getSemestreIdFromIriOrObj(backendPeriod.semestreProgramme);
  const semSaisieIds = (backendPeriod.semestresSaisie || []).map(getSemestreIdFromIriOrObj).filter(Boolean);
  const allSemIds = semProgId ? [semProgId, ...semSaisieIds.filter(id => id !== semProgId)] : semSaisieIds;
  const anneeUnivId = getSemestreIdFromIriOrObj(backendPeriod.anneeUniversitaire);

  const semObj = (typeof backendPeriod.semestreProgramme === 'object' && backendPeriod.semestreProgramme !== null)
    ? backendPeriod.semestreProgramme
    : dbSemestres.value.find(s => s.id === semProgId || s['@id'] === backendPeriod.semestreProgramme);

  const semLibelle = semObj?.libelle || backendPeriod.semestreProgramme?.libelle || 'Semestre non défini';
  const anneeObj = semObj?.annee;
  const diplomeObj = anneeObj?.pn?.diplome;
  const diplomeLibelle = diplomeObj?.sigle || diplomeObj?.libelle || anneeObj?.libelle || 'Diplôme non défini';

  const deptObj = backendPeriod.departement;
  const deptId = (typeof deptObj === 'object' && deptObj !== null)
    ? deptObj.id
    : (typeof deptObj === 'string'
      ? parseInt(deptObj.split('/').pop(), 10)
      : (diplomeObj?.departement?.id || userStore.departementDefaut?.id || null));
  const deptLibelle = (typeof deptObj === 'object' && deptObj !== null)
    ? (deptObj.libelle || '')
    : (userStore.departementDefaut?.libelle || '');
  const deptCouleur = (typeof deptObj === 'object' && deptObj !== null && deptObj.couleur)
    ? deptObj.couleur
    : (diplomeObj?.departement?.couleur
      || userStore.departements?.find(d => d.id === deptId)?.couleur
      || (userStore.departementDefaut?.id === deptId ? userStore.departementDefaut?.couleur : null)
      || null);

  // Responsable Principal resolution
  let mainRespName = 'Non renseigné';
  let mainRespIri = '';
  const mainResp = backendPeriod.responsablePrincipal;
  if (mainResp) {
    if (typeof mainResp === 'object') {
      mainRespIri = mainResp['@id'] || (mainResp.id ? `/api/personnels/${mainResp.id}` : '');
      if (mainResp.nom || mainResp.prenom) {
        mainRespName = `${mainResp.prenom || ''} ${mainResp.nom || ''}`.trim();
      } else if (mainRespIri && dbPersonnels.value.length > 0) {
        const found = dbPersonnels.value.find(p => p['@id'] === mainRespIri || p.id === mainResp.id);
        if (found) {
          mainRespName = `${found.prenom || ''} ${found.nom || ''}`.trim();
        }
      }
    } else if (typeof mainResp === 'string') {
      mainRespIri = mainResp;
      const pId = parseInt(mainResp.split('/').pop(), 10);
      const found = dbPersonnels.value.find(p => p['@id'] === mainResp || p.id === pId);
      if (found) {
        mainRespName = `${found.prenom || ''} ${found.nom || ''}`.trim();
      }
    }
  }

  // Co-responsables resolution
  const coResps = backendPeriod.coResponsables || [];
  const coRespsNames = coResps.map(c => {
    if (typeof c === 'object' && (c.nom || c.prenom)) {
      return `${c.prenom || ''} ${c.nom || ''}`.trim();
    }
    const cIri = typeof c === 'object' ? (c['@id'] || `/api/personnels/${c.id}`) : c;
    const pId = typeof c === 'object' ? c.id : parseInt(c.split('/').pop(), 10);
    const found = dbPersonnels.value.find(p => p['@id'] === cIri || p.id === pId);
    return found ? `${found.prenom || ''} ${found.nom || ''}`.trim() : 'Co-responsable';
  });
  const coRespsIris = coResps.map(c => (typeof c === 'object' ? (c['@id'] || `/api/personnels/${c.id}`) : c));

  const anneeUnivObj = (typeof backendPeriod.anneeUniversitaire === 'object' && backendPeriod.anneeUniversitaire !== null)
    ? backendPeriod.anneeUniversitaire
    : dbAnneeUnivs.value.find(a => a.id === anneeUnivId || a['@id'] === backendPeriod.anneeUniversitaire);
  const anneeUnivLibelle = anneeUnivObj?.libelle || (anneeUnivObj?.annee ? `${anneeUnivObj.annee}-${anneeUnivObj.annee + 1}` : (anneeUnivId ? `Année ${anneeUnivId}` : ''));

  return {
    id: backendPeriod.id,
    name: backendPeriod.libelle,
    type: backendPeriod.nbSemaines > 20 ? 'Alternance' : 'Stage',
    level: semLibelle,
    semestre: semLibelle,
    diplome: diplomeLibelle,
    semestreProgrammeIri: backendPeriod.semestreProgramme ? (backendPeriod.semestreProgramme['@id'] || (semProgId ? `/api/structure_semestres/${semProgId}` : '')) : '',
    semestreProgrammeId: semProgId,
    semestreIds: allSemIds,
    anneeUniversitaireId: anneeUnivId,
    departementId: deptId,
    departementLibelle: deptLibelle,
    departementCouleur: deptCouleur,
    dates: datesStr || 'Dates à définir',
    brouillon: backendPeriod.brouillon ?? false,
    dateDebut: backendPeriod.dateDebut?.substring(0, 10) || '',
    dateFin: backendPeriod.dateFin?.substring(0, 10) || '',
    minWeeks: backendPeriod.nbSemaines || 16,
    studentCount: backendPeriod.studentCount || 0,
    active: backendPeriod.actif ?? true,
    anneeUniv: anneeUnivLibelle || backendPeriod.anneeUniversitaire?.libelle || '',
    anneeUniversitaireIri: backendPeriod.anneeUniversitaire ? (backendPeriod.anneeUniversitaire['@id'] || (anneeUnivId ? `/api/structure_annee_universitaires/${anneeUnivId}` : '')) : '',
    responsablePrincipal: backendPeriod.responsablePrincipalNom || mainRespName,
    responsablePrincipalIri: mainRespIri,
    coResponsables: backendPeriod.coResponsablesNoms ?? coRespsNames,
    coResponsablesIris: coRespsIris,
    datesFlexibles: backendPeriod.datesFlexibles || false,
    commentaireLibre: backendPeriod.commentaireLibre || '',
    competencesVisees: backendPeriod.competencesVisees || '',
    evalEntreprise: backendPeriod.modalitesEvaluationEntreprise || '',
    evalPedagogique: backendPeriod.modalitesEvaluationPedagogique || '',
    encadrement: backendPeriod.modalitesEncadrement || '',
    documentsRendre: backendPeriod.documentsRendre || '',
    consignesFichiers: backendPeriod.consignesFichiers || [],
    interruptions: backendPeriod.periodesInterruption ? backendPeriod.periodesInterruption.map(i => ({
      dateDebut: i.dateDebut ? i.dateDebut.substring(0, 10) : '',
      dateFin: i.dateFin ? i.dateFin.substring(0, 10) : '',
      motif: i.motif
    })) : [],
    soutenances: backendPeriod.periodesSoutenance ? backendPeriod.periodesSoutenance.map(s => ({
      dateDebut: s.dateDebut ? s.dateDebut.substring(0, 10) : '',
      dateFin: s.dateFin ? s.dateFin.substring(0, 10) : '',
      dateRenduRapport: s.dateRenduRapport ? s.dateRenduRapport.substring(0, 10) : '',
      modalites: s.modalites
    })) : []
  };
};

const formatPeriodPayload = (formValue) => {
  const payload = {
    libelle: formValue.name,
    nbSemaines: parseInt(formValue.minWeeks) || 16,
    nbJours: (parseInt(formValue.minWeeks) || 16) * 5,
    brouillon: formValue.brouillon || false,
    dateDebut: formValue.dateDebut ? new Date(formValue.dateDebut).toISOString() : null,
    dateFin: formValue.dateFin ? new Date(formValue.dateFin).toISOString() : null,
    datesFlexibles: formValue.datesFlexibles || false,
    commentaireLibre: formValue.commentaireLibre || '',
    competencesVisees: formValue.competencesVisees || '',
    modalitesEvaluationEntreprise: formValue.evalEntreprise || '',
    modalitesEvaluationPedagogique: formValue.evalPedagogique || '',
    modalitesEncadrement: formValue.encadrement || '',
    documentsRendre: formValue.documentsRendre || '',
    consignesFichiers: formValue.consignesFichiers || [],
    actif: true
  };

  if (formValue.anneeUniversitaireIri) {
    payload.anneeUniversitaire = formValue.anneeUniversitaireIri;
  }
  if (formValue.semestreProgrammeIri) {
    payload.semestreProgramme = formValue.semestreProgrammeIri;
  }
  if (formValue.responsablePrincipalIri) {
    payload.responsablePrincipal = formValue.responsablePrincipalIri;
  }
  if (formValue.coResponsablesIris) {
    payload.coResponsables = formValue.coResponsablesIris;
  }

  if (formValue.interruptions) {
    payload.periodesInterruption = formValue.interruptions.map(i => ({
      dateDebut: i.dateDebut ? new Date(i.dateDebut).toISOString() : null,
      dateFin: i.dateFin ? new Date(i.dateFin).toISOString() : null,
      motif: i.motif
    }));
  }

  if (formValue.soutenances) {
    payload.periodesSoutenance = formValue.soutenances.map(s => ({
      dateDebut: s.dateDebut ? new Date(s.dateDebut).toISOString() : null,
      dateFin: s.dateFin ? new Date(s.dateFin).toISOString() : null,
      dateRenduRapport: s.dateRenduRapport ? new Date(s.dateRenduRapport).toISOString() : null,
      modalites: s.modalites
    }));
  }

  return payload;
};

// Lifecycle Data Loading
const loadAllData = async () => {
  isLoading.value = true;
  hasError.value = false;
  try {
    const years = await getAnneesUniversitairesService();
    dbAnneeUnivs.value = years || [];

    const semestresParams = { limit: 100 };
    if (!hasPermission('canViewAllDepartements') && userStore.departementDefaut?.id) {
      semestresParams.departement = userStore.departementDefaut.id;
    }
    const semestres = await getSemestresService(semestresParams);
    dbSemestres.value = semestres || [];

    // Le serveur ne renvoie que les périodes que l'utilisateur gère (toutes pour le super administrateur).
    const backendPeriods = await getStagePeriodesService({ geres: 1, pagination: false });
    allPeriods.value = (backendPeriods || []).map(mapPeriodToVue);

    // Département affiché : celui de la période demandée dans l'URL, sinon celui de l'utilisateur, sinon le premier.
    const routePeriodId = route.params.id ? parseInt(route.params.id, 10) : null;
    const routePeriod = routePeriodId ? allPeriods.value.find(p => p.id === routePeriodId) : null;
    const defautId = userStore.departementDefaut?.id;
    selectedDepartementId.value = routePeriod?.departementId
      ?? (departementOptions.value.some(d => d.id === defautId) ? defautId : (departementOptions.value[0]?.id ?? null));
    if (periods.value.length > 0) {
      selectedPeriodId.value = periods.value[0].id;
    }

    const activePeriod = periods.value.find(p => p.id === (routePeriodId || selectedPeriodId.value));
    const activeDeptId = activePeriod?.departementId || userStore.departementDefaut?.id;
    await loadPersonnelsForDepartment(activeDeptId);

    await fetchAllStudents();
    await syncRouteState();
  } catch (error) {
    console.error('Erreur au chargement des données:', error);
    hasError.value = true;
  } finally {
    isLoading.value = false;
  }
};

onMounted(() => {
  loadAllData();
});

// Reactive selected period configuration
const activePeriodName = computed(() => {
  const p = periods.value.find(p => p.id === selectedPeriodId.value);
  return p ? p.name : 'Période Sélectionnée';
});

// Reactively filter and merge students based on active selected period
const periodStudents = computed(() => {
  if (!selectedPeriodId.value) return [];
  const currentPeriod = periods.value.find(p => p.id === selectedPeriodId.value);
  if (!currentPeriod) return [];

  // 1. Existing StageEtudiant records for this period
  const existingStageStudents = students.value.filter(s => s.periodId === selectedPeriodId.value);
  const stageMapByEtudiantId = new Map();
  for (const se of existingStageStudents) {
    if (se.studentId) {
      stageMapByEtudiantId.set(se.studentId, se);
    }
  }

  // 2. All enrolled students for this period's semesters
  const enrolledStudents = [];
  const seenStudentIds = new Set();

  for (const semId of (currentPeriod.semestreIds || [])) {
    const list = semesterStudentsMap.value[semId] || [];
    for (const etu of list) {
      if (!seenStudentIds.has(etu.id)) {
        seenStudentIds.add(etu.id);
        enrolledStudents.push(etu);
      }
    }
  }

  // 3. Merge: For each enrolled student, use existing StageEtudiant or create default "Sans Stage"
  const result = [];
  for (const etu of enrolledStudents) {
    const existing = stageMapByEtudiantId.get(etu.id);
    if (existing) {
      result.push({
        ...existing,
        studentName: existing.studentName || `${etu.prenom} ${etu.nom}`.trim(),
      });
      stageMapByEtudiantId.delete(etu.id);
    } else {
      result.push({
        id: `sans-stage-${currentPeriod.id}-${etu.id}`,
        studentId: etu.id,
        studentName: `${etu.prenom} ${etu.nom}`.trim() || 'Étudiant inconnu',
        periodId: currentPeriod.id,
        hasStage: false,
        company: '-',
        siret: '',
        dates: '-',
        subject: '-',
        activities: '',
        supervisor: '-',
        salary: '-',
        conventionStatus: 'Aucune',
        tutor: 'Non affecté',
        tutorIri: '',
        inputAuthorized: false,
        dispense: false,
        motifDispense: '',
        reportUploaded: false,
        reportName: '',
        studentPhone: '',
        studentEmail: '',
        insuranceCompany: '',
        insurancePolicyNumber: '',
        companyPhone: '',
        companyAddress: {
          adresse: '',
          complement1: '',
          complement2: '',
          ville: '',
          codePostal: '',
          pays: 'France'
        },
        signatoryCivilite: 'M',
        signatoryPrenom: '',
        signatoryNom: '',
        signatoryTitle: '',
        signatoryEmail: '',
        signatoryPhone: '',
        tuteurSameAsSignatory: false,
        supervisorCivilite: 'M',
        supervisorPrenom: '',
        supervisorNom: '',
        supervisorFunction: '',
        supervisorEmail: '',
        supervisorPhone: '',
        startDate: '',
        endDate: '',
        weeklyHours: 35,
        salaryAmount: 0,
        amenagementStage: ''
      });
    }
  }

  // 4. Include any leftover StageEtudiant whose student wasn't in semester list (edge cases/historical)
  for (const leftover of stageMapByEtudiantId.values()) {
    result.push(leftover);
  }

  return result;
});

const getPeriodName = (periodId) => {
  const p = periods.value.find(p => p.id === periodId);
  return p ? p.name : 'Inconnue';
};

// Dynamic KPI computations for the selected Period
const kpis = computed(() => {
  const list = periodStudents.value;
  const total = list.length;
  const dispensed = list.filter(s => s.dispense).length;
  const placed = list.filter(s => s.hasStage).length + dispensed;
  const pending = list.filter(s => s.conventionStatus === 'En attente').length;
  const reports = list.filter(s => s.reportUploaded).length;
  const rate = total > 0 ? Math.round((placed / total) * 100) : 0;

  return {
    total,
    placed,
    dispensed,
    pending,
    reports,
    rate
  };
});

// Dossiers du département affiché (KPIs et demandes en attente du tableau de bord).
const departementStudents = computed(() => students.value.filter(s => periodIds.value.has(s.periodId)));

const globalKpis = computed(() => {
  const totalEnrolled = Object.values(semesterStudentsMap.value).flat().length;
  const list = departementStudents.value;
  const dispensed = list.filter(s => s.dispense).length;
  const placed = list.filter(s => s.hasStage).length + dispensed;
  const pending = list.filter(s => s.conventionStatus === 'En attente').length;
  const reports = list.filter(s => s.reportUploaded).length;
  const total = Math.max(totalEnrolled, list.length);
  const rate = total > 0 ? Math.round((placed / total) * 100) : 0;

  return {
    total,
    placed,
    dispensed,
    pending,
    reports,
    rate
  };
});

const pendingConventions = computed(() => {
  return departementStudents.value.filter(s => s.conventionStatus === 'En attente');
});

const activePeriodDatesAndInfo = computed(() => {
  const p = periods.value.find(p => p.id === selectedPeriodId.value);
  if (!p) return '';
  return `${p.dates} — Niveau : ${p.level} — Responsable : ${p.responsablePrincipal}`;
});

// Dialog state: create/edit period
const showCreatePeriodDialog = ref(false);
const isEditing = ref(false);
const editingPeriodId = ref(null);

const editingPeriod = computed(() => {
  if (!isEditing.value || !editingPeriodId.value) return null;
  return periods.value.find(p => p.id === editingPeriodId.value) || null;
});

// Semestres proposés dans le formulaire : ceux du département de la période modifiée,
// ou, à la création, du département sélectionné dans le layout.
const formSemestres = ref([]);
const loadFormSemestres = async (departementId) => {
  formSemestres.value = [];
  if (!departementId) return;
  try {
    formSemestres.value = (await getSemestresService({ departement: departementId, limit: 100 })) || [];
  } catch (error) {
    console.error('Erreur lors du chargement des semestres du département:', error);
    toast.add({ severity: 'error', summary: 'Erreur', detail: 'Impossible de charger les semestres du département.', life: 3000 });
  }
};

const openCreatePeriodDialog = () => {
  isEditing.value = false;
  editingPeriodId.value = null;
  loadFormSemestres(userStore.departementDefaut?.id);
  showCreatePeriodDialog.value = true;
};

const openEditPeriodDialog = (p) => {
  isEditing.value = true;
  editingPeriodId.value = p.id;
  loadFormSemestres(p.departementId);
  showCreatePeriodDialog.value = true;
};

const handleUpdateStudent = async ({ id, changes }) => {
  const student = periodStudents.value.find(s => s.id === id) || students.value.find(s => s.id === id);
  if (!student) return;

  const isTemp = typeof id === 'string' && id.startsWith('sans-stage-');

  try {
    // 1. If student personal details are changed, update Etudiant entity first
    if (student.studentId && (changes.studentPhone !== undefined || changes.studentEmail !== undefined)) {
      // Les coordonnées vides ne sont pas envoyées : elles effaceraient celles du profil.
      const coordonnees = {};
      if (changes.studentPhone) coordonnees.tel1 = changes.studentPhone;
      if (changes.studentEmail) coordonnees.mailPerso = changes.studentEmail;
      if (Object.keys(coordonnees).length) {
        await updateEtudiantService(student.studentId, coordonnees, '', false);
      }
    }

    // 2. Prepare payload for StageEtudiant patch / post
    const patchPayload = {};

    // Map status change
    if (changes.conventionStatus !== undefined) {
      const isAuth = changes.inputAuthorized !== undefined ? changes.inputAuthorized : student.inputAuthorized;
      const backendStatus = mapVueStatusToBackend(changes.conventionStatus, isAuth);
      // Les dates de traitement (validation, envoi, réception…) sont posées par le serveur.
      patchPayload.etatStage = backendStatus;
    }

    // Motif communiqué à l'étudiant en cas de refus
    if (changes.motifRefus !== undefined) {
      patchPayload.motifRefus = changes.motifRefus;
    }

    if (changes.motifDispense !== undefined) {
      patchPayload.motifDispense = changes.motifDispense || null;
    }

    // Map input authorization toggling
    if (changes.inputAuthorized !== undefined && changes.conventionStatus === undefined) {
      patchPayload.etatStage = changes.inputAuthorized ? 'ETAT_STAGE_AUTORISE' : 'ETAT_STAGE_INCOMPLET';
    }

    // Map academic tutor assignment
    if (changes.tutor !== undefined) {
      if (!changes.tutor || changes.tutor === 'Non affecté') {
        patchPayload.tuteurUniversitaire = null;
      } else if (changes.tutorIri) {
        patchPayload.tuteurUniversitaire = changes.tutorIri;
      } else {
        const teacher = dbPersonnels.value.map(p => {
          const civ = p.civilite || 'M.';
          return {
            iri: p['@id'],
            fullName: `${civ} ${p.prenom} ${p.nom}`.trim(),
            shortName: `${p.prenom} ${p.nom}`.trim()
          };
        }).find(t => t.fullName === changes.tutor || t.shortName === changes.tutor || t.iri === changes.tutor);

        patchPayload.tuteurUniversitaire = teacher ? teacher.iri : null;
      }
    }

    // Map reset or delete submission (clearing internship details)
    if (changes.hasStage === false) {
      patchPayload.sujetStage = null;
      patchPayload.activites = null;
      patchPayload.amenagementStage = null;
      patchPayload.dateDebutStage = null;
      patchPayload.dateFinStage = null;
      patchPayload.entreprise = null;
      patchPayload.tuteur = null;
      patchPayload.tuteurUniversitaire = null;
      patchPayload.assuranceCompagnie = null;
      patchPayload.assuranceNumero = null;
      patchPayload.etatStage = changes.inputAuthorized === false ? 'ETAT_STAGE_INCOMPLET' : 'ETAT_STAGE_AUTORISE';
    } else {
      // Standard edit form save
      if (changes.subject !== undefined) patchPayload.sujetStage = changes.subject;
      if (changes.activities !== undefined) patchPayload.activites = changes.activities;
      if (changes.amenagementStage !== undefined) patchPayload.amenagementStage = changes.amenagementStage;

      if (changes.startDate !== undefined) {
        patchPayload.dateDebutStage = changes.startDate ? new Date(changes.startDate).toISOString() : null;
      }
      if (changes.endDate !== undefined) {
        patchPayload.dateFinStage = changes.endDate ? new Date(changes.endDate).toISOString() : null;
      }

      if (Number(changes.weeklyHours) > 0) patchPayload.dureeHebdomadaire = parseFloat(changes.weeklyHours);
      if (changes.salaryAmount !== undefined && changes.salaryAmount !== null && changes.salaryAmount !== '') {
        patchPayload.gratification = parseFloat(changes.salaryAmount) > 0;
        patchPayload.gratificationMontant = parseFloat(changes.salaryAmount);
      }
      if (changes.insuranceCompany !== undefined) patchPayload.assuranceCompagnie = changes.insuranceCompany;
      if (changes.insurancePolicyNumber !== undefined) patchPayload.assuranceNumero = changes.insurancePolicyNumber;

      // Nested Entreprise write
      const saisi = (...valeurs) => valeurs.some(v => (v || '').trim() !== '');
      const signataireSaisi = saisi(changes.signatoryPrenom, changes.signatoryNom, changes.signatoryTitle, changes.signatoryEmail, changes.signatoryPhone);
      if (signataireSaisi || saisi(changes.companyName, changes.companySiret, changes.companyAddress?.adresse)) {
        patchPayload.entreprise = {
          raisonSociale: changes.companyName || '',
          siret: changes.companySiret || '',
          adresse: changes.companyAddress?.adresse ? {
            adresse: changes.companyAddress.adresse || '',
            complement1: changes.companyAddress.complement1 || '',
            complement2: changes.companyAddress.complement2 || '',
            ville: changes.companyAddress.ville || '',
            codePostal: changes.companyAddress.codePostal || '',
            pays: changes.companyAddress.pays || 'France'
          } : null,
          responsable: signataireSaisi ? {
            civilite: changes.signatoryCivilite || '',
            prenom: changes.signatoryPrenom || '',
            nom: changes.signatoryNom || '',
            fonction: changes.signatoryTitle || '',
            email: changes.signatoryEmail || '',
            telephone: changes.signatoryPhone || ''
          } : null
        };
      }

      // Nested Contact (tuteur/supervisor) write
      if (saisi(changes.supervisorPrenom, changes.supervisorNom, changes.supervisorFunction, changes.supervisorEmail, changes.supervisorPhone)) {
        patchPayload.tuteur = {
          civilite: changes.supervisorCivilite || '',
          prenom: changes.supervisorPrenom || '',
          nom: changes.supervisorNom || '',
          fonction: changes.supervisorFunction || '',
          email: changes.supervisorEmail || '',
          telephone: changes.supervisorPhone || ''
        };
      }
    }

    // 3. Make patch or create call to API Platform
    if (isTemp) {
      const stagePeriodeIri = `/api/stage_periodes/${student.periodId}`;
      const etudiantIri = `/api/etudiants/${student.studentId}`;
      const isAuth = changes.inputAuthorized !== undefined ? changes.inputAuthorized : student.inputAuthorized;
      const backendStatus = changes.conventionStatus !== undefined
        ? mapVueStatusToBackend(changes.conventionStatus, isAuth)
        : (isAuth ? 'ETAT_STAGE_AUTORISE' : 'ETAT_STAGE_INCOMPLET');

      const createPayload = {
        stagePeriode: stagePeriodeIri,
        etudiant: etudiantIri,
        etatStage: backendStatus,
        dureeHebdomadaire: changes.weeklyHours ? parseFloat(changes.weeklyHours) : 35,
        gratification: (changes.salaryAmount && parseFloat(changes.salaryAmount) > 0) || false,
        gratificationMontant: changes.salaryAmount ? parseFloat(changes.salaryAmount) : 0,
        ...patchPayload
      };
      await createStageEtudiantService(createPayload, false);
    } else if (Object.keys(patchPayload).length > 0) {
      await updateStageEtudiantService(id, patchPayload, false);
    }

    // 4. Reload all students to get updated status and database structure
    await fetchAllStudents();
    toast.add({ severity: 'success', summary: 'Succès', detail: 'Modifications synchronisées avec succès.', life: 3000 });

  } catch (error) {
    console.error('Erreur lors de la mise à jour de l\'étudiant:', error);
    toast.add({ severity: 'error', summary: 'Modification refusée', detail: messageErreurApi(error, 'Impossible de synchroniser les modifications avec le serveur.'), life: 6000 });
    // L'écran a pu afficher le changement par avance : on recharge l'état réel.
    await fetchAllStudents();
  }
};

const savePeriod = async (formValue) => {
  const payload = formatPeriodPayload(formValue);

  try {
    if (isEditing.value) {
      const updated = await updateStagePeriodeService(editingPeriodId.value, payload, false);
      const index = allPeriods.value.findIndex(p => p.id === editingPeriodId.value);
      if (index !== -1 && updated) {
        allPeriods.value[index] = mapPeriodToVue(updated);
        toast.add({
          severity: 'success',
          summary: formValue.brouillon ? 'Brouillon enregistré' : 'Période mise à jour',
          detail: `La période "${formValue.name}" a été enregistrée.`,
          life: 3000
        });
      }
    } else {
      const created = await createStagePeriodeService(payload, false);
      if (created) {
        const nouvelle = mapPeriodToVue(created);
        allPeriods.value.push(nouvelle);
        if (nouvelle.departementId && nouvelle.departementId !== selectedDepartementId.value) {
          selectedDepartementId.value = nouvelle.departementId;
          await fetchAllStudents();
        }
        if (periods.value.length === 1) {
          selectedPeriodId.value = periods.value[0].id;
        }
        toast.add({
          severity: 'success',
          summary: formValue.brouillon ? 'Brouillon enregistré' : 'Période créée',
          detail: formValue.brouillon
            ? 'Vous et le responsable principal êtes les seuls à voir ce brouillon.'
            : 'La nouvelle période universitaire a été ajoutée.',
          life: 3000
        });
      }
    }
    showCreatePeriodDialog.value = false;
  } catch (error) {
    console.error('Error saving period:', error);
    toast.add({ severity: 'error', summary: 'Erreur d\'enregistrement', detail: 'Une erreur s\'est produite lors de la sauvegarde.', life: 4000 });
  }
};

// La confirmation est portée par ButtonDelete dans PeriodsTab.
const confirmDeletePeriod = async (p) => {
  {
    try {
      await deleteStagePeriodeService(p.id, false);
      allPeriods.value = allPeriods.value.filter(item => item.id !== p.id);
      if (selectedPeriodId.value === p.id && periods.value.length > 0) {
        selectedPeriodId.value = periods.value[0].id;
      }
      toast.add({ severity: 'success', summary: 'Supprimé', detail: 'La période a été supprimée.', life: 3000 });
    } catch (error) {
      console.error('Error deleting period:', error);
      toast.add({ severity: 'error', summary: 'Erreur', detail: 'Impossible de supprimer la période.', life: 4000 });
    }
  }
};
</script>

<template>
  <div class="space-y-6">

    <!-- 1. Header component for General Dashboard -->
    <HeaderComponent v-if="viewMode === 'dashboard'" :icon="ChartBarIcon" color="indigo"
      titre="Espace Responsable des Stages"
      description="Gérez les conventions de stage, supervisez le parcours des étudiants et paramétrez les périodes.">
      <template #actions>
        <PermissionGuard permission="ROLE_STAGE_MANAGER">
          <ActionButtonVertical :icon="UsersIcon" label="Suivis par enseignant" to="/stage/responsable/suivis" />
        </PermissionGuard>
      </template>
    </HeaderComponent>

    <!-- 2. Header component for Specific Period View -->
    <HeaderComponent v-else :icon="CalendarIcon" color="violet" :titre="activePeriodName"
      :description="activePeriodDatesAndInfo">
    </HeaderComponent>

    <!-- Content loading state -->
    <SimpleSkeleton v-if="isLoading" class="!w-full !h-96" />

    <ErrorState v-else-if="hasError" compact />

    <div v-else>
      <!-- TABLEAU DE BORD GÉNÉRAL (viewMode === 'dashboard') -->
      <div v-if="viewMode === 'dashboard'" class="space-y-6 animate-fade-in">
        <PermissionGuard permission="isSuperAdmin">
          <AlerteResponsablesSansRole />
        </PermissionGuard>

        <!-- Département affiché (sélecteur si l'utilisateur gère plusieurs départements, ou super administrateur) -->
        <div v-if="departementOptions.length > 1"
          class="bg-white dark:bg-slate-800 p-4 border border-slate-100 dark:border-slate-700/60 rounded-3xl shadow-sm flex flex-wrap items-center gap-3">
          <label for="stage-departement" class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Département</label>
          <DepartementSelect
            input-id="stage-departement"
            :model-value="selectedDepartementId"
            :departements="departementOptions"
            filter
            class="w-64"
            @update:model-value="changeDepartement"
          />
          <span class="text-[10px] text-slate-400 italic">{{ periods.length }} période(s) dans ce département</span>
        </div>

        <!-- KPIs Globaux -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
          <Kpi :value="globalKpis.total" label="Total Étudiants" :icon="UsersIcon" color="indigo" />
          <Kpi :value="globalKpis.placed" :description="globalKpis.dispensed ? `dont ${globalKpis.dispensed} dispensé(s)` : ''" label="Étudiants Placés" :icon="CheckCircleIcon" color="green" />
          <Kpi :value="globalKpis.rate + '%'" label="Taux de Placement" :icon="ChartBarIcon" color="purple" />
          <Kpi :value="globalKpis.pending" label="Conventions à Valider" :icon="ClockIcon" color="yellow" />
        </div>

        <!-- Section: Dernières actualités sur les conventions -->
        <Card title="Demandes de conventions en attente de traitement"
          subtitle="Dossiers récemment déposés nécessitant votre approbation ou relecture." :icon="BellIcon"
          color="amber">
          <div class="space-y-3">
            <div v-if="pendingConventions.length > 0" class="divide-y divide-slate-100 dark:divide-slate-700/50">
              <div v-for="c in pendingConventions" :key="c.id"
                class="flex flex-wrap justify-between items-center py-3 gap-3 first:pt-0 last:pb-0">
                <div class="flex items-start gap-3 min-w-0">
                  <div
                    class="w-8 h-8 rounded-full bg-amber-50 dark:bg-amber-950/30 text-amber-600 dark:text-amber-400 flex items-center justify-center shrink-0">
                    <DocumentIcon class="w-4 h-4" />
                  </div>
                  <div class="min-w-0">
                    <span class="font-bold text-slate-800 dark:text-slate-200 text-xs block">
                      {{ c.studentName }}
                    </span>
                    <span class="text-[10px] text-slate-400 block mt-0.5">
                      {{ c.company }} — Période : <strong class="text-slate-600 dark:text-slate-300">{{ getPeriodName(c.periodId) }}</strong>
                    </span>
                  </div>
                </div>
                <button @click="enterPeriod({ id: c.periodId })"
                  class="py-1.5 px-3 bg-violet-600 hover:bg-violet-700 text-white font-bold rounded-xl text-[10px] transition-all flex items-center gap-1 cursor-pointer border-0 shadow-sm">
                  <span>Instruire la demande</span>
                  <ArrowRightIcon class="w-2.5 h-2.5" />
                </button>
              </div>
            </div>
            <EmptyState v-else compact color="emerald" icon="pi pi-check-circle" title="Tout est à jour"
              description="Aucune demande de convention en attente d'instruction." />
          </div>
        </Card>

        <!-- Liste des Périodes -->
        <PeriodsTab :periods="periods" @create="openCreatePeriodDialog" @edit="openEditPeriodDialog"
          @delete="confirmDeletePeriod" @select="enterPeriod" />
      </div>

      <!-- VUE DÉTAILLÉE PAR PÉRIODE (viewMode === 'period') -->
      <div v-else class="space-y-6">

        <!-- Active Period Dropdown Switcher (Always Visible for quick context switcher) -->
        <div
          class="bg-white dark:bg-slate-800 p-4 border border-slate-100 dark:border-slate-700/60 rounded-3xl shadow-sm flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
          <div class="flex items-center gap-3 w-full sm:w-auto">
            <div
              class="w-8 h-8 rounded-lg bg-violet-50 dark:bg-violet-950 flex items-center justify-center text-violet-600 shrink-0">
              <FunnelIcon class="w-4 h-4" />
            </div>
            <div class="flex-1 sm:flex-initial">
              <label class="text-[10px] font-bold text-slate-400 block uppercase tracking-wider">Filtrer par Période
                Académique</label>
              <div class="flex items-center gap-3">
                <!-- Quick switch dropdown -->
                <Select v-slot:default v-model="selectedPeriodId" :options="periods" optionLabel="name" optionValue="id"
                  placeholder="Changer de période"
                  class="w-64 text-xs font-semibold bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl" />
              </div>
            </div>
          </div>

          <div class="text-[10px] text-slate-400 dark:text-slate-500 font-mono italic">
            Sujets & indicateurs synchronisés sur la période sélectionnée.
          </div>
        </div>

        <!-- Tabs for Period Features -->
        <div
          class="bg-slate-100 dark:bg-slate-800 p-1 rounded-2xl flex gap-1 w-full md:w-auto self-start border border-slate-200/20 dark:border-slate-700/50">
          <button @click="activeTab = 'students'"
            :class="['px-4 py-2.5 rounded-xl text-xs font-bold transition-all duration-200 flex items-center justify-center gap-2 border-0 cursor-pointer flex-1 md:flex-initial', activeTab === 'students' ? 'bg-white dark:bg-slate-700 text-slate-900 dark:text-white shadow-sm' : 'text-slate-500 hover:text-slate-800 dark:hover:text-slate-200 bg-transparent']">
            <UsersIcon class="w-3.5 h-3.5" />
            <span>Étudiants & Suivis</span>
          </button>
          <button @click="activeTab = 'info'"
            :class="['px-4 py-2.5 rounded-xl text-xs font-bold transition-all duration-200 flex items-center justify-center gap-2 border-0 cursor-pointer flex-1 md:flex-initial', activeTab === 'info' ? 'bg-white dark:bg-slate-700 text-slate-900 dark:text-white shadow-sm' : 'text-slate-500 hover:text-slate-800 dark:hover:text-slate-200 bg-transparent']">
            <Cog6ToothIcon class="w-3.5 h-3.5" />
            <span>Informations & Config</span>
          </button>
          <button @click="activeTab = 'stats'"
            :class="['px-4 py-2.5 rounded-xl text-xs font-bold transition-all duration-200 flex items-center justify-center gap-2 border-0 cursor-pointer flex-1 md:flex-initial', activeTab === 'stats' ? 'bg-white dark:bg-slate-700 text-slate-900 dark:text-white shadow-sm' : 'text-slate-500 hover:text-slate-800 dark:hover:text-slate-200 bg-transparent']">
            <ChartBarIcon class="w-3.5 h-3.5" />
            <span>Analyses & Stats</span>
          </button>
        </div>

        <!-- Content rendering based on Active Tab -->
        <div>
          <StudentsTab v-if="activeTab === 'students'" class="animate-fade-in" :periods="periods"
            v-model:selectedPeriodId="selectedPeriodId" :period-students="periodStudents" :kpis="kpis"
            :teachers="teachers" :active-period-name="activePeriodName" @update-student="handleUpdateStudent" />

          <PeriodInfoTab v-if="activeTab === 'info'" class="animate-fade-in"
            :period="periods.find(p => p.id === selectedPeriodId) || {}" @edit="openEditPeriodDialog" />

          <StatsTab v-if="activeTab === 'stats'" class="animate-fade-in" :kpis="kpis" :students="periodStudents"
            :active-period-name="activePeriodName" />
        </div>
      </div>
    </div>

    <!-- Period Form Dialog -->
    <PeriodFormDialog v-model:visible="showCreatePeriodDialog" :period="editingPeriod" :db-annee-univs="dbAnneeUnivs"
      :db-semestres="formSemestres" :departement-id="editingPeriod?.departementId ?? userStore.departementDefaut?.id ?? null"
      :responsable-par-defaut="userStore.user?.['@id'] || ''"
      @save="savePeriod" />
  </div>
</template>
