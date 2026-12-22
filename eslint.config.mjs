// ESLint flat config (Drupal 12 core runs ESLint 10).
export default [
  {
    linterOptions: {
      reportUnusedDisableDirectives: 'off',
    },
  },
  {
    ignores: [
      'node_modules/**',
      'tests/**',
      '**/cucumber.js',
      '**/playwright.config.ts',
      '**/*.es6.js',
      'node_modules/**/*',
      '.yarn/**/*',
      '**/webpack.config.js',
      '**/webpack.config.dev.js',
      '**/webpack.config.build.js',
      '**/webpack.config.build.claro9.js',
      '**/webpack.config.build.claro10.js',
      '**/webpack.config.build.plugins.js',
    ],
  },
  {
    files: ['**/*.js'],
    languageOptions: {
      ecmaVersion: 2022,
      sourceType: 'script',
    },
  },
];

