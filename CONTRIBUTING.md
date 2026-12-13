# Contributing to Jetavie

Thank you for considering a contribution to Jetavie Panel. Bug fixes, security improvements, tests, accessibility work, and clear documentation are valuable.

Jetavie is derived from Pterodactyl. Contributions must respect the existing architecture, upstream license obligations, and the compatibility expectations of the Panel and Wings.

## Before you start

1. Check the existing issues and pull requests for related work.
2. For a large feature or architectural change, open a discussion or issue before investing in implementation.
3. Keep changes focused. Avoid mixing unrelated refactors, dependency upgrades, and feature work in one pull request.
4. Confirm whether the change affects Panel APIs, database schema, permissions, or Wings compatibility.

## Development setup

Read [BUILDING.md](./BUILDING.md) for the current toolchain and build commands.

Use a disposable development environment and database. Do not test migrations, destructive operations, or authorization changes against a production installation.

## Coding expectations

- Follow the conventions already used in the affected part of the codebase.
- Prefer small, maintainable changes over broad rewrites.
- Validate all untrusted input on the server.
- Enforce authorization on the server; hiding a button in the UI is not access control.
- Keep secrets and environment-specific values out of source control.
- Preserve existing API behavior unless a breaking change is explicitly planned and documented.
- Consider accessibility, responsive layouts, and reduced-motion preferences when changing the interface.
- Do not claim a protection or detection feature is active unless its implementation and integration have been tested.

## Tests and verification

Add or update tests for changed behavior. Depending on the scope, run:

```bash
yarn tsc
yarn lint
yarn test --runInBand
php artisan test
composer cs:check
```

You do not need to run irrelevant checks for documentation-only changes, but state what you did verify. If a command fails, include the failure and distinguish pre-existing failures from regressions introduced by your work.

## Pull request checklist

Before submitting:

- [ ] Explain the problem and the intended behavior.
- [ ] Keep the diff limited to the stated scope.
- [ ] Add tests or explain why tests are not applicable.
- [ ] Update documentation when setup, configuration, permissions, or behavior changes.
- [ ] Check migrations for rollback and upgrade safety.
- [ ] Check authorization and validation for server-side enforcement.
- [ ] Confirm no credentials, tokens, private keys, or user data are included.
- [ ] Include screenshots for meaningful UI changes where practical.
- [ ] List commands run and their results.

## Security-sensitive contributions

Do not open a public issue containing an exploitable vulnerability, credentials, private user data, or a working exploit against a live installation.

Follow [SECURITY.md](./SECURITY.md) for private vulnerability reporting. Security fixes should include regression tests where practical and avoid disclosing exploit details before users have had a reasonable opportunity to update.

## AI-assisted contributions

AI tools may help with exploration, drafting, and testing, but contributors remain responsible for every submitted line.

- Review generated code and documentation for correctness.
- Verify claims against the actual implementation.
- Understand and test the behavior being changed.
- Remove unsupported claims, unnecessary complexity, and generated filler.
- Do not submit code that you cannot explain or maintain.

AI-assisted work is held to the same quality, security, and testing standards as any other contribution.

## Upstream compatibility and attribution

When adapting upstream Pterodactyl code, preserve applicable copyright notices and license terms. Clearly identify Jetavie-specific behavior in code and documentation where that distinction helps future maintenance.

Thank you for helping improve Jetavie.
