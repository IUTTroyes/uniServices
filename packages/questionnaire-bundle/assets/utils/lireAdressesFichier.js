/** Formats proposés pour importer des destinataires ; l'ancien format Excel .xls n'est pas lu. */
export const ACCEPT_DESTINATAIRES = '.xlsx,.csv,.tsv,.txt';
export const FORMATS_DESTINATAIRES = 'Formats attendus : XLSX, CSV, TSV ou TXT, 2 Mo maximum. L’ancien format Excel .xls n’est pas accepté : enregistrez le fichier en .xlsx.';

const TAILLE_MAX = 2_000_000;
const EMAIL = /[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/g;
// Aucun de ces caractères ne peut figurer dans une adresse : on découpe avant de chercher, pour que
// l'expression régulière ne s'applique qu'à des fragments courts.
const SEPARATEURS = /[\s,;"'<>()|]+/;
const LONGUEUR_MAX = 320;

function collecter(valeur, adresses) {
  for (const fragment of String(valeur ?? '').split(SEPARATEURS)) {
    if (!fragment.includes('@') || fragment.length > LONGUEUR_MAX) continue;
    for (const adresse of fragment.match(EMAIL) ?? []) adresses.add(adresse.toLowerCase());
  }
}

// Excel enregistre son « texte Unicode » en UTF-16 avec une marque d'ordre des octets.
async function lireTexte(fichier) {
  const octets = new Uint8Array(await fichier.arrayBuffer());
  let encodage = 'utf-8';
  if (octets[0] === 0xff && octets[1] === 0xfe) encodage = 'utf-16le';
  if (octets[0] === 0xfe && octets[1] === 0xff) encodage = 'utf-16be';
  return new TextDecoder(encodage).decode(octets);
}

/**
 * Adresses e-mail distinctes, en minuscules, trouvées dans toutes les cellules de toutes les feuilles.
 * Les messages des erreurs levées sont destinés à l'utilisateur.
 */
export async function lireAdressesFichier(fichier) {
  const extension = fichier.name.split('.').pop().toLowerCase();
  if (extension === 'xls') {
    throw new Error('L’ancien format Excel .xls n’est pas accepté : enregistrez le fichier en .xlsx.');
  }
  if (!ACCEPT_DESTINATAIRES.split(',').includes(`.${extension}`)) {
    throw new Error('Format non accepté. Formats attendus : XLSX, CSV, TSV ou TXT.');
  }
  if (fichier.size > TAILLE_MAX) throw new Error('Sélectionnez un fichier de 2 Mo maximum.');

  const adresses = new Set();
  try {
    if (extension === 'xlsx') {
      // Variante sans Web Worker : inutile à cette taille de fichier.
      const { default: lireClasseur } = await import('read-excel-file/universal-single-thread');
      for (const { data } of await lireClasseur(fichier)) {
        for (const ligne of data) ligne.forEach((cellule) => collecter(cellule, adresses));
      }
    } else {
      collecter(await lireTexte(fichier), adresses);
    }
  } catch (erreur) {
    console.error('Erreur lors de la lecture du fichier:', erreur);
    throw new Error(`Impossible de lire « ${fichier.name} ». Vérifiez qu’il s’agit d’un fichier valide.`);
  }

  return [...adresses];
}
