const saisirIdentifiants = (username, password) => {
  cy.get('#username').type(username);
  cy.get('#password').type(password, { log: false });
  cy.contains('button', 'Connexion invité').click();
};

describe('Authentification', () => {
  it('redirige un visiteur anonyme vers la connexion', () => {
    cy.visit('/app/auth/portail');
    cy.location('pathname').should('eq', '/app/auth/login');
    cy.get('#username').should('be.visible');
  });

  it('refuse un mot de passe erroné', () => {
    cy.visit('/app/auth/login');
    saisirIdentifiants('personnel', 'mauvais-mot-de-passe');
    cy.contains('Login ou mot de passe incorrect').should('be.visible');
    cy.location('pathname').should('eq', '/app/auth/login');
  });

  it('connecte un personnel puis le déconnecte', () => {
    cy.visit('/app/auth/login');
    saisirIdentifiants('personnel', 'test');
    cy.location('pathname').should('eq', '/app/auth/portail');
    cy.contains('Espace MMI').should('be.visible');

    cy.visit('/app/auth/portail?logout');
    cy.location('pathname').should('eq', '/app/auth/login');
    cy.request({ url: '/api/me/security-context', failOnStatusCode: false }).its('status').should('eq', 401);
  });
});
