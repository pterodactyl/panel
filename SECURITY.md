# Jetavie Security Policy

Security is a core requirement for a game-server management panel. This policy explains how to report a suspected vulnerability affecting Jetavie Panel.

## Supported versions

Jetavie is actively developed and may publish development builds that are not suitable for production.

Security fixes are prioritized for the latest supported stable release line once stable releases are published. Development branches are provided for testing and may change without notice. If you operate a development build, update from the maintained branch regularly and do not assume that an unreleased build receives a security advisory or a guaranteed response time.

The compatible Wings daemon is a separate component with its own security policy and release process. A report involving Wings should also be submitted to the upstream Wings maintainers.

## Reporting a vulnerability

**Please do not report exploitable vulnerabilities in public GitHub issues, discussions, or social channels.**

Use GitHub's private vulnerability reporting feature for this repository, if it is enabled:

1. Open the Jetavie Panel repository on GitHub.
2. Navigate to the **Security** tab.
3. Select **Report a vulnerability** and submit the report privately.

If private vulnerability reporting is unavailable, contact a repository maintainer privately through an established, trusted channel. Do not include sensitive exploit details in a public issue to ask for contact information.

## What to include

A useful report should include:

- A concise description of the suspected vulnerability and its impact.
- The affected Jetavie version, branch, or commit.
- Relevant configuration and deployment context, with secrets removed.
- Reproduction steps in a local or otherwise authorized test environment.
- Logs or screenshots with tokens, credentials, personal data, and host details redacted.
- Any suggested mitigation, if known.

Only test systems you own or have explicit permission to assess. Do not access, modify, or disclose another person's data.

## Response and disclosure

The maintainers will review reports as capacity allows, assess severity and affected versions, and coordinate a fix and disclosure where appropriate. A response timeline cannot be guaranteed for this development project.

Please allow maintainers a reasonable opportunity to investigate and prepare a fix before publishing technical details. Coordinated disclosure helps protect operators and their users.

## Deployment security reminders

These are general operational precautions, not a substitute for a security review:

- Keep the Panel, Wings, operating system, and dependencies updated.
- Use HTTPS and secure administrative accounts with strong authentication.
- Restrict access to database, Redis, Wings, and internal management interfaces.
- Apply least privilege to users, API keys, and service accounts.
- Back up the database and important server data, and test restoration.
- Review logs and security events, but do not treat event logging as automatic threat detection or mitigation.

## Scope clarification

Jetavie Panel is derived from Pterodactyl. Vulnerabilities in upstream dependencies or shared upstream components may affect Jetavie as well. Please identify the affected component clearly so the report can be routed and coordinated appropriately.
