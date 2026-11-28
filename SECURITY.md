# Security policy

This policy covers the open-source, self-hosted edition in this repository.
The security maintenance targets are the current
[release](https://github.com/lukashanes/foxdesk/releases/latest) and `main`.
Check the release notes for a fix to the affected version.

## Report a vulnerability privately

Use [GitHub private vulnerability reporting](https://github.com/lukashanes/foxdesk/security/advisories/new).
Keep suspected vulnerabilities out of public issues and discussions while the
report is being investigated.

Include the affected version, installation method, PHP and database versions,
the role or access needed, the affected behavior, and the potential impact.
Describe the circumstances using a local installation and fictional records
where possible. Redact passwords, tokens, mailbox contents, customer data,
and private hostnames from reports and attachments.

Use the private advisory thread for follow-ups and to coordinate disclosure.
For FoxDesk Cloud, use the [FoxDesk contact page](https://foxdesk.net/contact/).

## Secure a self-hosted installation

- Serve FoxDesk over HTTPS. For Docker, keep the backend reachable only by
  your proxy or through loopback. See the [HTTPS setup](docs/DOCKER.md#https-and-reverse-proxies).
- Protect `config.php`, `.env`, database exports, uploads, and backups from
  direct web access. Keep off-host backups and verify recovery.
- Set access by role, enable two-factor authentication where appropriate, and
  grant API keys only the scopes they need.
- Apply FoxDesk releases and maintain the PHP, web server, database, and OS
  packages or images separately. See [installation](INSTALL.md) and
  [configuration](docs/CONFIGURATION.md).
