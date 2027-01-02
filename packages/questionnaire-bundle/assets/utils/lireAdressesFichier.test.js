// @vitest-environment node
import { describe, it, expect, vi } from 'vitest';
import { ACCEPT_DESTINATAIRES, lireAdressesFichier } from './lireAdressesFichier.js';

// Classeur fictif de deux feuilles (en-tête et une adresse, puis une seconde adresse).
const CLASSEUR = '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';

describe('lireAdressesFichier', () => {
  it('lit toutes les feuilles d’un classeur XLSX', async () => {
    const fichier = new File([Buffer.from(CLASSEUR, 'base64')], 'liste.xlsx');

    expect(await lireAdressesFichier(fichier)).toEqual(['alice@exemple.test', 'bob@exemple.test']);
  });

  it('extrait les adresses distinctes d’un fichier texte', async () => {
    const fichier = new File(['nom;mail\nA;"a@exemple.test"\nB;<A@exemple.test>, b@exemple.test'], 'liste.csv');

    expect(await lireAdressesFichier(fichier)).toEqual(['a@exemple.test', 'b@exemple.test']);
  });

  it('lit le texte Unicode (UTF-16) exporté par Excel', async () => {
    const octets = Buffer.from('\ufeffmail\ta@exemple.test', 'utf16le');

    expect(await lireAdressesFichier(new File([octets], 'liste.txt'))).toEqual(['a@exemple.test']);
  });

  it('refuse l’ancien format .xls, absent des formats proposés', async () => {
    expect(ACCEPT_DESTINATAIRES.split(',')).not.toContain('.xls');
    await expect(lireAdressesFichier(new File(['x'], 'liste.XLS'))).rejects.toThrow('.xlsx');
  });

  it('refuse un fichier de plus de 2 Mo', async () => {
    await expect(lireAdressesFichier(new File(['a'.repeat(2_000_001)], 'liste.csv'))).rejects.toThrow('2 Mo');
  });

  it('signale un classeur illisible', async () => {
    vi.spyOn(console, 'error').mockImplementation(() => {});

    await expect(lireAdressesFichier(new File(['pas un zip'], 'liste.xlsx'))).rejects.toThrow('Impossible de lire');
  });
});
