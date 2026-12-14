import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createPinia, setActivePinia } from 'pinia';

const mocks = vi.hoisted(() => ({
    getDepartementsPersonnel: vi.fn(),
    security: { departments: [], currentDepartment: null, loadSecurityContext: vi.fn() },
}));
vi.mock('@requests', () => ({
    getUserService: vi.fn().mockResolvedValue({ id: 7 }),
    changeDepartementActifService: vi.fn(),
    getAllStatutsService: vi.fn(),
    getEtudiantScolaritesService: vi.fn(),
    updateUserService: vi.fn(),
}));
vi.mock('@stores', () => ({
    useDepartementStore: () => mocks,
    useSecurity: () => mocks.security,
}));
vi.mock('@helpers/authService', () => ({
    getAuthenticatedUser: vi.fn().mockResolvedValue({ authenticated: true, userId: 7, type: 'personnels' }),
    logout: vi.fn(),
}));
import { useUsersStore } from './userStore';

describe('départements proposés à l’utilisateur', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        mocks.security.currentDepartment = { id: 1, actif: true };
        mocks.security.departments = [
            { id: 1, actif: true },
            { id: 2, actif: false },
            { id: 3, actif: true },
        ];
        mocks.getDepartementsPersonnel.mockResolvedValue([
            { id: 1, actif: true, departementPersonnel: { id: 11, defaut: true } },
            { id: 2, actif: false, departementPersonnel: { id: 12, defaut: false } },
            { id: 4, actif: true, departementPersonnel: { id: 14, defaut: false } },
        ]);
    });

    it('exclut les départements inactifs, sans rattachement ou hors du contexte autorisé', async () => {
        const store = useUsersStore();
        await store.getUser();
        expect(store.departements.map(d => d.id)).toEqual([1]);
        expect(store.departementDefaut.id).toBe(1);
        expect(store.departementDefaut.departementPersonnel.id).toBe(11);
        expect(store.departementsNotDefaut).toEqual([]);
    });

    it('reste vide si aucun département du personnel n’est accessible', async () => {
        mocks.security.departments = [{ id: 3, actif: true }];
        mocks.security.currentDepartment = { id: 3, actif: true };
        const store = useUsersStore();
        await store.getUser();
        expect(store.departements).toEqual([]);
        expect(store.departementDefaut).toEqual({});
    });
});
