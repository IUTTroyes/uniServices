// Fonctions de requêtes de l'administration des établissements : opérations API Platform pour les entités,
// routes /api/organisation pour les agrégats et actions.
import { describe, it, expect, vi, beforeEach } from 'vitest';

const api = vi.hoisted(() => ({ get: vi.fn(), post: vi.fn(), put: vi.fn(), patch: vi.fn(), delete: vi.fn() }));
const toast = vi.hoisted(() => ({ showSuccess: vi.fn(), showDanger: vi.fn() }));
vi.mock('@helpers/axios', () => ({ default: api }));
vi.mock('@helpers/toast.js', () => toast);

import { createServiceService, updateServiceService, deleteServiceService } from './structure_services/serviceService.js';
import { getMembresStructureService, saveMembreStructureService, updateDirectionStructureService } from './structure_services/structureMembresService.js';
import { createEtablissementService, deleteEtablissementService, getEtablissementStructuresService } from './etablissementService.js';
import { getPermissionsCatalogueService, updateConfigurationCommuneService } from './organisationService.js';

const ok = (data, status = 200) => ({ status, data });

describe('requêtes de l’administration des établissements', () => {
    beforeEach(() => vi.clearAllMocks());

    it('écrit un service par les opérations API Platform', async () => {
        api.post.mockResolvedValue(ok({ id: 4, libelle: 'Scolarité' }, 201));
        api.patch.mockResolvedValue(ok({ id: 4 }));
        api.delete.mockResolvedValue(ok(null, 204));
        expect(await createServiceService({ libelle: 'Scolarité', etablissement: '/api/etablissements/2' })).toEqual({ id: 4, libelle: 'Scolarité' });
        expect(api.post).toHaveBeenCalledWith('/api/structure_services', { libelle: 'Scolarité', etablissement: '/api/etablissements/2' }, { headers: { 'Content-Type': 'application/ld+json' } });
        await updateServiceService(4, { actif: false });
        expect(api.patch).toHaveBeenCalledWith('/api/structure_services/4', { actif: false }, { headers: { 'Content-Type': 'application/merge-patch+json' } });
        await deleteServiceService(4);
        expect(api.delete).toHaveBeenCalledWith('/api/structure_services/4');
        expect(toast.showSuccess).toHaveBeenCalledTimes(3);
    });

    it('affiche le motif du refus renvoyé par le serveur', async () => {
        api.delete.mockRejectedValue({ response: { status: 409, data: { detail: 'Ce service a des personnels.' } } });
        await expect(deleteServiceService(4)).rejects.toBeTruthy();
        expect(toast.showDanger).toHaveBeenCalledWith('Ce service a des personnels.');
    });

    it('crée et supprime un établissement par ses opérations API Platform', async () => {
        api.post.mockResolvedValue(ok({ id: 9 }, 201));
        api.delete.mockResolvedValue(ok(null, 204));
        await createEtablissementService({ libelle: 'Campus', pedagogique: true, actif: true });
        expect(api.post).toHaveBeenCalledWith('/api/etablissements', { libelle: 'Campus', pedagogique: true, actif: true }, { headers: { 'Content-Type': 'application/ld+json' } });
        await deleteEtablissementService(9, 'Campus');
        expect(api.delete).toHaveBeenCalledWith('/api/etablissements/9', { params: { confirmation: 'Campus' } });
    });

    it('lit les agrégats et désigne la direction par les routes organisation', async () => {
        api.get.mockResolvedValueOnce(ok({ departements: [], services: [] }));
        expect(await getEtablissementStructuresService(2)).toEqual({ departements: [], services: [] });
        api.get.mockResolvedValueOnce(ok({ membres: [], rolesReserves: [] }));
        expect((await getMembresStructureService('services', 4)).membres).toEqual([]);
        expect(api.get).toHaveBeenLastCalledWith('/api/organisation/structures/services/4/membres');
        api.put.mockResolvedValueOnce(ok([{ personnel: 7 }]));
        expect([...await saveMembreStructureService('services', 4, 7, { permissions: [] })]).toEqual([{ personnel: 7 }]);
        api.put.mockResolvedValueOnce(ok([{ id: 7, libelle: 'Test' }]));
        expect([...await updateDirectionStructureService('departements', 3, [7], false)]).toEqual([{ id: 7, libelle: 'Test' }]);
        expect(api.put).toHaveBeenLastCalledWith('/api/organisation/structures/departements/3/direction', { direction: [7] });
        expect(toast.showSuccess).toHaveBeenCalledTimes(1);
    });

    it('enregistre la configuration commune et aplatit le catalogue des permissions', async () => {
        api.put.mockResolvedValue(ok({ saved: true }));
        await updateConfigurationCommuneService({ bundles: { intranet: true } });
        expect(api.put).toHaveBeenCalledWith('/api/organisation/instance', { bundles: { intranet: true } });
        api.get.mockResolvedValue(ok({ intranet: [{ role: 'ROLE_A' }], finance: [{ role: 'ROLE_B' }] }));
        expect(await getPermissionsCatalogueService()).toEqual([{ role: 'ROLE_A' }, { role: 'ROLE_B' }]);
    });
});
