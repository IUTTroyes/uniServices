const { defineConfig } = require('cypress');

// Les serveurs et la base jetable sont préparés par scripts/e2e.sh.
module.exports = defineConfig({
  e2e: {
    baseUrl: 'http://localhost:3010',
    specPattern: 'cypress/e2e/**/*.cy.js',
    supportFile: 'cypress/support/e2e.js',
  },
  viewportWidth: 1440,
  viewportHeight: 900,
  video: false,
  retries: { runMode: 1, openMode: 0 },
});
