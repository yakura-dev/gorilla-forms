# Third-Party Notices

Yakura Gorilla Forms ("the plugin") is licensed under GPL-2.0-or-later. The plugin makes use of, or is built with, the following third-party open source projects. Each is the property of its respective owner and is distributed under its own license, summarized below.

This file is provided as a courtesy and a record of attribution. Where a license requires the inclusion of its full text or copyright notice, the corresponding upstream `LICENSE` file in `node_modules/` or `vendor/` (after running `npm install` and `composer install`) is the authoritative source.

---

## 1. Bundled at Runtime

These libraries are compiled or otherwise included into the JavaScript and CSS bundles distributed in `assets/js/` and `assets/css/`. They run in the user's browser when a form is rendered or when the admin form editor is loaded.

| Package | Version | License | Source |
|---|---|---|---|
| `svelte` | ^5.45 | MIT | https://github.com/sveltejs/svelte |
| `@lucide/svelte` | ^0.577 | ISC | https://github.com/lucide-icons/lucide |
| `clsx` | ^2.1 | MIT | https://github.com/lukeed/clsx |

> `clsx` is included transitively via the Svelte 5 client runtime.

### PHP runtime

The plugin's PHP code uses only WordPress core APIs and the PHP standard library. **No Composer packages ship with the distributed plugin.** All PHP dependencies listed below are development-only.

### Optional integrations

The plugin will use the following library if it is present in the host WordPress installation, but does not bundle, install, or require it:

| Package | License | Source | Used For |
|---|---|---|---|
| `dompdf/dompdf` | LGPL-2.1 | https://github.com/dompdf/dompdf | PDF entry export (when available) |

---

## 2. Build Tools (Node.js)

These packages are used during `npm run build` to compile, bundle, and process source files. They are **not** included in the distributed plugin.

| Package | License | Source |
|---|---|---|
| `vite` | MIT | https://github.com/vitejs/vite |
| `@sveltejs/vite-plugin-svelte` | MIT | https://github.com/sveltejs/vite-plugin-svelte |
| `@tsconfig/svelte` | MIT | https://github.com/tsconfig/bases |
| `@types/node` | MIT | https://github.com/DefinitelyTyped/DefinitelyTyped |
| `typescript` | Apache-2.0 | https://github.com/microsoft/TypeScript |
| `sass` | MIT | https://github.com/sass/dart-sass |

---

## 3. Linting and Formatting (Node.js)

| Package | License | Source |
|---|---|---|
| `eslint` | MIT | https://github.com/eslint/eslint |
| `@eslint/js` | MIT | https://github.com/eslint/eslint |
| `typescript-eslint` | MIT | https://github.com/typescript-eslint/typescript-eslint |
| `eslint-plugin-svelte` | MIT | https://github.com/sveltejs/eslint-plugin-svelte |
| `prettier` | MIT | https://github.com/prettier/prettier |
| `prettier-plugin-svelte` | MIT | https://github.com/sveltejs/prettier-plugin-svelte |
| `svelte-check` | MIT | https://github.com/sveltejs/language-tools |

---

## 4. Testing (Node.js)

| Package | License | Source |
|---|---|---|
| `vitest` | MIT | https://github.com/vitest-dev/vitest |
| `@vitest/coverage-v8` | MIT | https://github.com/vitest-dev/vitest |
| `happy-dom` | MIT | https://github.com/capricorn86/happy-dom |
| `msw` | MIT | https://github.com/mswjs/msw |
| `@playwright/test` | Apache-2.0 | https://github.com/microsoft/playwright |
| `@axe-core/playwright` | MPL-2.0 | https://github.com/dequelabs/axe-core-npm |

---

## 5. Code Analysis (Node.js)

| Package | License | Source |
|---|---|---|
| `jscpd` | MIT | https://github.com/kucherenko/jscpd |
| `knip` | ISC | https://github.com/webpro-nl/knip |
| `madge` | MIT | https://github.com/pahen/madge |

---

## 6. PHP Development Tools (Composer)

These are used for PHP testing, coding standard enforcement, and static analysis. They are listed under `require-dev` in `composer.json` and are **not** included in the distributed plugin.

| Package | License | Source |
|---|---|---|
| `phpunit/phpunit` | BSD-3-Clause | https://github.com/sebastianbergmann/phpunit |
| `yoast/phpunit-polyfills` | BSD-3-Clause | https://github.com/Yoast/PHPUnit-Polyfills |
| `squizlabs/php_codesniffer` | BSD-3-Clause | https://github.com/PHPCSStandards/PHP_CodeSniffer |
| `wp-coding-standards/wpcs` | MIT | https://github.com/WordPress/WordPress-Coding-Standards |
| `phpstan/phpstan` | MIT | https://github.com/phpstan/phpstan |
| `phpstan/extension-installer` | MIT | https://github.com/phpstan/extension-installer |
| `phpstan/phpstan-deprecation-rules` | MIT | https://github.com/phpstan/phpstan-deprecation-rules |
| `szepeviktor/phpstan-wordpress` | MIT | https://github.com/szepeviktor/phpstan-wordpress |
| `tomasvotruba/unused-public` | MIT | https://github.com/TomasVotruba/unused-public |
| `dealerdirect/phpcodesniffer-composer-installer` | MIT | https://github.com/PHPCSStandards/composer-installer |

---

## 7. Host Platform

| Project | License | Source |
|---|---|---|
| WordPress | GPL-2.0-or-later | https://github.com/WordPress/WordPress |

---

## License Summaries

The licenses referenced above are all OSI-approved and broadly compatible with GPL-2.0-or-later distribution. Brief descriptions:

- **MIT** — Permissive. Allows reuse, modification, and distribution; requires preservation of copyright and license notice.
- **ISC** — Functionally equivalent to MIT, simplified wording.
- **BSD-3-Clause** — Permissive. Similar to MIT with an additional clause forbidding endorsement use of contributor names.
- **Apache-2.0** — Permissive with explicit patent grant; requires preservation of license, copyright, and `NOTICE` files where present.
- **MPL-2.0** — File-level weak copyleft. Modifications to MPL-licensed files must remain MPL; the rest of the project is unaffected.
- **LGPL-2.1** — Library copyleft. Modifications to the library itself must be shared under LGPL; linking is permitted.
- **GPL-2.0-or-later** — Strong copyleft (the plugin's own license).

The full text of each license is available in the corresponding upstream repository linked above. Local copies install automatically into `node_modules/<package>/LICENSE` and `vendor/<package>/LICENSE` after running `npm install` and `composer install`.

---

If you believe an attribution is missing, incorrect, or out of date, please open an issue at https://github.com/yakura-dev/gorilla-forms/issues so we can correct it.
