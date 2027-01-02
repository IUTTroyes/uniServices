import { describe, it, expect } from 'vitest';
import { colonnesPrevisionnel, lireCsvPrevisionnel } from './previsionnelCsv.js';

const entete = colonnesPrevisionnel.join(';');
// jsdom n'implémente pas File.text() : un objet équivalent suffit.
const csv = (contenu) => ({ size: contenu.length, text: async () => contenu });

describe('lireCsvPrevisionnel', () => {
  it('lit le modèle avec BOM, virgules décimales, guillemets et lignes vides', async () => {
    const lignes = await lireCsvPrevisionnel(csv(`\ufeff${entete}\r\n12;"R1;01";1,5;1;0;0;0;0;0;0\r\n;;;;;;;;;\r\n\r\n`));

    expect(lignes).toEqual([{
      personnel: 12,
      enseignement: 'R1;01',
      heures: { CM: 1.5, TD: 0, TP: 0, Projet: 0 },
      groupes: { CM: 1, TD: 0, TP: 0, Projet: 0 },
    }]);
  });

  it('refuse des colonnes différentes du modèle', async () => {
    await expect(lireCsvPrevisionnel(csv('personnel;enseignement\n1;R101'))).rejects.toThrow('modèle');
  });

  it('refuse un guillemet non fermé', async () => {
    await expect(lireCsvPrevisionnel(csv(`${entete}\n1;"R101;0;0;0;0;0;0;0;0`))).rejects.toThrow('mal formé');
  });

  it('indique la ligne invalide', async () => {
    await expect(lireCsvPrevisionnel(csv(`${entete}\n0;R101;0;0;0;0;0;0;0;0`))).rejects.toThrow('Ligne 2');
  });
});
