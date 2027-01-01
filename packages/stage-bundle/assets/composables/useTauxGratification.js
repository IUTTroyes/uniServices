import { ref, toValue, watch } from 'vue';
import { getTauxGratificationService } from '../service/stage_gratification';

/** Valeur affichée tant que le taux de l'établissement n'est pas chargé (le serveur reste seul juge). */
export const TAUX_PAR_DEFAUT = 4.35;

/** Taux horaire minimal de gratification ; suit la période quand elle est fournie. */
export function useTauxGratification(periodeId = null) {
    const taux = ref(TAUX_PAR_DEFAUT);

    watch(() => toValue(periodeId), async (id) => {
        try {
            const valeur = Number((await getTauxGratificationService(id))?.taux);
            if (valeur > 0) taux.value = valeur;
        } catch {
            // Journalisé par le service : la valeur par défaut reste affichée.
        }
    }, { immediate: true });

    return { taux };
}
