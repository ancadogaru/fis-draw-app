// Lint rules for both apps and the shared packages. Type checking is vue-tsc's job; this checks conventions.
import vue from 'eslint-plugin-vue'
import tseslint from 'typescript-eslint'
import vueParser from 'vue-eslint-parser'

export default [
  { ignores: ['**/dist/**', '**/node_modules/**', '**/coverage/**'] },
  {
    files: ['**/*.ts', '**/*.vue'],
    languageOptions: { parser: vueParser, parserOptions: { parser: tseslint.parser, sourceType: 'module', extraFileExtensions: ['.vue'] } },
    plugins: { vue },
    rules: {
      // Names say what they hold (AI.md, rule 7): no a, e, i, x, y. `id` is a word.
      'id-length': ['error', { min: 3, exceptions: ['id', '_'], properties: 'never' }],
    },
  },
]
