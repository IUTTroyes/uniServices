import api from '@helpers/axios';
import apiCall from '@helpers/apiCall';

/** Requête qui garde la réponse entière (en-têtes du fichier) comme données d'apiCall. Toasts laissés à l'écran par défaut. */
const avecEntetes = (methode) => (...args) => methode(...args).then(response => ({ status: response.status, data: response }));


const getFilenameFromDisposition = (disposition) => {
    if (!disposition) return null;
    // content-disposition: attachment; filename="export.xlsx"; filename*=UTF-8''export.xlsx
    const match = /filename\*=UTF-8''([^;\n]+)/i.exec(disposition) || /filename="?([^";\n]+)"?/i.exec(disposition);
    return match && match[1] ? decodeURIComponent(match[1]) : null;
};

// Écriture technique sans toast par défaut (aperçu, export, contrôle ou marquage automatique).
const exportService = async (data, scope, filename, showToast = false) => {
    try {
        const response = await apiCall(avecEntetes(api.post), [`/api/export/${scope}`, data, { responseType: 'blob' }], 'Export généré', 'Erreur lors de l’export', showToast);
        const contentType = response.headers?.['content-type'] || 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
        const blob = new Blob([response.data], { type: contentType });
        const url = window.URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        const fallbackName = `${filename}.xlsx`;
        a.download = getFilenameFromDisposition(response.headers?.['content-disposition']) || fallbackName;
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(() => window.URL.revokeObjectURL(url), 1000);
        return true;
    } catch (error) {
        console.error('Erreur dans exportService:', error);
        throw error;
    }
}

export { exportService };
