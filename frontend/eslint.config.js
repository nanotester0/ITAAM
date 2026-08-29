import js from '@eslint/js';
import reactHooks from 'eslint-plugin-react-hooks';
import globals from 'globals';
import tseslint from 'typescript-eslint';

export default tseslint.config(
  { ignores: ['dist', 'coverage', 'node_modules', 'src/shared/api/schema.d.ts'] },
  {
    files: ['**/*.{ts,tsx}'],
    extends: [js.configs.recommended, ...tseslint.configs.strictTypeChecked],
    languageOptions: {
      ecmaVersion: 2023,
      globals: globals.browser,
      parserOptions: {
        projectService: true,
        tsconfigRootDir: import.meta.dirname,
      },
    },
    plugins: { 'react-hooks': reactHooks },
    rules: {
      ...reactHooks.configs.recommended.rules,

      // `any` is banned outright by the coding standard; `mixed`-equivalents need justification.
      '@typescript-eslint/no-explicit-any': 'error',
      '@typescript-eslint/no-unsafe-assignment': 'error',
      '@typescript-eslint/explicit-module-boundary-types': 'off',
      '@typescript-eslint/consistent-type-imports': ['error', { prefer: 'type-imports' }],

      // Guard clauses over nesting; the standard caps nesting at two levels.
      'max-depth': ['error', 2],
      complexity: ['error', 10],
      'no-else-return': 'error',

      // No magic values: numbers belong in named constants.
      'no-magic-numbers': [
        'warn',
        { ignore: [0, 1, -1, 2, 100], ignoreArrayIndexes: true, enforceConst: true },
      ],

      // Dead code is removed, never commented out.
      'no-unused-vars': 'off',
      '@typescript-eslint/no-unused-vars': ['error', { argsIgnorePattern: '^_' }],

      // The frontend mirror of deptrac: features may not reach into each other's internals.
      'no-restricted-imports': [
        'error',
        {
          patterns: [
            {
              group: ['../../*'],
              message: 'Use the @/ alias instead of deep relative paths.',
            },
            {
              group: ['@/demo/*'],
              message: 'Demo fixtures must not be imported by production feature code.',
            },
          ],
        },
      ],

      // Credential plaintext must never reach the console.
      'no-console': ['error', { allow: ['warn', 'error'] }],
    },
  },
  {
    // The demo session and its consumers in app chrome are the one sanctioned exception.
    files: ['src/demo/**', 'src/app/components/**', 'src/App.tsx', 'src/test/**'],
    rules: { 'no-restricted-imports': 'off' },
  },
  {
    files: ['**/*.test.{ts,tsx}', 'mocks/**', 'vite.config.ts'],
    rules: {
      'no-magic-numbers': 'off',
      '@typescript-eslint/no-unsafe-assignment': 'off',
    },
  },
);
