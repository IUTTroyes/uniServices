// Ouvre les principales pages d'un chef de département : ni refus d'accès, ni page introuvable, ni 5xx.
const PAGES = [
  '/app/intranet',
  '/app/intranet/pedagogie',
  '/app/intranet/agenda',
  '/app/intranet/trombinoscope',
  '/app/intranet/administration',
  '/app/stage',
  '/app/unifolio',
  '/app/questionnaire',
  '/app/helpdesk',
  '/app/auth/profil',
];

describe('Principales pages d’un personnel', () => {
  beforeEach(() => {
    cy.surveillerErreursServeur();
    cy.connexion('personnel');
  });

  PAGES.forEach((page) => {
    it(`affiche ${page}`, function () {
      cy.visit(page);
      cy.get('main, .layout-main-container').should('be.visible');
      // Laisse partir et revenir les appels de chargement de la page.
      cy.wait(1500);
      cy.location('pathname').should('not.match', /\/app\/(404|500|access|auth\/login)$/);
      cy.wrap(this.erreursServeur).should('deep.equal', []);
    });
  });
});
