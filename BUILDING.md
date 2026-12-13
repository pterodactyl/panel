# Building Jetavie Panel

This guide covers the frontend asset workflow for Jetavie Panel. The application uses Laravel on the backend and React, TypeScript, Tailwind CSS, and Webpack for the frontend.

> These instructions describe the development toolchain. They are not a complete production installation guide. For deployment, start with the [Pterodactyl Panel installation documentation](https://pterodactyl.io/panel/1.0/getting_started.html) and review Jetavie's project-specific changes.

## Prerequisites

Install the following tools:

- PHP 8.2 or newer, with the extensions required by the application.
- Composer.
- Node.js 22 or newer.
- Yarn Classic (1.x).
- A supported MySQL or MariaDB server for a working local application.
- Redis if your local queue/cache configuration uses it.
- Git.

The Panel's game-server runtime is provided by a compatible Wings installation. Wings is a separate service and is not built by this repository.

## Install frontend dependencies

From the repository root:

```bash
yarn install --frozen-lockfile
```

If you intentionally update dependencies, use `yarn install` and review the resulting lockfile changes before committing.

## Build frontend assets

Build the development assets:

```bash
yarn build
```

Watch source files and rebuild when they change:

```bash
yarn watch
```

Build optimized production assets:

```bash
yarn build:production
```

Compiled assets are written under `public/assets/`. Do not commit generated files unless the repository's release process explicitly requires them.

## Frontend quality checks

Run the checks available in `package.json`:

```bash
yarn tsc
yarn lint
yarn test --runInBand
```

A check may expose pre-existing issues unrelated to your change. Record the exact command and failure output rather than silently skipping it.

## Backend dependencies and checks

Install PHP dependencies:

```bash
composer install
```

Prepare the local environment using the application's documented setup process. Do not copy production credentials into a development environment.

Run the test suite:

```bash
php artisan test
```

Run the configured PHP style check:

```bash
composer cs:check
```

If you change migrations, middleware, authorization, API behavior, or security-sensitive code, add or update focused tests. Test migrations against a disposable database before considering them deployable.

## Local asset development

The Webpack development server configuration is defined in `webpack.config.js` and the `serve` script in `package.json`. Review those settings before exposing the development server on a network.

The existing `serve` script uses the project's local HTTPS development setup:

```bash
yarn serve
```

Use the host and certificate configuration expected by your local environment. Do not expose the hot-reload server to the public internet.

## Liquid Glass development notes

Jetavie's visual direction is Liquid Glass: translucent layers, controlled backdrop blur, subtle borders, readable contrast, and responsive behavior.

When changing the interface:

- Prefer shared tokens and reusable components over page-specific overrides.
- Keep text and controls readable on both translucent and solid backgrounds.
- Provide a solid fallback where backdrop filtering is unavailable.
- Respect `prefers-reduced-motion`.
- Keep keyboard focus indicators visible and accessible.
- Test narrow screens and high-density displays.
- Avoid adding artificial delays to loading states.
- Do not introduce a new frontend framework or upgrade React without a compatibility plan and full regression testing.

## Troubleshooting

### Missing asset manifest

If the application reports that the asset manifest is missing, build the assets:

```bash
yarn build
```

### Dependency or lockfile mismatch

Confirm the Node.js and Yarn versions, then reinstall from the committed lockfile:

```bash
yarn install --frozen-lockfile
```

### TypeScript or lint failures

Run the relevant check separately to isolate the failing stage:

```bash
yarn tsc
yarn lint
```

### Frontend changes do not appear

Confirm that the correct development or production build completed successfully, then reload the page and check the browser console for asset-loading errors.

## Before submitting changes

- Run the relevant frontend or backend checks.
- Add regression tests for behavior changes.
- Review the final diff for unrelated edits and generated files.
- Document configuration or migration changes.
- Never include secrets, private keys, tokens, or production data in commits.
