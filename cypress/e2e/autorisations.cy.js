describe('Autorisations côté serveur', () => {
  it('refuse un appel anonyme', () => {
    cy.request({ url: '/api/personnels', failOnStatusCode: false }).its('status').should('eq', 401);
  });

  it('interdit à un étudiant de créer un département', () => {
    cy.connexion('etudiant');
    cy.request({
      method: 'POST',
      url: '/api/structure_departements',
      headers: { 'Content-Type': 'application/ld+json' },
      body: { libelle: 'Interdit' },
      failOnStatusCode: false,
    }).its('status').should('eq', 403);
  });
});
