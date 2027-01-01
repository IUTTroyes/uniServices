const applications = () => cy.get('nav[aria-labelledby="portail-applications-title"]');

describe('Portail', () => {
  beforeEach(() => cy.surveillerErreursServeur());
  afterEach(function () {
    expect(this.erreursServeur, 'réponses 5xx de l’API').to.deep.equal([]);
  });

  it('propose à un personnel les applications de son département', () => {
    cy.connexion('personnel');
    cy.visit('/app/auth/portail');
    cy.contains('Espace MMI').should('be.visible');
    applications().should('contain', 'UniTranet').and('contain', 'UniStages');
  });

  it('limite un étudiant à ses applications, sans la configuration', () => {
    cy.connexion('etudiant');
    cy.visit('/app/auth/portail');
    applications().should('contain', 'UniTranet').and('not.contain', 'Configuration');

    cy.visit('/app/auth/configuration/annees-universitaires');
    cy.location('pathname').should('eq', '/app/access');
  });
});
