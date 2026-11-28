# FoxDesk self-hosted screenshots

These screenshots show self-hosted FoxDesk 0.3.153 on a local PHP and MariaDB
installation. The example workspace contains fictional client companies,
agents, tickets, comments, and work logs. Desktop captures are 1440 px wide
and the phone capture is 390 px wide.

| Screen | Light | Dark |
| --- | --- | --- |
| Overview | [Light](dashboard-light.png) | [Dark](dashboard-dark.png) |
| Ticket queue | [Light](tickets-light.png) | [Dark](tickets-dark.png) |
| Ticket detail | [Light](ticket-detail-light.png) | [Dark](ticket-detail-dark.png) |
| Time reports | [Light](reports-light.png) | [Dark](reports-dark.png) |
| Client directory | [Light](clients-light.png) | [Dark](clients-dark.png) |

[Ticket detail on a 390 px phone viewport](ticket-detail-mobile-light.png)

## Regenerate the gallery

The repository's [capture script](../../scripts/local/capture-self-hosted-screenshots.js)
uses Docker and Playwright to install FoxDesk locally, seed example data, and
capture these screens. From the repository root, with Docker running, use:

```bash
npm ci
npm run e2e:install
npm run local:screenshots
```

Use fictional workspaces with reserved `.example` or `.test` email domains
for captures.
