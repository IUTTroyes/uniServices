import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@helpers/axios', () => ({ default: { get: vi.fn() } }));

import api from '@helpers/axios';
import { getPilotageServicesService, getPilotageTachesService } from '../service/pilotageService';

describe('pilotageService', () => {
    beforeEach(() => vi.clearAllMocks());

    it.each([
        ['services', getPilotageServicesService],
        ['tâches', getPilotageTachesService],
    ])('renvoie les %s sous forme de tableau', async (_, lire) => {
        api.get.mockResolvedValue({ status: 200, data: [{ cle: 'base' }] });

        const liste = await lire();

        expect(Array.isArray(liste)).toBe(true);
        expect(liste.map(element => element.cle)).toEqual(['base']);
    });
});
