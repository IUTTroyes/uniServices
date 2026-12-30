// Comptes des fixtures (back/src/DataFixtures/StructureUserFixtures.php).
const MOT_DE_PASSE = 'test';

Cypress.Commands.add('connexion', (username) => {
  cy.session(username, () => {
    cy.request('POST', '/api/login', { username, password: MOT_DE_PASSE });
  }, {
    validate() {
      cy.request('/api/me/security-context').its('status').should('eq', 200);
    },
    cacheAcrossSpecs: true,
  });
});

/** Mémorise les réponses 5xx de l'API pour que le test puisse les refuser. */
Cypress.Commands.add('surveillerErreursServeur', () => {
  const erreurs = [];
  cy.intercept('**/api/**', (req) => {
    req.on('response', (res) => {
      if (res.statusCode >= 500) {
        erreurs.push(`${res.statusCode} ${req.method} ${req.url}`);
      }
    });
  });
  cy.wrap(erreurs, { log: false }).as('erreursServeur');
});
