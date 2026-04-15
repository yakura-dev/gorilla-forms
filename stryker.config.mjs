/** @type {Record<string, unknown>} */
export default {
  mutate: [
    'src/frontend/conditional-logic.ts',
    'src/frontend/utils/sanitize-html.ts',
    'src/frontend/calculation-engine.ts',
    'src/frontend/analytics.ts',
    'src/frontend/stores/form-state.svelte.ts',
    'src/lib/store.svelte.ts',
    'src/lib/api.ts',
  ],
  testRunner: 'vitest',
  checkers: ['typescript'],
  reporters: ['clear-text', 'html', 'json'],
  htmlReporter: { fileName: 'build/stryker-report.html' },
  vitest: { configFile: 'vitest.config.ts' },
  thresholds: { high: 80, low: 60, break: 50 },
};
