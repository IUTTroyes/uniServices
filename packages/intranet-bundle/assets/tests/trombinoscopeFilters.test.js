import { describe, expect, it, vi } from 'vitest';
import { ref } from 'vue';

vi.mock('@requests', () => ({
  getEtudiantsService: vi.fn(),
  getPersonnelsService: vi.fn(),
  exportTrombinoscopeSemestreService: vi.fn(),
  exportListingSemestreService: vi.fn(),
}));

import { mapEtudiantToStudentCard } from '@/composables/useTrombinoscope';
import { useFilters } from '@/composables/useFilters';

describe('Trombinoscope - filtrage par semestre', () => {
  it('conserve toutes les inscriptions semestrielles et filtre correctement sur S1 même si S2 est présent ou a des groupes', () => {
    const etudiantS1EtS2 = {
      id: 1,
      prenom: 'Alice',
      nom: 'Martin',
      mailUniv: 'alice.martin@univ.fr',
      numEtudiant: '20260001',
      anneeSortie: 0,
      scolarites: [
        {
          id: 10,
          actif: true,
          anneeUniversitaire: { id: 5, libelle: '2026-2027' },
          scolariteSemestre: [
            {
              id: 101,
              semestre: { id: 1, libelle: 'S1' },
              groupes: [],
            },
            {
              id: 102,
              semestre: { id: 2, libelle: 'S2' },
              groupes: [{ id: 20, libelle: 'TD B', type: 'TD' }],
            },
          ],
        },
      ],
    };

    const etudiantS1AvecGroupes = {
      id: 2,
      prenom: 'Bob',
      nom: 'Dupont',
      mailUniv: 'bob.dupont@univ.fr',
      numEtudiant: '20260002',
      anneeSortie: 0,
      scolarites: [
        {
          id: 11,
          actif: true,
          anneeUniversitaire: { id: 5, libelle: '2026-2027' },
          scolariteSemestre: [
            {
              id: 103,
              semestre: { id: 2, libelle: 'S2' },
              groupes: [{ id: 21, libelle: 'TD C', type: 'TD' }],
            },
            {
              id: 104,
              semestre: { id: 1, libelle: 'S1' },
              groupes: [{ id: 11, libelle: 'TD A', type: 'TD' }],
            },
          ],
        },
      ],
    };

    const etudiantS1Seulement = {
      id: 3,
      prenom: 'Claire',
      nom: 'Bernard',
      mailUniv: 'claire.bernard@univ.fr',
      numEtudiant: '20260003',
      anneeSortie: 0,
      scolarites: [
        {
          id: 12,
          actif: true,
          anneeUniversitaire: { id: 5, libelle: '2026-2027' },
          scolariteSemestre: [
            {
              id: 105,
              semestre: { id: 1, libelle: 'S1' },
              groupes: [{ id: 11, libelle: 'TD A', type: 'TD' }],
            },
          ],
        },
      ],
    };

    const students = ref([
      mapEtudiantToStudentCard(etudiantS1EtS2, 5, null),
      mapEtudiantToStudentCard(etudiantS1AvecGroupes, 5, null),
      mapEtudiantToStudentCard(etudiantS1Seulement, 5, null),
    ]);
    const staff = ref([]);

    const { filters, filteredStudents, updateFilters } = useFilters(students, staff);

    expect(filteredStudents.value).toHaveLength(3);

    // Filtre sur S1 (id: 1) : les 3 étudiants doivent apparaître, même ceux ayant S2 en premier ou avec groupes
    updateFilters({
      studentFilters: {
        ...filters.value.studentFilters,
        semester: 1,
      },
    });

    expect(filteredStudents.value).toHaveLength(3);
    expect(filteredStudents.value.map(s => s.id)).toEqual([3, 2, 1]);

    // La projection sur S1 ne mélange pas les groupes de S2
    const alice = filteredStudents.value.find(s => s.id === 1);
    expect(alice.semestre).toBe(1);
    expect(alice.semestreLibelle).toBe('S1');
    expect(alice.groupes.TD).toEqual([]);

    const bob = filteredStudents.value.find(s => s.id === 2);
    expect(bob.semestre).toBe(1);
    expect(bob.groupes.TD).toEqual(['TD A']);
    expect(bob.groupesIds.TD).toEqual([11]);

    // Filtre supplémentaire par groupe TD A (id: 11) : seuls Bob et Claire correspondent
    updateFilters({
      studentFilters: {
        ...filters.value.studentFilters,
        groupType: 'TD',
        group: 11,
      },
    });

    expect(filteredStudents.value.map(s => s.id)).toEqual([3, 2]);
  });

  it('reste rétrocompatible si semestres est absent sur les objets étudiants', () => {
    const students = ref([
      {
        id: 10,
        prenom: 'Luc',
        nom: 'Moreau',
        semestre: 1,
        semestreLibelle: 'S1',
        groupes: { CM: [], TD: ['TD A'], TP: [] },
        groupesIds: { CM: [], TD: [11], TP: [] },
      },
      {
        id: 11,
        prenom: 'Lea',
        nom: 'Petit',
        semestre: 3,
        semestreLibelle: 'S3',
        groupes: { CM: [], TD: ['TD D'], TP: [] },
        groupesIds: { CM: [], TD: [31], TP: [] },
      },
    ]);
    const staff = ref([]);

    const { filters, filteredStudents, updateFilters } = useFilters(students, staff);
    updateFilters({
      studentFilters: {
        ...filters.value.studentFilters,
        semester: 1,
      },
    });

    expect(filteredStudents.value.map(s => s.id)).toEqual([10]);
  });
});
