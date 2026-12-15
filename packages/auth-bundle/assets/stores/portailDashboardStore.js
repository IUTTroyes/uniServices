import { defineStore } from 'pinia';
import { computed, ref } from 'vue';
import {
    getWidgetsCatalogService,
    getWidgetsAvailableService,
    createDashboardLayoutService,
    updateDashboardLayoutService,
    deleteDashboardLayoutService,
    copierDashboardLayoutService,
} from '@requests';

const CLE_ESPACE = 'uniservices.portail.espace';

const lireEspace = () => {
    try { return sessionStorage.getItem(CLE_ESPACE); } catch { return null; }
};

// Disposition du Portail dans l'espace choisi (département actif, service, ou établissement) :
// partagée entre le Portail et sa page de personnalisation.
export const usePortailDashboardStore = defineStore('portailDashboard', () => {
    const espaceChoisi = ref(lireEspace());
    const espace = ref(null);
    const espaces = ref([]);
    const autresEspaces = ref(0);
    const layoutId = ref(null);
    const personnalise = ref(false);
    const widgets = ref([]);
    const disponibles = ref([]);

    const params = computed(() => (espaceChoisi.value ? { espace: espaceChoisi.value } : {}));

    const appliquerContexte = (response) => {
        espace.value = response?.espace ?? null;
        espaces.value = response?.espaces ?? [];
        autresEspaces.value = response?.autresEspaces ?? 0;
        layoutId.value = response?.layoutId ?? null;
        personnalise.value = Boolean(response?.personnalise);
        // Un espace mémorisé qui n'est plus proposé est remplacé par celui que le serveur a retenu.
        if (espace.value?.cle && espace.value.cle !== espaceChoisi.value) choisirEspace(espace.value.cle);
    };

    const choisirEspace = (cle) => {
        espaceChoisi.value = cle;
        try { sessionStorage.setItem(CLE_ESPACE, cle); } catch { /* stockage indisponible */ }
    };

    const chargerAffiches = async () => {
        const response = await getWidgetsCatalogService(params.value);
        appliquerContexte(response);
        widgets.value = response?.widgets ?? [];
        return widgets.value;
    };

    const chargerDisponibles = async () => {
        const response = await getWidgetsAvailableService('portail', params.value);
        appliquerContexte(response);
        disponibles.value = response?.widgets ?? [];
        return disponibles.value;
    };

    // liste : widgets affichés, dans l'ordre ({ code, colSpan, rowSpan }).
    const enregistrer = async (liste, showToast = true) => {
        const payload = liste.map(({ code, colSpan, rowSpan }) => ({ code, colSpan, rowSpan }));
        const layout = layoutId.value
            ? await updateDashboardLayoutService(layoutId.value, payload, showToast)
            : await createDashboardLayoutService(espace.value?.cle ?? espaceChoisi.value, payload, showToast);
        layoutId.value = layout?.id ?? layoutId.value;
        personnalise.value = true;
        return layout;
    };

    // La disposition affichée devient celle de tous les autres espaces de la personne.
    const copierVersAutresEspaces = async () => {
        if (!layoutId.value) await enregistrer(widgets.value.length ? widgets.value : disponibles.value.filter(w => w.enabled), false);
        return copierDashboardLayoutService(layoutId.value);
    };

    const reinitialiser = async () => {
        if (!layoutId.value) return;
        await deleteDashboardLayoutService(layoutId.value);
        layoutId.value = null;
        personnalise.value = false;
    };

    return {
        espace,
        espaces,
        espaceChoisi,
        autresEspaces,
        layoutId,
        personnalise,
        widgets,
        disponibles,
        params,
        choisirEspace,
        chargerAffiches,
        chargerDisponibles,
        enregistrer,
        copierVersAutresEspaces,
        reinitialiser,
    };
});
