import api from '@helpers/axios';
import apiCall from '@helpers/apiCall';

/** Requête qui garde la réponse entière (en-têtes du fichier) comme données d'apiCall. Toasts laissés à l'écran par défaut. */
const avecEntetes = (methode) => (...args) => methode(...args).then(response => ({ status: response.status, data: response }));


const getFilenameFromDisposition = (disposition, fallbackName) => {
    if (!disposition) return fallbackName;
    const match = /filename\*=UTF-8''([^;\n]+)/i.exec(disposition) || /filename="?([^";\n]+)"?/i.exec(disposition);
    return match && match[1] ? decodeURIComponent(match[1]) : fallbackName;
};

const triggerBlobDownload = (response, fallbackName) => {
    const contentType = response.headers?.['content-type'] || 'application/octet-stream';
    const blob = new Blob([response.data], { type: contentType });
    const url = window.URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = getFilenameFromDisposition(response.headers?.['content-disposition'], fallbackName);
    document.body.appendChild(link);
    link.click();
    link.remove();
    setTimeout(() => window.URL.revokeObjectURL(url), 1000);
    return true;
};

const exportListingGroupeService = async (groupeId, format = 'pdf', semestreId = null, showToast = false) => {
    try {
        const response = await apiCall(avecEntetes(api.get), [`/api/intranet/export/listing/groupe/${groupeId}`, {
            params: {
                format,
                semestre: semestreId,
            },
            responseType: 'blob',
        }], 'Listing exporté', 'Erreur lors de l’export du listing', showToast);
        const ext = format === 'xlsx' ? 'xlsx' : (format === 'csv' ? 'csv' : 'pdf');
        return triggerBlobDownload(response, `listing_groupe_${groupeId}.${ext}`);
    } catch (error) {
        console.error('Erreur dans exportListingGroupeService:', error);
        throw error;
    }
};

const exportListingSemestreService = async (semestreId, format = 'pdf', type = null, groupeId = null, showToast = false) => {
    try {
        const params = { format };
        if (type && type !== 'ALL') {
            params.type = type;
        }
        if (groupeId) {
            params.groupeId = groupeId;
        }

        const response = await apiCall(avecEntetes(api.get), [`/api/intranet/export/listing/semestre/${semestreId}`, {
            params,
            responseType: 'blob',
        }], 'Listing exporté', 'Erreur lors de l’export du listing', showToast);
        const ext = format === 'xlsx' ? 'xlsx' : (format === 'csv' ? 'csv' : 'pdf');
        return triggerBlobDownload(response, `listing_semestre_${semestreId}.${ext}`);
    } catch (error) {
        console.error('Erreur dans exportListingSemestreService:', error);
        throw error;
    }
};

const exportTrombinoscopeSemestreService = async (semestreId, type = null, groupeId = null, showToast = false) => {
    try {
        const params = {};
        if (type && type !== 'ALL') {
            params.type = type;
        }
        if (groupeId) {
            params.groupeId = groupeId;
        }

        const response = await apiCall(avecEntetes(api.get), [`/api/intranet/export/trombinoscope/semestre/${semestreId}`, {
            params,
            responseType: 'blob',
        }], 'Trombinoscope exporté', 'Erreur lors de l’export du trombinoscope', showToast);
        return triggerBlobDownload(response, `trombinoscope_semestre_${semestreId}.pdf`);
    } catch (error) {
        console.error('Erreur dans exportTrombinoscopeSemestreService:', error);
        throw error;
    }
};

// Écriture technique sans toast par défaut (aperçu, export, contrôle ou marquage automatique).
const exportPersonnaliseService = async (payload, showToast = false) => {
    try {
        const response = await apiCall(avecEntetes(api.post), ['/api/intranet/export/personnalise', payload, {
            responseType: 'blob',
        }], 'Export généré', 'Erreur lors de l’export personnalisé', showToast);
        const format = payload.format || 'xlsx';
        const ext = format === 'pdf' ? 'pdf' : (format === 'csv' ? 'csv' : 'xlsx');
        return triggerBlobDownload(response, `export_personnalise.${ext}`);
    } catch (error) {
        console.error('Erreur dans exportPersonnaliseService:', error);
        throw error;
    }
};

export {
    exportListingGroupeService,
    exportListingSemestreService,
    exportTrombinoscopeSemestreService,
    exportPersonnaliseService,
};
