# UVH Link Manager

[Documentación completa en español](README.md) · [Security policy](SECURITY.md) · [Production checklist](docs/production-readiness.md)

UVH helps teams publish short links on their own domains, print QR codes and share traffic reports. Each workspace has its own data and permissions. The Laravel API checks access on the server.

For example, a team can print one QR code for a campaign, route visitors by device or language, and share a report without giving the recipient access to the dashboard.

![UVH analytics dashboard with fictional data](UVH-demo.png)

*Local preview with sample data. The figures illustrate the interface and do not measure project adoption.*

<details>
<summary>Explore shared reports on desktop and mobile</summary>

| Edit a report | See what visitors see |
| --- | --- |
| ![Report editor on desktop](docs/release-evidence/2026-10-14-sharing/report-editor-1024.png) | ![Shared report on desktop](docs/release-evidence/2026-10-14-sharing/public-report-1024.png) |

[Mobile report](docs/release-evidence/2026-10-14-sharing/public-report-390.png) · [Dark theme](docs/release-evidence/2026-10-14-sharing/public-report-dark.png)

</details>

## Explore the dashboard locally

With Git and Node.js 24 installed, run the following commands. The preview uses sample data and requires no account, database or API server.

```sh
git clone https://github.com/Meth0ds/uvh-link-manager.git
cd uvh-link-manager/frontend
npm ci
node node_modules/@angular/cli/bin/ng.js serve --configuration design-preview --host 127.0.0.1 --port 4301 --no-open
```

1. Open the [dashboard](http://127.0.0.1:4301/app/dashboard) and switch between owner and viewer to compare permissions.
2. Open [analytics](http://127.0.0.1:4301/app/analytics) and change the reporting period.
3. Inspect sample delivery failures in the [webhook inspector](http://127.0.0.1:4301/app/webhooks/9001).

The [preview](frontend/design-preview/README.md) blocks API writes. Keep it local. To test real redirects, sign-in or background jobs, run the full stack.

## Run the full stack

Start Docker Desktop. In a fresh terminal at the repository root, use a POSIX shell and Node.js 24. On first setup, create the local configuration files below. Skip the copy and key generation steps if your environment is already configured.

```sh
cp -n .env.docker.local.example .env.docker.local
cp -n backend-laravel/.env.example backend-laravel/.env
docker compose -f docker-compose.local.yml --env-file .env.docker.local up -d postgres redis
docker compose -f docker-compose.local.yml --env-file .env.docker.local run --rm php composer install
docker compose -f docker-compose.local.yml --env-file .env.docker.local run --rm php php artisan key:generate
docker compose -f docker-compose.local.yml --env-file .env.docker.local run --rm php php artisan migrate
docker compose -f docker-compose.local.yml --env-file .env.docker.local --profile laravel up -d
cd frontend && npm ci && npm start
```

Wait for both language builds, then open the [English app](http://127.0.0.1:4200/en/) or [Spanish app](http://127.0.0.1:4200/es/). Angular proxies API requests to Laravel on port 8000. The Docker stack also runs PostgreSQL, Redis, queue workers and the scheduler.

UVH is under active development. Review the [production checklist](docs/production-readiness.md) before deploying.

## Contribute

Branch from `main`, keep the change focused and include a regression test. Use [the local verification script](scripts/verify-local.mjs) to identify relevant checks. Use synthetic data in logs, screenshots and fixtures.

For changes to authentication, permissions, encryption, retention, email, webhooks or database locking, explain what must remain true and how to roll back the change. Follow the [security policy](SECURITY.md) for sensitive reports.

## License

Original UVH Link Manager code is licensed under the [GNU Affero General Public License, version 3](LICENSE) (`AGPL-3.0-only`). Copyright © 2026 Meth0ds and contributors.

Commercial use is permitted. If you modify UVH and your version supports remote network interaction, prominently offer everyone interacting with it over the network free access to the corresponding source of that version, as described in section 13.

Third-party components retain their own licenses, including [Laravel](backend-laravel/README.md#license) and [Manrope](frontend/public/fonts/manrope-OFL.txt). Permissions already granted for earlier versions remain in effect.
