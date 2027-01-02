// Plages de dates échangées au format 'AAAA-MM-JJ', comparables comme des chaînes.

export const isoToDate = (iso) => (iso ? new Date(`${iso}T00:00:00`) : null);

export const dateToIso = (date) => {
  if (!(date instanceof Date) || Number.isNaN(date.getTime())) return '';
  const deux = (n) => String(n).padStart(2, '0');
  return `${date.getFullYear()}-${deux(date.getMonth() + 1)}-${deux(date.getDate())}`;
};

const enFrancais = (iso) => iso.split('-').reverse().join('/');

/** Message d'erreur de la plage, ou null si elle est acceptable. */
export const dateRangeError = ({ start, end, required = false, allowSameDay = false, min = '', max = '' }) => {
  if (required && (!start || !end)) return 'Les deux dates sont obligatoires.';
  if (start && end) {
    if (end < start) return 'La date de fin précède la date de début.';
    if (end === start && !allowSameDay) return 'La date de fin doit être postérieure à la date de début.';
  }
  if (min && [start, end].some((d) => d && d < min)) return `Les dates ne peuvent pas précéder le ${enFrancais(min)}.`;
  if (max && [start, end].some((d) => d && d > max)) return `Les dates ne peuvent pas dépasser le ${enFrancais(max)}.`;
  return null;
};
