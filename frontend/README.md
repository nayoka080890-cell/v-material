# React + TypeScript + Vite

## API authentication

Set `VITE_API_URL` to the backend URL when building the frontend. The backend
must allow the frontend origin and the `Authorization` header in CORS, and its
database migrations must be applied before deploying.

Login uses a Sanctum bearer token stored in `sessionStorage` for the current
browser tab. Refreshing the tab keeps the login; closing it removes the local
token. Logging out revokes the token on the server. Tokens also expire after
the backend's `SESSION_LIFETIME` in minutes (120 by default), even if the tab
remains active. Closing a tab does not revoke the server token immediately.
Tokens in browser storage are accessible to JavaScript, so an XSS vulnerability
could expose them.

This template provides a minimal setup to get React working in Vite with HMR and some Oxlint rules.

Currently, two official plugins are available:

- [@vitejs/plugin-react](https://github.com/vitejs/vite-plugin-react/blob/main/packages/plugin-react) uses [Oxc](https://oxc.rs)
- [@vitejs/plugin-react-swc](https://github.com/vitejs/vite-plugin-react/blob/main/packages/plugin-react-swc) uses [SWC](https://swc.rs/)

## React Compiler

The React Compiler is not enabled on this template because of its impact on dev & build performances. To add it, see [this documentation](https://react.dev/learn/react-compiler/installation).

## Expanding the Oxlint configuration

If you are developing a production application, we recommend enabling type-aware lint rules by installing `oxlint-tsgolint` and editing `.oxlintrc.json`:

```json
{
  "$schema": "./node_modules/oxlint/configuration_schema.json",
  "plugins": ["react", "typescript", "oxc"],
  "options": {
    "typeAware": true
  },
  "rules": {
    "react/rules-of-hooks": "error",
    "react/only-export-components": ["warn", { "allowConstantExport": true }]
  }
}
```

See the [Oxlint rules documentation](https://oxc.rs/docs/guide/usage/linter/rules) for the full list of rules and categories.
