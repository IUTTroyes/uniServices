<script setup>
import Tag from 'primevue/tag';
import Button from 'primevue/button';
import Dialog from 'primevue/dialog';
import { useConfirmation } from '@composables/useConfirmation';
import { dateFr, tagStatut } from '@/utils/stage';
import { rappelRechercheStageService } from '../../../service/stage_etudiant';
import { useTauxGratification } from '../../../composables/useTauxGratification';
import EvaluationEntreprisePanel from '@/components/EvaluationEntreprisePanel.vue';
import { ref, computed } from 'vue';
import { useToast } from 'primevue/usetoast';
import AutoComplete from 'primevue/autocomplete';
import { ButtonDelete, Kpi, Card, EmptyState, ValidatedInput, DateRangeInput, validationRules } from '@components';
import { useDureeStage } from '../../../composables/useDureeStage';
import { erreursConvention, reglesConvention } from '../../../utils/controlesConvention';
import {
  ArrowDownTrayIcon,
  ChartBarIcon,
  ChatBubbleLeftRightIcon,
  DocumentIcon,
  ClockIcon,
  UserGroupIcon,
  FunnelIcon,
  ArrowPathIcon,
  EyeIcon,
  PrinterIcon,
  PencilIcon,
  CheckCircleIcon,
  CheckIcon,
  UsersIcon,
  MagnifyingGlassIcon,
  PlusIcon,
  TrashIcon,
  XMarkIcon,
  PencilSquareIcon,
  UserIcon,
  BriefcaseIcon,
  IdentificationIcon,
  InformationCircleIcon,
  EnvelopeIcon,
  XCircleIcon,
  DocumentCheckIcon,
  BuildingOffice2Icon,
} from '@heroicons/vue/24/outline';
import { DialogHeader, FormSection } from '../../../components/Form';

const props = defineProps({
  periods: {
    type: Array,
    required: true
  },
  selectedPeriodId: {
    type: [Number, String],
    required: true
  },
  periodStudents: {
    type: Array,
    required: true
  },
  kpis: {
    type: Object,
    required: true
  },
  teachers: {
    type: Array,
    required: true
  },
  activePeriodName: {
    type: String,
    required: true
  }
});

const emit = defineEmits(['update:selectedPeriodId', 'update-student']);

const toast = useToast();
const { confirmer } = useConfirmation();

import { FilterMatchMode } from '@primevue/core/api';

const filters = ref({
  global: { value: null, matchMode: FilterMatchMode.CONTAINS },
  studentName: { value: null, matchMode: FilterMatchMode.CONTAINS },
  company: { value: null, matchMode: FilterMatchMode.CONTAINS },
  tutor: { value: null, matchMode: FilterMatchMode.CONTAINS },
  conventionStatus: { value: null, matchMode: FilterMatchMode.EQUALS },
  reportUploaded: { value: null, matchMode: FilterMatchMode.EQUALS }
});

const localSelectedPeriodId = computed({
  get: () => props.selectedPeriodId,
  set: (val) => emit('update:selectedPeriodId', val)
});

// Dialog state: review request
const selectedRequest = ref(null);
const showReviewDialog = ref(false);
const tutorSelect = ref('');
const rejectReason = ref('');

const filteredTutors = ref([]);
const searchTutors = (event) => {
  const query = (event.query || '').trim().toLowerCase();
  if (!query) {
    filteredTutors.value = [...props.teachers];
  } else {
    filteredTutors.value = props.teachers.filter(t =>
      (t.fullName && t.fullName.toLowerCase().includes(query)) ||
      (t.shortName && t.shortName.toLowerCase().includes(query)) ||
      (t.nom && t.nom.toLowerCase().includes(query)) ||
      (t.prenom && t.prenom.toLowerCase().includes(query))
    );
  }
};

const optionsTuteurs = computed(() => props.teachers.map(t => ({ label: t.fullName, value: t.iri })));
const getSelectedTutorName = () => props.teachers.find(t => t.iri === tutorSelect.value)?.fullName || '';

const { taux: tauxMinimal } = useTauxGratification(() => props.selectedPeriodId);

// local form state for proofreading & editing
const editForm = ref({
  studentPhone: '',
  studentEmail: '',
  insuranceCompany: '',
  insurancePolicyNumber: '',
  companyName: '',
  companySiret: '',
  companyPhone: '',
  companyAddress: {
    adresse: '',
    complement1: '',
    complement2: '',
    ville: '',
    codePostal: '',
    pays: 'France'
  },
  signatoryCivilite: '',
  signatoryPrenom: '',
  signatoryNom: '',
  signatoryTitle: '',
  signatoryEmail: '',
  signatoryPhone: '',
  tuteurSameAsSignatory: false,
  supervisorCivilite: '',
  supervisorPrenom: '',
  supervisorNom: '',
  supervisorFunction: '',
  supervisorEmail: '',
  supervisorPhone: '',
  startDate: '',
  endDate: '',
  weeklyHours: 35,
  salaryAmount: null,
  subject: '',
  activities: '',
  amenagementStage: ''
});

const openReviewRequest = (student) => {
  selectedRequest.value = student;
  const foundTeacher = props.teachers.find(t => t.fullName === student.tutor || t.shortName === student.tutor);
  tutorSelect.value = foundTeacher?.iri ?? null;
  rejetChoisi.value = false;
  controle.value = null;
  rejectReason.value = '';

  // Seules les données du dossier sont reprises : un champ vide le reste, sinon il serait enregistré tel quel.
  editForm.value = {
    studentPhone: student.studentPhone || '',
    studentEmail: student.studentEmail || '',
    insuranceCompany: student.insuranceCompany || '',
    insurancePolicyNumber: student.insurancePolicyNumber || '',
    companyPhone: student.companyPhone || '',
    signatoryCivilite: student.signatoryCivilite || '',
    signatoryPrenom: student.signatoryPrenom || '',
    signatoryNom: student.signatoryNom || '',
    signatoryTitle: student.signatoryTitle || '',
    signatoryEmail: student.signatoryEmail || '',
    signatoryPhone: student.signatoryPhone || '',
    supervisorCivilite: student.supervisorCivilite || '',
    supervisorPrenom: student.supervisorPrenom || '',
    supervisorNom: student.supervisorNom || '',
    supervisorFunction: student.supervisorFunction || '',
    supervisorEmail: student.supervisorEmail || '',
    supervisorPhone: student.supervisorPhone || '',
    startDate: student.startDate || '',
    endDate: student.endDate || '',
    activities: student.activities || '',
    amenagementStage: student.amenagementStage || '',
    companyName: student.company && student.company !== '-' ? student.company : '',
    companySiret: student.siret || '',
    companyAddress: { adresse: '', complement1: '', complement2: '', ville: '', codePostal: '', pays: 'France', ...student.companyAddress },
    tuteurSameAsSignatory: student.tuteurSameAsSignatory ?? false,
    weeklyHours: student.weeklyHours || 35,
    salaryAmount: student.salaryAmount || null,
    subject: student.subject && student.subject !== '-' ? student.subject : ''
  };

  showReviewDialog.value = true;
};

// Contrôles : le format à l'enregistrement, et en plus les champs obligatoires à la validation.
const regles = computed(() => reglesConvention(tauxMinimal.value));
const controle = ref(null); // null, 'format' ou 'complet' : ce qui a été demandé en dernier
const erreurs = computed(() => (controle.value
  ? erreursConvention(editForm.value, tauxMinimal.value, controle.value === 'complet')
  : []));

const controler = (niveau) => {
  controle.value = niveau;
  if (!erreurs.value.length) return true;
  toast.add({ severity: 'warn', summary: 'Champs à corriger', detail: erreurs.value.map(e => e.libelle).join(', '), life: 6000 });
  return false;
};

const { bilan: duree } = useDureeStage(() => ({
  debut: editForm.value.startDate,
  fin: editForm.value.endDate,
  periode: props.selectedPeriodId
}));

const saveEdits = (silent = false) => {
  if (!silent && !controler('format')) return;
  if (editForm.value.tuteurSameAsSignatory) {
    editForm.value.supervisorCivilite = editForm.value.signatoryCivilite;
    editForm.value.supervisorPrenom = editForm.value.signatoryPrenom;
    editForm.value.supervisorNom = editForm.value.signatoryNom;
    editForm.value.supervisorFunction = editForm.value.signatoryTitle;
    editForm.value.supervisorEmail = editForm.value.signatoryEmail;
    editForm.value.supervisorPhone = editForm.value.signatoryPhone;
  }

  const formatDateFR = dateFr;
  const datesFormatted = `${formatDateFR(editForm.value.startDate)} au ${formatDateFR(editForm.value.endDate)}`;
  const supervisorFormatted = `${editForm.value.supervisorCivilite}. ${editForm.value.supervisorPrenom} ${editForm.value.supervisorNom}`;
  const salaryFormatted = `${editForm.value.salaryAmount} €/h`;

  const updatedChanges = {
    company: editForm.value.companyName,
    siret: editForm.value.companySiret,
    dates: datesFormatted,
    subject: editForm.value.subject,
    activities: editForm.value.activities,
    supervisor: supervisorFormatted,
    salary: salaryFormatted,
    tutor: getSelectedTutorName() || 'Non affecté',

    studentPhone: editForm.value.studentPhone,
    studentEmail: editForm.value.studentEmail,
    insuranceCompany: editForm.value.insuranceCompany,
    insurancePolicyNumber: editForm.value.insurancePolicyNumber,
    companyPhone: editForm.value.companyPhone,
    companyAddress: { ...editForm.value.companyAddress },
    signatoryCivilite: editForm.value.signatoryCivilite,
    signatoryPrenom: editForm.value.signatoryPrenom,
    signatoryNom: editForm.value.signatoryNom,
    signatoryTitle: editForm.value.signatoryTitle,
    signatoryEmail: editForm.value.signatoryEmail,
    signatoryPhone: editForm.value.signatoryPhone,
    tuteurSameAsSignatory: editForm.value.tuteurSameAsSignatory,
    supervisorCivilite: editForm.value.supervisorCivilite,
    supervisorPrenom: editForm.value.supervisorPrenom,
    supervisorNom: editForm.value.supervisorNom,
    supervisorFunction: editForm.value.supervisorFunction,
    supervisorEmail: editForm.value.supervisorEmail,
    supervisorPhone: editForm.value.supervisorPhone,
    startDate: editForm.value.startDate,
    endDate: editForm.value.endDate,
    weeklyHours: editForm.value.weeklyHours,
    salaryAmount: editForm.value.salaryAmount,
    amenagementStage: editForm.value.amenagementStage
  };

  emit('update-student', {
    id: selectedRequest.value.id,
    changes: updatedChanges
  });

  Object.assign(selectedRequest.value, updatedChanges);

  if (!silent) {
    toast.add({
      severity: 'success',
      summary: 'Modifications enregistrées',
      detail: 'Les détails de la convention ont été mis à jour avec succès.',
      life: 3000
    });
  }
};

const approveRequest = () => {
  if (!controler('complet')) return;
  // Save edits first
  saveEdits(true);

  const assignedTutorName = getSelectedTutorName() || 'Non affecté';
  const assignedTutorIri = tutorSelect.value || undefined;

  emit('update-student', {
    id: selectedRequest.value.id,
    changes: {
      conventionStatus: 'Validée',
      tutor: assignedTutorName,
      tutorIri: assignedTutorIri
    }
  });

  selectedRequest.value.conventionStatus = 'Validée';
  selectedRequest.value.tutor = assignedTutorName;
  if (assignedTutorIri) {
    selectedRequest.value.tutorIri = assignedTutorIri;
  }

  toast.add({
    severity: 'success',
    summary: 'Convention Validée',
    detail: `La demande de ${selectedRequest.value.studentName} a été approuvée. Tuteur : ${assignedTutorName}.`,
    life: 4000
  });
  showReviewDialog.value = false;
};

const rejetChoisi = ref(false);
const choisirRejet = () => {
  rejectReason.value = '';
  rejetChoisi.value = true;
};

const rejectRequest = () => {
  if (!rejectReason.value.trim()) {
    toast.add({ severity: 'warn', summary: 'Erreur', detail: 'Veuillez saisir un motif de rejet.', life: 3000 });
    return;
  }

  emit('update-student', {
    id: selectedRequest.value.id,
    changes: {
      conventionStatus: 'Rejetée',
      motifRefus: rejectReason.value.trim()
    }
  });

  selectedRequest.value.conventionStatus = 'Rejetée';

  toast.add({
    severity: 'error',
    summary: 'Convention Rejetée',
    detail: `La demande de ${selectedRequest.value.studentName} a été rejetée. Motif : ${rejectReason.value}`,
    life: 4000
  });
  showReviewDialog.value = false;
};

const resetStudentSubmission = async () => {
  if (await confirmer({
    message: `Réinitialiser la saisie de ${selectedRequest.value.studentName} ? Toutes ses données saisies seront effacées, mais il pourra de nouveau saisir sa demande immédiatement.`,
    titre: 'Réinitialiser la saisie', libelle: 'Réinitialiser', danger: true
  })) {
    emit('update-student', {
      id: selectedRequest.value.id,
      changes: {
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
        inputAuthorized: true, // Keep authorized
        reportUploaded: false,
        reportName: '',
        studentPhone: '',
        studentEmail: '',
        insuranceCompany: '',
        insurancePolicyNumber: '',
        companyPhone: '',
        companyAddress: { adresse: '', complement1: '', complement2: '', ville: '', codePostal: '', pays: 'France' },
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
        salaryAmount: tauxMinimal.value,
        amenagementStage: ''
      }
    });

    toast.add({
      severity: 'info',
      summary: 'Saisie réinitialisée',
      detail: `La saisie de ${selectedRequest.value.studentName} a été vidée. La saisie reste autorisée.`,
      life: 3500
    });
    showReviewDialog.value = false;
  }
};

const deleteStudentSubmission = async () => {
  {
    emit('update-student', {
      id: selectedRequest.value.id,
      changes: {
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
        inputAuthorized: false, // Revoke authorization
        reportUploaded: false,
        reportName: '',
        studentPhone: '',
        studentEmail: '',
        insuranceCompany: '',
        insurancePolicyNumber: '',
        companyPhone: '',
        companyAddress: { adresse: '', complement1: '', complement2: '', ville: '', codePostal: '', pays: 'France' },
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
        salaryAmount: tauxMinimal.value,
        amenagementStage: ''
      }
    });

    toast.add({
      severity: 'warn',
      summary: 'Demande supprimée',
      detail: `La demande de ${selectedRequest.value.studentName} a été supprimée et la saisie a été bloquée.`,
      life: 3500
    });
    showReviewDialog.value = false;
  }
};

const openConventionPdf = (studentOrId) => {
  const id = typeof studentOrId === 'object' ? (studentOrId.stageId || studentOrId.id) : studentOrId;
  if (id) {
    window.open(`/api/stage_etudiants/${id}/pdf`, '_blank');
  }
};

const generatePDF = () => {
  if (selectedRequest.value && (selectedRequest.value.stageId || selectedRequest.value.id)) {
    openConventionPdf(selectedRequest.value);
  }
  emit('update-student', {
    id: selectedRequest.value.id,
    changes: {
      conventionStatus: 'En cours de signature'
    }
  });
  selectedRequest.value.conventionStatus = 'En cours de signature';
  toast.add({
    severity: 'success',
    summary: 'PDF Généré',
    detail: `La convention PDF pour ${selectedRequest.value.studentName} a été générée et envoyée en signature.`,
    life: 3500
  });
};

const assignTutorDirectly = (student, newTutor) => {
  const tutorName = typeof newTutor === 'object' && newTutor ? newTutor.fullName : (newTutor || 'Non affecté');
  const tutorIri = typeof newTutor === 'object' && newTutor ? newTutor.iri : undefined;

  student.tutor = tutorName;
  if (tutorIri !== undefined) {
    student.tutorIri = tutorIri;
  }

  emit('update-student', {
    id: student.id,
    changes: {
      tutor: tutorName,
      tutorIri: tutorIri
    }
  });

  toast.add({
    severity: 'success',
    summary: 'Tuteur affecté',
    detail: `Tuteur de ${student.studentName} mis à jour : ${tutorName}.`,
    life: 3000
  });
};

const etudiantADispenser = ref(null);
const motifDispense = ref('');

const ouvrirDispense = (student) => {
  etudiantADispenser.value = student;
  motifDispense.value = '';
};

const validerDispense = () => {
  emit('update-student', {
    id: etudiantADispenser.value.id,
    changes: { conventionStatus: 'Dispensé', motifDispense: motifDispense.value.trim() }
  });
  etudiantADispenser.value = null;
};

const annulerDispense = async (student) => {
  if (await confirmer({
    message: `Annuler la dispense de ${student.studentName} ? Sa saisie restera fermée jusqu'à ce que vous l'ouvriez.`,
    titre: 'Annuler la dispense', libelle: 'Annuler la dispense'
  })) {
    emit('update-student', { id: student.id, changes: { conventionStatus: 'Aucune', inputAuthorized: false } });
  }
};

const rappelsEnCours = ref(new Set());
const contactStudent = async (student) => {
  if (rappelsEnCours.value.has(student.studentId)) return;
  rappelsEnCours.value.add(student.studentId);
  try {
    await rappelRechercheStageService(student.periodId, student.studentId);
  } catch {
    // Le service a déjà affiché l'erreur.
  } finally {
    rappelsEnCours.value.delete(student.studentId);
  }
};

const toggleInputAuthorization = (student) => {
  const isAuthNow = !student.inputAuthorized;
  emit('update-student', {
    id: student.id,
    changes: {
      inputAuthorized: isAuthNow
    }
  });

  toast.add({
    severity: isAuthNow ? 'success' : 'info',
    summary: isAuthNow ? 'Saisie autorisée' : 'Saisie bloquée',
    detail: `Le droit de saisie pour ${student.studentName} a été ${isAuthNow ? 'ouvert' : 'verrouillé'}.`,
    life: 3000
  });
};

const getInitials = (name) => {
  if (!name) return '';
  return name.split(' ').map(n => n[0]).join('');
};

// Pipeline selection filters
const studentsToValidate = computed(() => {
  return props.periodStudents.filter(s => s.hasStage && s.conventionStatus === 'En attente');
});

const studentsToPrint = computed(() => {
  return props.periodStudents.filter(s => s.hasStage && s.conventionStatus === 'Validée');
});

const studentsSigning = computed(() => {
  return props.periodStudents.filter(s => s.hasStage && s.conventionStatus === 'En cours de signature');
});

const studentsSigned = computed(() => {
  return props.periodStudents.filter(s => s.hasStage && s.conventionStatus === 'Signée');
});

const printConvention = (student) => {
  if (student && (student.stageId || student.id)) {
    openConventionPdf(student);
  }
  emit('update-student', {
    id: student.id,
    changes: {
      conventionStatus: 'En cours de signature'
    }
  });
  student.conventionStatus = 'En cours de signature';
  toast.add({
    severity: 'info',
    summary: 'PDF Imprimé',
    detail: `La convention pour ${student.studentName} a été générée/imprimée et envoyée en signature.`,
    life: 3500
  });
};

const finalizeSignature = (student) => {
  emit('update-student', {
    id: student.id,
    changes: {
      conventionStatus: 'Signée'
    }
  });
  student.conventionStatus = 'Signée';
  toast.add({
    severity: 'success',
    summary: 'Signature Finalisée',
    detail: `La convention signée pour ${student.studentName} a été récupérée avec succès.`,
    life: 3500
  });
};
</script>

<template>
  <div class="space-y-4">
    <!-- Dynamic KPIs for the selected Period -->
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
      <!-- KPI 1: Effectif Total -->
       <Kpi
        :value="kpis.total"
        label="Effectif Total"
        :icon="UserGroupIcon"
        color="slate"
        />

      <!-- KPI 2: Placed Count -->
       <Kpi
        :value="`${(kpis.placed / kpis.total * 100).toFixed(0)}%`"
        label="Taux de Placement"
        :icon="ChartBarIcon"
        color="emerald"
        />

      <!-- KPI 3: Placement Rate -->
       <Kpi
       :value="kpis.placed"
       label="Etudiant placés"
       :icon="UserGroupIcon"
       color="orange"
       />

      <!-- KPI 4: Pending Conventions -->
      <Kpi
        :value="kpis.pending"
        label="À Valider"
        :icon="ClockIcon"
        color="yellow"
      />

      <!-- KPI 5: Reports Deposited -->
      <Kpi
        :value="kpis.reports"
        label="Rapports reçus"
        :icon="DocumentIcon"
        color="purple"
      />
    </div>

    <!-- Pipeline de Suivi des Conventions -->
    <Card
      title="Suivi du flux des conventions"
      subtitle="Cycle de vie de la validation à la signature finale. Traitez les dossiers en un clic."
      :icon="ArrowPathIcon"
      iconClass="text-violet-600 dark:text-violet-400"
      iconBgClass="bg-violet-50 dark:bg-violet-950/20 border-violet-100 dark:border-violet-900/30"
      bodyClass="space-y-4"
    >

      <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
        <!-- Etape 1: A Valider -->
        <div class="bg-slate-50/50 dark:bg-slate-900/40 p-4 rounded-2xl border-t-4 border-t-amber-500 border-x border-b border-slate-100 dark:border-slate-800 flex flex-col h-full min-h-[160px]">
          <div class="flex items-center justify-between pb-3 border-b border-slate-200/50 dark:border-slate-700/50">
            <span class="font-bold text-[11px] text-slate-700 dark:text-slate-300 flex items-center gap-1.5">
              <ClockIcon class="w-3.5 h-3.5 text-amber-500 shrink-0" />
              <span>1. À Valider</span>
            </span>
            <span class="bg-amber-100 dark:bg-amber-950/40 text-amber-800 dark:text-amber-400 text-[10px] px-2 py-0.5 rounded-full font-bold">
              {{ studentsToValidate.length }}
            </span>
          </div>
          <div class="flex-1 mt-3 max-h-56 overflow-y-auto space-y-2 pr-1">
            <div v-for="s in studentsToValidate" :key="s.id" class="flex items-center justify-between p-2.5 rounded-xl bg-white dark:bg-slate-800 border border-slate-150 dark:border-slate-750 shadow-sm transition-all hover:border-violet-300">
              <div class="flex flex-col min-w-0">
                <span class="font-bold text-xs truncate">{{ s.studentName }}</span>
                <span class="text-[9px] text-slate-450 truncate">{{ s.company }}</span>
              </div>
              <button @click="openReviewRequest(s)" class="p-1.5 bg-amber-50 dark:bg-amber-950/20 text-amber-600 dark:text-amber-400 hover:bg-amber-100 hover:text-amber-700 rounded-lg transition-all cursor-pointer" v-tooltip.left="'Ouvrir la relecture'">
                <EyeIcon class="w-3.5 h-3.5" />
              </button>
            </div>
            <EmptyState v-if="studentsToValidate.length === 0" compact title="Aucun dossier à valider" />
          </div>
        </div>

        <!-- Etape 2: A Imprimer -->
        <div class="bg-slate-50/50 dark:bg-slate-900/40 p-4 rounded-2xl border-t-4 border-t-blue-500 border-x border-b border-slate-100 dark:border-slate-800 flex flex-col h-full min-h-[160px]">
          <div class="flex items-center justify-between pb-3 border-b border-slate-200/50 dark:border-slate-700/50">
            <span class="font-bold text-[11px] text-slate-700 dark:text-slate-300 flex items-center gap-1.5">
              <PrinterIcon class="w-3.5 h-3.5 text-blue-500 shrink-0" />
              <span>2. À Imprimer</span>
            </span>
            <span class="bg-blue-100 dark:bg-blue-950/40 text-blue-800 dark:text-blue-400 text-[10px] px-2 py-0.5 rounded-full font-bold">
              {{ studentsToPrint.length }}
            </span>
          </div>
          <div class="flex-1 mt-3 max-h-56 overflow-y-auto space-y-2 pr-1">
            <div v-for="s in studentsToPrint" :key="s.id" class="flex items-center justify-between p-2.5 rounded-xl bg-white dark:bg-slate-800 border border-slate-150 dark:border-slate-750 shadow-sm transition-all hover:border-violet-300">
              <div class="flex flex-col min-w-0">
                <span class="font-bold text-xs truncate">{{ s.studentName }}</span>
                <span class="text-[9px] text-slate-455 truncate">{{ s.company }}</span>
              </div>
              <button @click="printConvention(s)" class="p-1.5 bg-blue-50 dark:bg-blue-950/20 text-blue-600 dark:text-blue-400 hover:bg-blue-100 hover:text-blue-700 rounded-lg transition-all cursor-pointer" v-tooltip.left="'Générer PDF &amp; envoyer en signature'">
                <PrinterIcon class="w-3.5 h-3.5" />
              </button>
            </div>
            <EmptyState v-if="studentsToPrint.length === 0" compact title="Aucune convention à imprimer" />
          </div>
        </div>

        <!-- Etape 3: En cours de signature -->
        <div class="bg-slate-50/50 dark:bg-slate-900/40 p-4 rounded-2xl border-t-4 border-t-indigo-500 border-x border-b border-slate-100 dark:border-slate-800 flex flex-col h-full min-h-[160px]">
          <div class="flex items-center justify-between pb-3 border-b border-slate-200/50 dark:border-slate-700/50">
            <span class="font-bold text-[11px] text-slate-700 dark:text-slate-300 flex items-center gap-1.5">
              <PencilIcon class="w-3.5 h-3.5 text-indigo-500 shrink-0" />
              <span>3. En Signature</span>
            </span>
            <span class="bg-indigo-100 dark:bg-indigo-950/40 text-indigo-800 dark:text-indigo-400 text-[10px] px-2 py-0.5 rounded-full font-bold">
              {{ studentsSigning.length }}
            </span>
          </div>
          <div class="flex-1 mt-3 max-h-56 overflow-y-auto space-y-2 pr-1">
            <div v-for="s in studentsSigning" :key="s.id" class="flex items-center justify-between p-2.5 rounded-xl bg-white dark:bg-slate-800 border border-slate-150 dark:border-slate-750 shadow-sm transition-all hover:border-violet-300">
              <div class="flex flex-col min-w-0">
                <span class="font-bold text-xs truncate">{{ s.studentName }}</span>
                <span class="text-[9px] text-slate-455 truncate">{{ s.company }}</span>
              </div>
              <div class="flex items-center gap-1">
                <button @click="openConventionPdf(s)" class="p-1.5 bg-slate-100 dark:bg-slate-750 text-slate-600 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-slate-700 rounded-lg transition-all cursor-pointer" v-tooltip.left="'Voir la convention PDF'">
                  <i class="pi pi-file-pdf text-[11px] text-red-500"></i>
                </button>
                <button @click="finalizeSignature(s)" class="p-1.5 bg-indigo-50 dark:bg-indigo-950/20 text-indigo-600 dark:text-indigo-400 hover:bg-indigo-100 hover:text-indigo-700 rounded-lg transition-all cursor-pointer" v-tooltip.left="'Marquer comme signée/récupérée'">
                  <CheckCircleIcon class="w-3.5 h-3.5" />
                </button>
              </div>
            </div>
            <EmptyState v-if="studentsSigning.length === 0" compact title="Aucune convention en cours" />
          </div>
        </div>

        <!-- Etape 4: Récupérée signée -->
        <div class="bg-slate-50/50 dark:bg-slate-900/40 p-4 rounded-2xl border-t-4 border-t-emerald-500 border-x border-b border-slate-100 dark:border-slate-800 flex flex-col h-full min-h-[160px]">
          <div class="flex items-center justify-between pb-3 border-b border-slate-200/50 dark:border-slate-700/50">
            <span class="font-bold text-[11px] text-slate-700 dark:text-slate-300 flex items-center gap-1.5">
              <CheckCircleIcon class="w-3.5 h-3.5 text-emerald-555 shrink-0" />
              <span>4. Signée / Terminé</span>
            </span>
            <span class="bg-emerald-100 dark:bg-emerald-950/40 text-emerald-800 dark:text-emerald-400 text-[10px] px-2 py-0.5 rounded-full font-bold">
              {{ studentsSigned.length }}
            </span>
          </div>
          <div class="flex-1 mt-3 max-h-56 overflow-y-auto space-y-2 pr-1">
            <div v-for="s in studentsSigned" :key="s.id" class="flex items-center justify-between p-2.5 rounded-xl bg-white dark:bg-slate-800 border border-slate-150 dark:border-slate-750 shadow-sm transition-all">
              <div class="flex flex-col min-w-0">
                <span class="font-bold text-xs truncate">{{ s.studentName }}</span>
                <span class="text-[9px] text-slate-455 truncate">{{ s.company }}</span>
              </div>
              <div class="flex items-center gap-1">
                <button @click="openConventionPdf(s)" class="p-1.5 bg-slate-100 dark:bg-slate-750 text-slate-600 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-slate-700 rounded-lg transition-all cursor-pointer" v-tooltip.left="'Télécharger le PDF'">
                  <i class="pi pi-file-pdf text-[11px] text-red-500"></i>
                </button>
                <div class="p-1 text-emerald-600 dark:text-emerald-400">
                  <CheckIcon class="w-3.5 h-3.5 text-emerald-500" />
                </div>
              </div>
            </div>
            <EmptyState v-if="studentsSigned.length === 0" compact title="Aucune convention finalisée" />
          </div>
        </div>
      </div>
    </Card>

    <!-- Table List wrapped in Card -->
    <Card
      title="Liste des étudiants de la période"
      subtitle="Suivi de placement, tuteur universitaire et livrables."
      :icon="UsersIcon"
      iconClass="text-indigo-600 dark:text-indigo-400"
      iconBgClass="bg-indigo-50 dark:bg-indigo-950/20 border-indigo-100 dark:border-indigo-900/30"
      :badge="'Période : ' + activePeriodName"
      badgeSeverity="info"
    >

      <DataTable
        v-model:filters="filters"
        :value="periodStudents"
        dataKey="id"
        filterDisplay="row"
        :globalFilterFields="['studentName', 'company', 'tutor']"
        paginator
        :rows="10"
        :rowsPerPageOptions="[10, 25, 50, 100]"
        paginatorTemplate="FirstPageLink PrevPageLink PageLinks NextPageLink LastPageLink CurrentPageReport RowsPerPageDropdown"
        currentPageReportTemplate="Affichage de {first} à {last} sur {totalRecords} étudiants"
        responsiveLayout="scroll"
        class="text-xs text-slate-700 dark:text-slate-300"
        stripedRows
      >
        <template #header>
          <div class="flex justify-end p-2 bg-slate-50/50 dark:bg-slate-800/40 border-b border-slate-100 dark:border-slate-700/40">
            <IconField>
              <InputIcon>
                <MagnifyingGlassIcon class="w-4 h-4 text-slate-400" />
              </InputIcon>
              <InputText v-model="filters['global'].value" aria-label="Rechercher un étudiant, une entreprise" placeholder="Rechercher un étudiant, une entreprise..."
                class="py-1.5 px-3 text-xs rounded-lg shadow-sm border border-gray-300 dark:border-gray-700 focus:outline-none focus:ring-1 focus:ring-primary-500 w-64" />
            </IconField>
          </div>
        </template>

        <!-- Column 1: Student Identity -->
        <Column header="Étudiant" field="studentName" sortable :showFilterMenu="false" class="font-semibold text-slate-900 dark:text-white min-w-[180px]">
          <template #body="slotProps">
            <div class="flex items-center gap-3 py-1">
              <div
                class="w-8 h-8 rounded-lg bg-indigo-50 dark:bg-indigo-950 text-indigo-700 dark:text-indigo-300 flex items-center justify-center font-bold text-xs">
                {{ getInitials(slotProps.data.studentName) }}
              </div>
              <div>
                <span class="font-bold text-sm block">{{ slotProps.data.studentName }}</span>
                <span class="text-[9px] text-slate-400 block" v-if="slotProps.data.hasStage">Maître : {{ slotProps.data.supervisor }}</span>
              </div>
            </div>
          </template>
          <template #filter="{ filterModel, filterCallback }">
            <InputText v-model="filterModel.value" type="text" @input="filterCallback()" aria-label="Filtrer par étudiant" placeholder="Filtrer..."
              class="w-full text-xs border border-gray-300 dark:border-gray-700 rounded p-1 px-2 focus:ring-1 focus:ring-primary-500 bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-100" />
          </template>
        </Column>

        <!-- Column 2: Stage status -->
        <Column header="État Placement" field="company" sortable :showFilterMenu="false" class="min-w-[150px]">
          <template #body="slotProps">
            <div v-if="slotProps.data.hasStage" class="space-y-1">
              <span
                class="bg-emerald-100 dark:bg-emerald-950/40 text-emerald-800 dark:text-emerald-300 px-2 py-0.5 rounded font-bold text-[9px] uppercase tracking-wider inline-block">
                Placé
              </span>
              <span class="text-[10px] font-medium text-slate-500 dark:text-slate-400 block truncate max-w-[140px]">
                {{ slotProps.data.company }}
              </span>
            </div>
            <div v-else-if="slotProps.data.dispense" class="space-y-1">
              <Tag value="Dispensé" severity="secondary" />
              <span v-if="slotProps.data.motifDispense" class="text-[10px] text-slate-500 dark:text-slate-400 block truncate max-w-[140px]">
                {{ slotProps.data.motifDispense }}
              </span>
            </div>
            <div v-else class="space-y-1">
              <span
                class="bg-rose-100 dark:bg-rose-950/20 text-rose-800 dark:text-rose-400 px-2 py-0.5 rounded font-bold text-[9px] uppercase tracking-wider inline-block">
                Sans Stage
              </span>
              <span class="text-[9px] text-slate-400 block">Recherche active</span>
            </div>
          </template>
          <template #filter="{ filterModel, filterCallback }">
            <InputText v-model="filterModel.value" type="text" @input="filterCallback()" aria-label="Filtrer par état placement" placeholder="Filtrer..."
              class="w-full text-xs border border-gray-300 dark:border-gray-700 rounded p-1 px-2 focus:ring-1 focus:ring-primary-500 bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-100" />
          </template>
        </Column>

        <!-- Column 3: Convention progress -->
        <Column header="Convention" field="conventionStatus" sortable :showFilterMenu="false" class="min-w-[120px]">
          <template #body="slotProps">
            <Tag v-if="tagStatut(slotProps.data.conventionStatus)" :value="tagStatut(slotProps.data.conventionStatus).libelle"
              :severity="tagStatut(slotProps.data.conventionStatus).severite" :icon="tagStatut(slotProps.data.conventionStatus).icone" />
            <div v-else>
              <!-- Toggle input authorization for student without stage -->
              <button
                @click="toggleInputAuthorization(slotProps.data)"
                :class="[
                  'px-2 py-0.5 rounded text-[9px] font-bold transition-all duration-200 flex items-center gap-1 cursor-pointer select-none border shadow-sm',
                  slotProps.data.inputAuthorized
                    ? 'bg-emerald-50 dark:bg-emerald-950/20 text-emerald-700 dark:text-emerald-400 border-emerald-250 dark:border-emerald-900/40 hover:bg-emerald-100 dark:hover:bg-emerald-900/20'
                    : 'bg-slate-50 dark:bg-slate-900/40 text-slate-550 dark:text-slate-450 border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-800'
                ]"
              >
                <i :class="['pi text-[8px]', slotProps.data.inputAuthorized ? 'pi-lock-open text-emerald-500' : 'pi-lock text-slate-400']"></i>
                <span>{{ slotProps.data.inputAuthorized ? 'Saisie ouverte' : 'Saisie bloquée' }}</span>
              </button>
              <details v-if="slotProps.data.brouillon?.manques.length" class="mt-1 text-xs text-muted-color max-w-[220px]">
                <summary class="cursor-pointer">{{ slotProps.data.brouillon.libelle }}</summary>
                <ul class="list-disc pl-4 mt-1">
                  <li v-for="manque in slotProps.data.brouillon.manques" :key="manque">{{ manque }}</li>
                </ul>
              </details>
              <span v-else-if="slotProps.data.brouillon" class="block mt-1 text-xs text-muted-color">{{ slotProps.data.brouillon.libelle }}</span>
            </div>
          </template>
          <template #filter="{ filterModel, filterCallback }">
            <Select v-model="filterModel.value" @change="filterCallback()" :options="['En attente', 'Validée', 'En cours de signature', 'Signée', 'Rejetée', 'Dispensé']" placeholder="Tous" :showClear="true"
              class="w-full text-xs border border-gray-300 dark:border-gray-700 rounded focus:ring-1 focus:ring-primary-500 bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-100" />
          </template>
        </Column>

        <!-- Column 4: Tutor assignment AutoComplete -->
        <Column header="Tuteur Universitaire" field="tutor" sortable :showFilterMenu="false" class="min-w-[200px]">
          <template #body="slotProps">
            <div v-if="slotProps.data.hasStage" class="w-full max-w-[210px]">
              <AutoComplete
                :modelValue="slotProps.data.tutor && slotProps.data.tutor !== 'Non affecté' ? slotProps.data.tutor : ''"
                :suggestions="filteredTutors"
                @complete="searchTutors"
                optionLabel="fullName"
                placeholder="Assigner un tuteur..."
                dropdown
                class="w-full text-xs"
                inputClass="text-[11px] py-1 px-2 border border-slate-200 dark:border-slate-700 rounded-lg bg-slate-50 dark:bg-slate-900 text-slate-800 dark:text-slate-200 w-full focus:outline-none"
                scrollHeight="220px"
                appendTo="body"
                @item-select="(e) => assignTutorDirectly(slotProps.data, e.value)"
                @clear="assignTutorDirectly(slotProps.data, 'Non affecté')"
                :showClear="Boolean(slotProps.data.tutor && slotProps.data.tutor !== 'Non affecté')"
              >
                <template #option="{ option }">
                  <div class="flex flex-col py-0.5">
                    <span class="text-xs font-semibold text-slate-800 dark:text-slate-200">{{ option.fullName }}</span>
                    <span v-if="option.email" class="text-[9px] text-slate-400">{{ option.email }}</span>
                  </div>
                </template>
                <template #empty>
                  <EmptyState compact title="Aucun enseignant trouvé" />
                </template>
              </AutoComplete>
            </div>
            <span v-else class="text-[10px] text-slate-400 italic">{{ slotProps.data.dispense ? 'Dispensé' : 'Sans stage' }}</span>
          </template>
          <template #filter="{ filterModel, filterCallback }">
            <InputText v-model="filterModel.value" type="text" @input="filterCallback()" aria-label="Filtrer par tuteur universitaire" placeholder="Filtrer..."
              class="w-full text-xs border border-gray-300 dark:border-gray-700 rounded p-1 px-2 focus:ring-1 focus:ring-primary-500 bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-100" />
          </template>
        </Column>

        <!-- Column 5: Student Report uploaded -->
        <Column header="Rapport" field="reportUploaded" sortable :showFilterMenu="false" class="text-center min-w-[100px]">
          <template #body="slotProps">
            <a v-if="slotProps.data.reportUploaded" :href="`/api/stage_etudiants/${slotProps.data.id}/rapport`"
              class="bg-blue-100 dark:bg-blue-950/40 text-blue-800 dark:text-blue-300 px-2.5 py-0.5 rounded-full font-bold text-[9px] flex items-center gap-1 w-max mx-auto hover:underline"
              v-tooltip="`Télécharger : ${slotProps.data.reportName}`">
              <i class="pi pi-download text-[8px]"></i>
              <span>Reçu</span>
            </a>
            <span v-else class="text-slate-400 text-[10px]">-</span>
          </template>
          <template #filter="{ filterModel, filterCallback }">
            <Select v-model="filterModel.value" @change="filterCallback()" :options="[true, false]" placeholder="Tous" :showClear="true"
              class="w-full text-xs border border-gray-300 dark:border-gray-700 rounded focus:ring-1 focus:ring-primary-500 bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-100">
              <template #option="slotProps">
                <span>{{ slotProps.option ? 'Reçu' : 'Non reçu' }}</span>
              </template>
            </Select>
          </template>
        </Column>

        <!-- Column 6: Contextual Action Buttons -->
        <Column header="Actions" class="text-right min-w-[125px]">
          <template #body="slotProps">
            <!-- Case A: Convention needs validation -->
            <button v-if="slotProps.data.conventionStatus === 'En attente'" @click="openReviewRequest(slotProps.data)"
              class="text-[10px] font-bold px-3 py-1.5 bg-violet-600 hover:bg-violet-700 text-white rounded-lg transition-all flex items-center gap-1.5 ml-auto cursor-pointer">
              <i class="pi pi-check text-[8px]"></i>
              <span>Valider</span>
            </button>

            <!-- Case B: Convention needs printing -->
            <button v-else-if="slotProps.data.conventionStatus === 'Validée'" @click="printConvention(slotProps.data)"
              class="text-[10px] font-bold px-3 py-1.5 bg-blue-600 hover:bg-blue-700 text-white rounded-lg transition-all flex items-center gap-1.5 ml-auto cursor-pointer">
              <i class="pi pi-print text-[8px]"></i>
              <span>Imprimer</span>
            </button>

            <!-- Case C: Convention in signature -->
            <div v-else-if="slotProps.data.conventionStatus === 'En cours de signature'" class="flex items-center gap-1.5 ml-auto">
              <button @click="openConventionPdf(slotProps.data)"
                class="text-[10px] font-bold p-1.5 bg-slate-100 hover:bg-slate-200 dark:bg-slate-700 dark:hover:bg-slate-600 text-slate-700 dark:text-slate-300 rounded-lg transition-all flex items-center cursor-pointer"
                v-tooltip.top="'Télécharger PDF'">
                <i class="pi pi-file-pdf text-[10px] text-red-500"></i>
              </button>
              <button @click="finalizeSignature(slotProps.data)"
                class="text-[10px] font-bold px-2.5 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg transition-all flex items-center gap-1 cursor-pointer">
                <i class="pi pi-check-square text-[8px]"></i>
                <span>Finaliser</span>
              </button>
            </div>

            <button v-else-if="slotProps.data.dispense" @click="annulerDispense(slotProps.data)"
              class="text-[10px] font-bold px-3 py-1.5 bg-slate-50 dark:bg-slate-700 hover:bg-slate-100 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-600 rounded-lg flex items-center gap-1.5 ml-auto cursor-pointer">
              <i class="pi pi-undo text-[8px]"></i>
              <span>Annuler la dispense</span>
            </button>

            <!-- Case D: Student has no placement, send reminder -->
            <div v-else-if="!slotProps.data.hasStage" class="flex items-center gap-1.5 justify-end">
              <button v-if="!slotProps.data.inputAuthorized" @click="ouvrirDispense(slotProps.data)"
                aria-label="Dispenser de stage" v-tooltip.top="'Dispenser de stage'"
                class="p-1.5 bg-slate-50 dark:bg-slate-700 hover:bg-slate-100 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-600 rounded-lg flex items-center cursor-pointer">
                <i class="pi pi-verified text-[10px]"></i>
              </button>
              <button @click="contactStudent(slotProps.data)" :disabled="rappelsEnCours.has(slotProps.data.studentId)"
              class="text-[10px] font-bold px-3 py-1.5 bg-slate-50 dark:bg-slate-700 hover:bg-slate-100 dark:hover:bg-slate-600/60 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-600 rounded-lg transition-all flex items-center gap-1.5 ml-auto cursor-pointer">
              <i class="pi pi-envelope text-[8px]"></i>
              <span>Envoyer un rappel</span>
              </button>
            </div>

            <!-- Case E: Convention already signed / rejected, show detailed sheet -->
            <div v-else class="flex items-center gap-1.5 ml-auto">
              <button v-if="slotProps.data.hasStage && slotProps.data.conventionStatus === 'Signée'"
                @click="openConventionPdf(slotProps.data)"
                class="text-[10px] font-bold p-1.5 bg-slate-100 hover:bg-slate-200 dark:bg-slate-700 dark:hover:bg-slate-600 text-slate-700 dark:text-slate-300 rounded-lg transition-all flex items-center cursor-pointer"
                v-tooltip.top="'Télécharger PDF'">
                <i class="pi pi-file-pdf text-[10px] text-red-500"></i>
              </button>
              <button @click="openReviewRequest(slotProps.data)"
                class="text-[10px] font-bold px-3 py-1.5 bg-slate-50 dark:bg-slate-700 hover:bg-slate-100 dark:hover:bg-slate-600/60 text-slate-700 dark:text-slate-300 rounded-lg transition-all flex items-center gap-1.5 cursor-pointer">
                <i class="pi pi-info-circle text-[8px]"></i>
                <span>Détails</span>
              </button>
            </div>
          </template>
        </Column>
      </DataTable>
    </Card>

    <!-- DIALOG: EXAMINER / VALIDATION FLOW & DETAIL SHEET -->
    <Dialog
      v-model:visible="showReviewDialog"
      modal
      :closable="false"
      :style="{ width: '90vw', maxWidth: '850px' }"
      class="p-dialog-clean"
    >
      <template #header>
        <DialogHeader
          :icon="DocumentCheckIcon"
          tone="teal"
          title="Instruction de la demande de convention"
          :subtitle="selectedRequest ? `Étudiant : ${selectedRequest.studentName}` : ''"
          @close="showReviewDialog = false"
        />
      </template>

      <div v-if="selectedRequest" class="space-y-6 pt-1 max-h-[70vh] overflow-y-auto pr-1">
        <!-- Relecture & Édition des informations de stage/convention -->
        <div v-if="selectedRequest.hasStage" class="space-y-4">
          <div class="flex items-center justify-between border-b border-slate-200 dark:border-slate-700/80 pb-3">
            <h4 class="text-xs font-bold uppercase tracking-wider text-teal-700 dark:text-teal-400 flex items-center gap-1.5">
              <PencilSquareIcon class="w-4 h-4" />
              <span>Relecture et modification des données (Responsable)</span>
            </h4>
            <span :class="['px-2.5 py-0.5 text-xs font-bold rounded-full uppercase tracking-wider',
              selectedRequest.conventionStatus === 'Validée' ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300' :
              selectedRequest.conventionStatus === 'Rejetée' ? 'bg-rose-100 text-rose-800 dark:bg-rose-950/40 dark:text-rose-300' :
              'bg-amber-100 text-amber-800 dark:bg-amber-950/40 dark:text-amber-300'
            ]">
              Statut : {{ selectedRequest.conventionStatus }}
            </span>
          </div>

          <div class="space-y-4">
            <!-- Section 1 : Profil Étudiant & Sécurité sociale -->
            <FormSection
              :icon="UserIcon"
              tone="teal"
              title="1. Profil Étudiant & Sécurité sociale"
            >
              <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="flex flex-col gap-1">
                  <ValidatedInput v-model="editForm.studentPhone" name="edition-student-phone" label="Téléphone personnel" :rules="regles['studentPhone']" compact />
                </div>
                <div class="flex flex-col gap-1">
                  <ValidatedInput v-model="editForm.studentEmail" name="edition-student-email" label="E-mail personnel (de secours)" type="email" :rules="regles['studentEmail']" compact />
                </div>
                <div class="flex flex-col gap-1">
                  <ValidatedInput v-model="editForm.insuranceCompany" name="edition-insurance-company" label="Organisme de sécurité sociale" compact />
                </div>
                <div class="flex flex-col gap-1">
                  <ValidatedInput v-model="editForm.insurancePolicyNumber" name="edition-insurance-policy-number" label="Adresse de l'organisme" compact />
                </div>
              </div>
            </FormSection>

            <!-- Section 2 : Entreprise d'accueil -->
            <FormSection
              :icon="BuildingOffice2Icon"
              tone="teal"
              title="2. Entreprise d'accueil"
            >
              <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="flex flex-col gap-1">
                  <ValidatedInput v-model="editForm.companyName" name="edition-company-name" label="Raison Sociale" :rules="regles['companyName']" compact />
                </div>
                <div class="flex flex-col gap-1">
                  <ValidatedInput v-model="editForm.companySiret" name="edition-company-siret" label="Numéro SIRET" :rules="regles['companySiret']" compact />
                </div>
                <div class="flex flex-col gap-1 md:col-span-2">
                  <ValidatedInput v-model="editForm.companyPhone" name="edition-company-phone" label="Téléphone standard entreprise" :rules="regles['companyPhone']" compact />
                </div>

                <!-- Adresse de l'entreprise -->
                <div class="md:col-span-2 grid grid-cols-1 md:grid-cols-3 gap-3 bg-white dark:bg-slate-800 p-3 rounded-xl border border-slate-200 dark:border-slate-700/80 shadow-2xs">
                  <div class="flex flex-col gap-1 md:col-span-3">
                    <ValidatedInput v-model="editForm.companyAddress.adresse" name="edition-adresse" label="Adresse (Rue, Avenue...)" :rules="regles['companyAddress.adresse']" compact />
                  </div>
                  <div class="flex flex-col gap-1">
                    <ValidatedInput v-model="editForm.companyAddress.codePostal" name="edition-code-postal" label="Code Postal" :rules="regles['companyAddress.codePostal']" compact />
                  </div>
                  <div class="flex flex-col gap-1">
                    <ValidatedInput v-model="editForm.companyAddress.ville" name="edition-ville" label="Ville" compact />
                  </div>
                  <div class="flex flex-col gap-1">
                    <ValidatedInput v-model="editForm.companyAddress.pays" name="edition-pays" label="Pays" compact />
                  </div>
                </div>
              </div>
            </FormSection>

            <!-- Section 3 : Représentant Légal (Signataire) -->
            <FormSection
              :icon="IdentificationIcon"
              tone="indigo"
              title="3. Représentant Légal (Signataire de la convention)"
            >
              <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div class="flex flex-col gap-1">
                  <ValidatedInput v-model="editForm.signatoryCivilite" name="edition-signatory-civilite" label="Civilité" type="select" :options="[{ label: 'Monsieur (M.)', value: 'M' }, { label: 'Madame (Mme)', value: 'Mme' }]" :rules="regles['signatoryCivilite']" compact />
                </div>
                <div class="flex flex-col gap-1">
                  <ValidatedInput v-model="editForm.signatoryPrenom" name="edition-signatory-prenom" label="Prénom" :rules="regles['signatoryPrenom']" compact />
                </div>
                <div class="flex flex-col gap-1">
                  <ValidatedInput v-model="editForm.signatoryNom" name="edition-signatory-nom" label="Nom" :rules="regles['signatoryNom']" compact />
                </div>
                <div class="flex flex-col gap-1 md:col-span-3">
                  <ValidatedInput v-model="editForm.signatoryTitle" name="edition-signatory-title" label="Fonction / Titre" :rules="regles['signatoryTitle']" compact />
                </div>
                <div class="flex flex-col gap-1 md:col-span-2">
                  <ValidatedInput v-model="editForm.signatoryEmail" name="edition-signatory-email" label="E-mail direct" type="email" :rules="regles['signatoryEmail']" compact />
                </div>
                <div class="flex flex-col gap-1">
                  <ValidatedInput v-model="editForm.signatoryPhone" name="edition-signatory-phone" label="Téléphone direct" :rules="regles['signatoryPhone']" compact />
                </div>
              </div>
            </FormSection>

            <!-- Section 4 : Maître de Stage (Tuteur entreprise) -->
            <FormSection
              :icon="UserIcon"
              tone="purple"
              title="4. Maître de Stage (Tuteur entreprise)"
            >
              <!-- Exception ValidatedInput : case en carte de choix (q-choice) avec description. -->
              <label class="q-choice mb-3">
                <input type="checkbox" v-model="editForm.tuteurSameAsSignatory" class="q-check mt-0.5" />
                <div class="flex-1 min-w-0">
                  <span class="q-choice-title">Le maître de stage est identique au signataire</span>
                  <p class="q-choice-desc">Cochez cette case pour synchroniser automatiquement les coordonnées.</p>
                </div>
              </label>

              <!-- Champs du tuteur, visibles si différent -->
              <div v-if="!editForm.tuteurSameAsSignatory" class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div class="flex flex-col gap-1">
                  <ValidatedInput v-model="editForm.supervisorCivilite" name="edition-supervisor-civilite" label="Civilité" type="select" :options="[{ label: 'Monsieur (M.)', value: 'M' }, { label: 'Madame (Mme)', value: 'Mme' }]" :rules="regles['supervisorCivilite']" compact />
                </div>
                <div class="flex flex-col gap-1">
                  <ValidatedInput v-model="editForm.supervisorPrenom" name="edition-supervisor-prenom" label="Prénom" :rules="regles['supervisorPrenom']" compact />
                </div>
                <div class="flex flex-col gap-1">
                  <ValidatedInput v-model="editForm.supervisorNom" name="edition-supervisor-nom" label="Nom" :rules="regles['supervisorNom']" compact />
                </div>
                <div class="flex flex-col gap-1 md:col-span-3">
                  <ValidatedInput v-model="editForm.supervisorFunction" name="edition-supervisor-function" label="Fonction" :rules="regles['supervisorFunction']" compact />
                </div>
                <div class="flex flex-col gap-1 md:col-span-2">
                  <ValidatedInput v-model="editForm.supervisorEmail" name="edition-supervisor-email" label="E-mail" type="email" :rules="regles['supervisorEmail']" compact />
                </div>
                <div class="flex flex-col gap-1">
                  <ValidatedInput v-model="editForm.supervisorPhone" name="edition-supervisor-phone" label="Téléphone" :rules="regles['supervisorPhone']" compact />
                </div>
              </div>
              <div v-else class="q-callout q-callout-info">
                <i class="pi pi-info-circle text-xs mr-1"></i>
                <span>Le maître de stage est identique au signataire de la convention.</span>
              </div>
            </FormSection>

            <!-- Section 5 : Modalités & Mission -->
            <FormSection
              :icon="BriefcaseIcon"
              tone="teal"
              title="5. Modalités & Mission"
            >
              <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="flex flex-col gap-1 md:col-span-2">
                  <DateRangeInput v-model:start="editForm.startDate" v-model:end="editForm.endDate" name="edition-dates" start-label="Date de début" end-label="Date de fin" compact />
                  <p v-if="duree" class="text-xs" :class="duree.alerteMaximum ? 'text-red-600 dark:text-red-400' : 'text-slate-500'" role="status">
                    {{ duree.alerteMaximum || `${duree.jours} jours de présence${duree.gratificationObligatoire ? ' : gratification obligatoire' : ''}` }}
                  </p>
                </div>
                <div class="flex flex-col gap-1">
                  <ValidatedInput v-model="editForm.weeklyHours" name="edition-weekly-hours" label="Volume horaire hebdomadaire" type="number" :rules="regles['weeklyHours']" compact />
                </div>
                <div class="flex flex-col gap-1">
                  <ValidatedInput v-model="editForm.salaryAmount" name="edition-salary-amount" label="Gratification horaire nette (€/h)" type="number" :minfractiondigits="0" :maxfractiondigits="2" :rules="regles['salaryAmount']" compact />
                </div>
                <div class="flex flex-col gap-1 md:col-span-2">
                  <ValidatedInput v-model="tutorSelect" name="edition-tuteur-universitaire" label="Tuteur universitaire (IUT)" type="select" :options="optionsTuteurs" placeholder="Choisir un enseignant" filter show-clear compact />
                </div>
                <div class="flex flex-col gap-1 md:col-span-2">
                  <ValidatedInput v-model="editForm.subject" name="edition-subject" label="Sujet du stage / Mission principale" :rules="regles['subject']" compact />
                </div>
                <div class="flex flex-col gap-1 md:col-span-2">
                  <ValidatedInput v-model="editForm.activities" name="edition-activities" label="Détail des activités confiées" type="textarea" :rows="3" :rules="regles['activities']" compact />
                </div>
                <div class="flex flex-col gap-1 md:col-span-2">
                  <ValidatedInput v-model="editForm.amenagementStage" name="edition-amenagement-stage" label="Aménagements éventuels (ex: Télétravail...)" compact />
                </div>
              </div>
            </FormSection>
          </div>

          <div v-if="erreurs.length" class="q-callout q-callout-warning" role="alert">
            <div>
              <p class="font-semibold">Champs à corriger</p>
              <ul class="list-disc pl-4">
                <li v-for="erreur in erreurs" :key="erreur.champ">{{ erreur.libelle }} : {{ erreur.message }}</li>
              </ul>
            </div>
          </div>

          <div class="flex justify-end gap-2 pt-2">
            <Button label="Enregistrer les corrections" icon="pi pi-save" severity="secondary" size="small" @click="saveEdits(false)" />
          </div>
        </div>

        <!-- If student doesn't have a stage yet (Case B / active search) -->
        <div v-else class="space-y-4">
          <div class="bg-slate-50/70 dark:bg-slate-900/40 border border-slate-200 dark:border-slate-700/80 rounded-2xl p-6 text-center">
            <div class="w-12 h-12 bg-teal-50 dark:bg-teal-500/10 text-teal-600 rounded-full flex items-center justify-center mx-auto mb-3">
              <i class="pi pi-search text-xl"></i>
            </div>
            <h4 class="text-sm font-bold text-slate-800 dark:text-slate-200">Étudiant en recherche active de stage</h4>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-2 max-w-md mx-auto leading-relaxed">
              Cet étudiant ({{ selectedRequest.studentName }}) n'a pas encore déclaré d'entreprise ni saisi ses informations de convention.
            </p>

            <div class="mt-6 flex flex-col sm:flex-row justify-center items-center gap-4">
              <div class="flex items-center gap-3">
                <span class="text-xs font-bold text-slate-600 dark:text-slate-400">Droit de saisie étudiant :</span>
                <button
                  @click="toggleInputAuthorization(selectedRequest)"
                  :class="[
                    'px-3 py-1.5 rounded-xl text-xs font-bold transition-all flex items-center gap-1.5 border shadow-sm cursor-pointer',
                    selectedRequest.inputAuthorized
                      ? 'bg-emerald-50 dark:bg-emerald-950/20 text-emerald-700 dark:text-emerald-400 border-emerald-200 dark:border-emerald-900/40 hover:bg-emerald-100'
                      : 'bg-slate-100 text-slate-650 dark:bg-slate-700/50 dark:text-slate-400 border-slate-200 dark:border-slate-600 hover:bg-slate-200'
                  ]"
                >
                  <i :class="['pi text-xs', selectedRequest.inputAuthorized ? 'pi-lock-open' : 'pi-lock']"></i>
                  <span>{{ selectedRequest.inputAuthorized ? 'Autorisée' : 'Bloquée' }}</span>
                </button>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Évaluation par le tuteur en entreprise (convention en signature ou signée) -->
      <div v-if="selectedRequest && ['En cours de signature', 'Signée'].includes(selectedRequest.conventionStatus)"
        class="mt-4 p-4 rounded-2xl border border-slate-100 dark:border-slate-700/60 space-y-2">
        <h4 class="text-xs font-extrabold uppercase tracking-wider text-slate-700 dark:text-slate-200">Évaluation par l'entreprise</h4>
        <EvaluationEntreprisePanel :stage-id="selectedRequest.id" />
      </div>

      <!-- Footing buttons -->
      <template #footer>
        <div class="w-full flex flex-col gap-3">
          <div v-if="rejetChoisi && selectedRequest?.conventionStatus === 'En attente'" class="w-full">
            <ValidatedInput v-model="rejectReason" name="motif-rejet" label="Motif du rejet (transmis à l'étudiant)" type="textarea" :rows="5" placeholder="Indiquez ce que l'étudiant doit corriger." :rules="[validationRules.required]" compact />
          </div>
          <div class="border-t border-slate-200 dark:border-slate-700/80 pt-4 flex flex-wrap items-center justify-between gap-3 w-full">
            <!-- Left side: Reset / Delete (Danger Zone) -->
            <div v-if="selectedRequest && selectedRequest.hasStage" class="flex gap-2">
              <button @click="resetStudentSubmission" class="px-3.5 py-2 border border-amber-200 dark:border-amber-900/40 hover:bg-amber-50 dark:hover:bg-amber-950/20 text-amber-700 dark:text-amber-400 font-bold rounded-xl text-[11px] transition-all flex items-center gap-1.5 cursor-pointer">
                <i class="pi pi-refresh"></i>
                <span>Réinitialiser la saisie</span>
              </button>
              <ButtonDelete label="Supprimer la demande" tooltip="Supprimer la demande"
                :message="`Supprimer définitivement la demande de convention de ${selectedRequest.studentName} ? Cela effacera ses données et bloquera son droit de saisie.`"
                @confirm-delete="deleteStudentSubmission" />
            </div>
            <div v-else></div>
  
            <!-- Right side: Validate / Reject / Generate PDF / Close -->
            <div class="flex items-center gap-2 ml-auto">
              <!-- If validated, show Generate PDF button -->
              <button v-if="selectedRequest && selectedRequest.hasStage && selectedRequest.conventionStatus === 'Validée'" @click="generatePDF" class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-bold rounded-xl text-xs flex items-center gap-1.5 transition-all cursor-pointer shadow-xs">
                <i class="pi pi-file-pdf"></i>
                <span>Générer la convention PDF</span>
              </button>
  
              <!-- If in signature or signed, show View PDF button -->
              <button v-if="selectedRequest && selectedRequest.hasStage && ['En cours de signature', 'Signée'].includes(selectedRequest.conventionStatus)" @click="openConventionPdf(selectedRequest)" class="px-3.5 py-2 bg-slate-100 hover:bg-slate-200 dark:bg-slate-700 dark:hover:bg-slate-600 text-slate-700 dark:text-slate-200 font-bold rounded-xl text-xs flex items-center gap-1.5 transition-all cursor-pointer shadow-xs">
                <i class="pi pi-file-pdf text-red-500"></i>
                <span>Télécharger la convention PDF</span>
              </button>
  
              <!-- If in signature, show Finalize signature button -->
              <button v-if="selectedRequest && selectedRequest.hasStage && selectedRequest.conventionStatus === 'En cours de signature'" @click="finalizeSignature(selectedRequest); showReviewDialog = false" class="px-4 py-2 bg-teal-600 hover:bg-teal-700 text-white font-bold rounded-xl text-xs flex items-center gap-1.5 transition-all cursor-pointer shadow-xs">
                <i class="pi pi-check-square"></i>
                <span>Finaliser la signature</span>
              </button>
  
              <!-- Validate / Reject (Only if status is En attente) -->
              <div v-if="selectedRequest && selectedRequest.hasStage && selectedRequest.conventionStatus === 'En attente'" class="flex items-center gap-2">
                <template v-if="rejetChoisi">
                  <Button label="Annuler le rejet" severity="secondary" size="small" text @click="rejetChoisi = false" />
                  <Button label="Confirmer le rejet" icon="pi pi-times" severity="danger" size="small" :disabled="!rejectReason.trim()" @click="rejectRequest" />
                </template>
                <template v-else>
                  <Button label="Annuler" severity="secondary" size="small" text @click="showReviewDialog = false" />
                  <Button label="Rejeter" icon="pi pi-times" severity="danger" size="small" outlined @click="choisirRejet" />
                  <Button label="Valider la convention" icon="pi pi-check" severity="success" size="small" @click="approveRequest" />
                </template>
              </div>
  
              <!-- Standard Close Button -->
              <button v-else @click="showReviewDialog = false" class="px-4 py-2 bg-slate-100 hover:bg-slate-200 dark:bg-slate-700 dark:hover:bg-slate-600 text-slate-700 dark:text-slate-300 font-bold rounded-xl text-xs transition-all cursor-pointer">
                Fermer
              </button>
            </div>
          </div>
        </div>
      </template>
    </Dialog>

    <Dialog :visible="!!etudiantADispenser" modal header="Dispenser de stage" :style="{ width: '90vw', maxWidth: '480px' }"
      @update:visible="etudiantADispenser = null">
      <p class="text-sm mb-3">
        Le stage de {{ etudiantADispenser?.studentName }} sera considéré comme fait : plus rien ne sera attendu de sa part.
      </p>
      <ValidatedInput v-model="motifDispense" name="motif-dispense" label="Motif" placeholder="Ex : semestre à l'étranger"
        :input-attrs="{ maxlength: 255 }" />
      <template #footer>
        <Button label="Annuler" severity="secondary" text @click="etudiantADispenser = null" />
        <Button label="Dispenser" icon="pi pi-verified" @click="validerDispense" />
      </template>
    </Dialog>
  </div>
</template>
