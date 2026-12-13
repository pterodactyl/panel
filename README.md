<p align="center">
  <img src=".github/assets/logo-light.svg" alt="Jetavie" height="76">
</p>

<h1 align="center">Jetavie Panel</h1>

<p align="center">
  <strong>Game Server Management, Refined.</strong><br>
  A security-conscious, self-hosted control panel for managing game servers.
</p>

<p align="center">
  <a href="https://github.com/Jetavie404/panel/actions"><img src="https://img.shields.io/github/actions/workflow/status/Jetavie404/panel/ci.yaml?branch=jetavie-panel%2Fcustom-development&label=CI&style=for-the-badge" alt="CI status"></a>
  <a href="./LICENSE.md"><img src="https://img.shields.io/badge/license-MIT-blue?style=for-the-badge" alt="MIT License"></a>
  <a href="https://github.com/Jetavie404/panel"><img src="https://img.shields.io/github/stars/Jetavie404/panel?style=for-the-badge" alt="GitHub stars"></a>
  <a href="https://github.com/Jetavie404/panel/commits/jetavie-panel/custom-development"><img src="https://img.shields.io/github/last-commit/Jetavie404/panel/jetavie-panel/custom-development?style=for-the-badge" alt="Last commit"></a>
</p>

---

## About Jetavie

**Jetavie Panel** is an actively developed fork of the Pterodactyl Panel. It builds on Pterodactyl's established server-management foundation while introducing its own interface direction, administrative tooling, and security-focused improvements.

The project aims to make game-server operations easier to understand and manage without sacrificing the reliability and isolation model that makes Pterodactyl useful.

> Jetavie is under active development. Features, interfaces, and configuration may change between development builds. Do not assume that an experimental feature is production-ready.

## Project direction

- **Liquid Glass interface** — a cohesive, modern visual language with translucent surfaces, restrained blur, clear hierarchy, and responsive layouts.
- **Security-first administration** — review and strengthen access control, authentication, API boundaries, and security event handling.
- **Protection Center** — a central place to inspect available security events and protection configuration. Detection and mitigation capabilities are only considered active when their required integrations are implemented and verified.
- **Operational clarity** — make server status, resource usage, console access, files, backups, and administration easier to work with.
- **Upstream compatibility** — preserve the proven Pterodactyl architecture where possible and keep changes maintainable.

## Current technology

| Layer | Technology |
| --- | --- |
| Backend | PHP 8.2+ and Laravel 12 |
| Frontend | React 16, TypeScript, Tailwind CSS |
| Asset pipeline | Webpack 5 |
| Database | MySQL / MariaDB through Laravel |
| Cache and queues | Laravel-supported Redis / database drivers |
| Game server runtime | Pterodactyl Wings |
| Realtime console | WebSocket-based console integration |

Exact requirements can change as the project evolves. Check the dependency manifests and installation documentation before deploying.

## Feature overview

| Area | Current direction |
| --- | --- |
| Server management | Built on the existing Pterodactyl server lifecycle |
| User and administrator access | Existing authentication with Jetavie access-control extensions |
| Protection Center | Security event and settings foundation; integrations require further validation |
| Liquid Glass | Progressive visual redesign; coverage is being expanded |
| Wings integration | Uses the compatible Wings daemon; this repository is the Panel |
| API | Existing Panel API with project-specific changes |

This table describes project scope, not a certification that every feature is complete. See the code and release notes for the actual state of each capability.

## Screenshots and previews

Visual previews will be added here as the Liquid Glass redesign reaches stable milestones.

## Requirements

The exact production requirements depend on the selected deployment and supported Wings version. At a minimum, a deployment should use:

- A supported 64-bit Linux distribution.
- PHP 8.2 or newer with the extensions required by the Panel.
- Composer.
- MySQL or MariaDB.
- Redis where required by the selected queue/cache configuration.
- A web server and a correctly configured HTTPS endpoint.
- Node.js 22 or newer and Yarn Classic for frontend development/builds.
- A compatible Pterodactyl Wings installation on each game-server node.

Do not expose the Panel, database, Redis, or Wings API directly to untrusted networks. Follow the deployment and firewall guidance in the official Pterodactyl documentation when configuring the underlying infrastructure.

## Getting started

Jetavie is based on Pterodactyl and retains much of its installation model. For a production installation, use the upstream installation guide as the baseline and review Jetavie's changes before applying them:

- [Panel installation documentation](https://pterodactyl.io/panel/1.0/getting_started.html)
- [Wings installation documentation](https://pterodactyl.io/wings/1.0/installing.html)
- [Jetavie build instructions](./BUILDING.md)

Because this branch is under active development, a clean installation and an upgrade from an existing Pterodactyl instance should both be tested in a disposable environment before production use. Never run unreviewed migrations against a production database.

## Development

See [BUILDING.md](./BUILDING.md) for frontend dependencies, asset compilation, and local development commands.

Before opening a contribution, read [CONTRIBUTING.md](./CONTRIBUTING.md). For security-sensitive findings, follow [SECURITY.md](./SECURITY.md).

## Project structure

A few important directories:

- `app/` — Laravel application, controllers, middleware, services, and models.
- `database/` — migrations, factories, and seeders.
- `resources/` — Blade views, frontend source, styles, and translations.
- `routes/` — web and API route definitions.
- `public/` — public entry point and compiled assets.
- `tests/` — automated backend and frontend tests.

## Relationship with Pterodactyl

Jetavie is a derivative project and is not the official Pterodactyl project. The Panel continues to rely on upstream Pterodactyl concepts and, unless explicitly replaced in a future release, the compatible Wings daemon.

- Upstream project: [Pterodactyl Panel](https://github.com/pterodactyl/panel)
- Upstream documentation: [Pterodactyl Documentation](https://pterodactyl.io)
- Runtime daemon: [Pterodactyl Wings](https://github.com/pterodactyl/wings)

Please retain applicable upstream copyright notices and license terms when redistributing this software.

## Contributing

Bug reports, fixes, documentation improvements, and carefully scoped features are welcome. Please read [CONTRIBUTING.md](./CONTRIBUTING.md) before submitting changes.

## Security

Please do not publish exploitable vulnerability details in public issues. Read [SECURITY.md](./SECURITY.md) for responsible disclosure guidance.

## License

Jetavie Panel is distributed under the MIT License. See [LICENSE.md](./LICENSE.md) and preserve all applicable third-party notices.

---

<p align="center">
  Built for people who run game servers.
</p>
