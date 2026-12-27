import { defineConfig } from 'vitest/config';

// Les pages Twig se testent côté serveur (`WebTestCase`) ; Vitest ne sert qu'aux contrôleurs Stimulus
// qui portent de la logique.
export default defineConfig({
    test: {
        environment: 'jsdom',
        include: ['backend/assets/**/*.test.js'],
    },
});
