import { getApplicationMeta } from './applicationColors.js';

const PORTAIL = getApplicationMeta('auth').name;

/**
 * Titre d'onglet propre à chaque page (WCAG 2.4.2) : meta.title, sinon le dernier élément du fil d'Ariane,
 * sinon le nom de l'application tiré de l'adresse.
 */
export function titreDePage(route) {
  const ariane = route.meta?.breadcrumb;
  const segments = String(route.path ?? '').split('/').filter(Boolean);
  const module = segments[0] === 'auth' ? segments[1] : segments[0];
  const application = module ? getApplicationMeta(module) : null;
  const page = route.meta?.title
    || (Array.isArray(ariane) ? ariane.at(-1)?.label : null)
    || (application?.brand ? application.name : null)
    || (module ? module.charAt(0).toUpperCase() + module.slice(1).replaceAll('-', ' ') : null);

  return page && page !== PORTAIL ? `${page} | ${PORTAIL}` : PORTAIL;
}
