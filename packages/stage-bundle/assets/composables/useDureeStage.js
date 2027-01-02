import { ref, toValue, watch } from 'vue';
import { getDureeStageService } from '../service/stage_duree';

/**
 * Durée d'une plage de stage, calculée par le serveur (seule source, cf. StageDuree).
 * `params` : { debut, fin, semaines?, periode?, interruptions? } ; null tant que les dates sont incomplètes.
 */
export function useDureeStage(params) {
    const bilan = ref(null);
    let demande = 0;

    watch(() => JSON.stringify(toValue(params)), async () => {
        const numero = ++demande;
        const valeur = toValue(params);
        if (!valeur?.debut || !valeur?.fin || valeur.fin < valeur.debut) {
            bilan.value = null;
            return;
        }
        try {
            const reponse = await getDureeStageService(valeur);
            if (numero === demande) bilan.value = reponse;
        } catch {
            // Journalisé par le service : le serveur contrôlera de toute façon à l'enregistrement.
            if (numero === demande) bilan.value = null;
        }
    }, { immediate: true });

    return { bilan };
}
