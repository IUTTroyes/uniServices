const APPLICATION = 'Uniservices';

/**
 * Titre d'onglet propre à chaque page (WCAG 2.4.2) : meta.title, sinon le dernier élément du fil d'Ariane,
 * sinon le nom du module tiré de l'adresse.
 */
export function titreDePage(route) {
  const ariane = route.meta?.breadcrumb;
  const segments = String(route.path ?? '').split('/').filter(Boolean);
  const module = segments[0] === 'auth' ? segments[1] : segments[0];
  const page = route.meta?.title
    || (Array.isArray(ariane) ? ariane.at(-1)?.label : null)
    || (module ? module.charAt(0).toUpperCase() + module.slice(1).replaceAll('-', ' ') : null);

  return page ? `${page} | ${APPLICATION}` : APPLICATION;
}
