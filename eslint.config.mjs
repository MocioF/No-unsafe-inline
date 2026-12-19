import globals from "globals";
import pluginJs from "@eslint/js";


export default [
  {
    ignores: [
      "**/*.min.js",
      "vendor/",
      "src/rubix/",
      "node_modules/",
    ],
  },
  pluginJs.configs.recommended,
  {
    files: ["**/*.js"],
    languageOptions: {
      sourceType: "script",
      globals: {
        ...globals.browser,
        jQuery: "readonly",
        wp: "readonly",
      },
    },
  },
  {
    // Build scripts: Node.js modules.
    files: ["bin/**/*.mjs"],
    languageOptions: {
      sourceType: "module",
      globals: globals.node,
    },
  },
  {
    // Browser tests: Node.js, with functions run in the page.
    files: ["tests/browser/**/*.cjs"],
    languageOptions: {
      sourceType: "commonjs",
      globals: {
        ...globals.node,
        ...globals.browser,
      },
    },
  },
];
