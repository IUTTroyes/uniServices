/**
 * Découpe un texte saisi librement en paragraphes et listes (lignes commençant par un tiret, une puce ou une étoile),
 * pour l'afficher sans interpréter de HTML.
 */
export const structurerTexte = (texte) => String(texte ?? '').split(/\r?\n/).reduce((blocs, ligne) => {
  const propre = ligne.trim();
  if (!propre) {
    blocs.push(null);
    return blocs;
  }
  const puce = propre.match(/^[-•*]\s+(.*)$/);
  const dernier = blocs.at(-1);
  if (puce) {
    if (dernier?.liste) dernier.liste.push(puce[1]);
    else blocs.push({ liste: [puce[1]] });
  } else if (dernier?.paragraphe) {
    dernier.paragraphe += `\n${propre}`;
  } else {
    blocs.push({ paragraphe: propre });
  }
  return blocs;
}, []).filter(Boolean);
