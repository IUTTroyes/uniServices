import { ref } from 'vue';
import { hasPermission } from '@utils/permissions';

/** Nom court de l'enseignement affiché, renseigné par la fiche : la route seule ne le connaît pas. */
export const enseignementCourant = ref('');

/** Dashboard > Pédagogie > enseignement. Pédagogie n'est un lien que pour qui peut ouvrir cette page. */
export const filArianeEnseignement = () => [
  { label: 'Dashboard', route: '/intranet' },
  { label: 'Pédagogie', route: hasPermission('isEnseignant') ? '/intranet/pedagogie' : null, icon: 'pi pi-book' },
  { label: enseignementCourant.value || 'Enseignement', route: null },
];
