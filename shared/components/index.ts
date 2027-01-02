import LayoutComponent from './components/layout/AppLayout.vue';
import FooterComponent from './components/layout/AppFooter.vue';
import TopbarComponent from './components/layout/AppTopbar.vue';
import SimpleSkeleton from './loader/SimpleSkeleton.vue';
import ArticleSkeleton from './loader/ArticleSkeleton.vue';
import ListSkeleton from './loader/ListSkeleton.vue';
import CardSkeleton from "./loader/CardSkeleton.vue";
import ApplicationBadge from "./components/Application/ApplicationBadge.vue";
import ErrorState from './components/ErrorState.vue';
const ErrorView = ErrorState;
import PhotoUser from './components/PhotoUser.vue';
import ProfilEtudiant from "./components/Etudiant/ProfilEtudiant/ProfilEtudiant.vue";
import ScolariteEtudiant from "./components/Etudiant/ProfilEtudiant/ScolariteEtudiant.vue";
import EtudiantApplicationsDialog from "./components/Etudiant/EtudiantApplicationsDialog.vue";
import PermissionGuard from "./components/Permission/PermissionGuard.vue";
import HabilitationRoles from "./components/Permission/HabilitationRoles.vue";
import GlobalLoader from "./loader/GlobalLoader.vue";
import Access from "./pages/Access.vue";
import ButtonDelete from "./components/Buttons/ButtonDelete.vue";
import ButtonEdit from "./components/Buttons/ButtonEdit.vue";
import ButtonInfo from "./components/Buttons/ButtonInfo.vue";
import ButtonSave from "./components/Buttons/ButtonSave.vue";
import ButtonDuplicate from "./components/Buttons/ButtonDuplicate.vue";
import { registerWidgetComponent, resolveWidgetComponent, widgetRegistry } from './components/Dashboard/widgets/widgetRegistry';
import HeaderComponent from './Header.vue'
import Kpi from './Kpi.vue'
import Card from './components/Card.vue'
import EmptyState from './components/EmptyState.vue'
import Alert from './components/Alert.vue'
import QuickActionCard from './components/QuickActionCard.vue'
import ActionButtonVertical from './components/ActionButtonVertical.vue'


// Form validation components
import FormValidator from './components/Forms/FormValidator.vue';
import ValidatedInput from './components/Forms/ValidatedInput.vue';
import DateRangeInput from './components/Forms/DateRangeInput.vue';
import AddressAutocomplete from './components/Forms/AddressAutocomplete.vue';
import { validationRules, validateField } from './utils/formValidation';
import { dateRangeError, dateToIso, isoToDate } from './utils/dateRange';

import ConfigOptionItem from './components/Configuration/ConfigOptionItem.vue';
import DepartementSelect from './components/Structure/DepartementSelect.vue';
import PersonnelSelect from './components/Structure/PersonnelSelect.vue';
import DepartementBadge from './components/Structure/DepartementBadge.vue';

export {
  // Composants utilitaires
  PermissionGuard,
  HabilitationRoles,
  ApplicationBadge,


  // Composants mineurs
  Access,
  GlobalLoader,
  CardSkeleton,
  ErrorState,
  ErrorView,
  PhotoUser,
  SimpleSkeleton,
  ArticleSkeleton,
  ListSkeleton,
  ButtonDelete,
  ButtonEdit,
  ButtonSave,
  ButtonInfo,
  ButtonDuplicate,

  // Composants majeurs
  LayoutComponent,
  HeaderComponent,
  FooterComponent,
  TopbarComponent,
  ProfilEtudiant,
  ScolariteEtudiant,
  EtudiantApplicationsDialog,
  registerWidgetComponent,
  resolveWidgetComponent,
  widgetRegistry,

  // Form validation exports
  FormValidator,
  ValidatedInput,
  DateRangeInput,
  dateRangeError,
  dateToIso,
  isoToDate,
  AddressAutocomplete,
  validationRules,
  validateField,

  Kpi,
  Card,
  EmptyState,
  Alert,
  QuickActionCard,
  ActionButtonVertical,
  ConfigOptionItem,
  DepartementSelect,
  PersonnelSelect,
  DepartementBadge
};
