import { createFilters } from '../createFilters';
import { FilterMatchMode } from '@primevue/core/api';

const defaultPersonnelFilters = {
    nom: { value: null, matchMode: FilterMatchMode.CONTAINS },
    prenom: { value: null, matchMode: FilterMatchMode.CONTAINS },
    statut: { value: null, matchMode: FilterMatchMode.EQUALS },
    numeroHarpege: { value: null, matchMode: FilterMatchMode.EQUALS },
    username: { value: null, matchMode: FilterMatchMode.CONTAINS },
    mailUniv: { value: null, matchMode: FilterMatchMode.EQUALS },
    // Identifiant du département, ou 'aucun' pour les personnels sans affectation de département.
    departement: { value: null, matchMode: FilterMatchMode.EQUALS },
};

export function usePersonnelFilters() {
    return createFilters(defaultPersonnelFilters);
}
