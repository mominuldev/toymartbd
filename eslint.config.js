import babelParser from '@babel/eslint-parser';
import reactHooks from 'eslint-plugin-react-hooks';

// Admin SPA lint (AUDIT F-4). Deliberately small: the two classic React hook rules only.
// Type checking is tsc's job (`npm run typecheck`); rule 26 and rule 35 are enforced by
// resources/js/admin/test/conventions.test.ts and the i18n gate.
//
// Parser: Babel, not typescript-eslint. typescript-eslint supports TypeScript < 6.1 only and
// this repo is on TypeScript 7, whose package has no JS compiler API. The hook rules need
// syntax, not types, and Babel's parser reads TypeScript syntax on its own. With babelrc and
// configFile off, @babel/eslint-parser reads only parserOpts.plugins (presets are ignored).
const parserFor = (plugins) => ({
    parser: babelParser,
    parserOptions: {
        requireConfigFile: false,
        babelOptions: { babelrc: false, configFile: false, parserOpts: { plugins } },
    },
});

const hooks = {
    linterOptions: {
        // A disable that no longer suppresses anything is an error, so every remaining
        // disable is one that was reviewed and still needed.
        reportUnusedDisableDirectives: 'error',
    },
    plugins: { 'react-hooks': reactHooks },
    rules: {
        'react-hooks/rules-of-hooks': 'error',
        'react-hooks/exhaustive-deps': 'error',
    },
};

export default [
    { ignores: ['public/**', 'vendor/**', 'node_modules/**', 'storage/**', 'bootstrap/**', '**/dist/**'] },
    // .ts files must not enable JSX: `<T>value` is a type assertion there, not an element.
    { files: ['resources/js/**/*.ts'], languageOptions: parserFor(['typescript']), ...hooks },
    { files: ['resources/js/**/*.tsx'], languageOptions: parserFor(['typescript', 'jsx']), ...hooks },
];
