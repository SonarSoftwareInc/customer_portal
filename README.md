[![Customer Portal](https://i.imgur.com/AMoOuyg.png)](https://github.com/SonarSoftwareInc/customer_portal)

# Sonar Customer Portal

This is a prebuilt and self-hosted customer portal for [Sonar](https://sonar.software).

## Quick start

These instructions will get you set up and running with SSL through [LetsEncrypt](https://letsencrypt.org) as well as automatic updates provided by [WUD (What's Up Docker)](https://github.com/getwud/wud).

**_If you are a current Sonar customer, and you need assistance with any part of this process, please don't hesitate to reach out to support@sonar.software for help. We are more than happy to help you get your portal setup!_**

> **Already running the customer portal?** Installations that still use Watchtower for updates need a one-time migration to keep updating, and to keep working on Docker Engine 29 and newer. If `sudo docker ps -a` lists a `watchtower` container, or `docker-compose` fails with `client version 1.36 is too old`, follow the steps in [MIGRATION.md](MIGRATION.md).

You'll need a machine running Ubuntu 22.04 or newer (x64). **Ubuntu releases older than 22.04 are not supported.** Ubuntu 22.04 is supported until it reaches end of life on May 31, 2027; after that date our support for it ends and Ubuntu 24.04 or newer is required. The installation script currently assumes a Debian-based distro. We recommend a minimum of 2 vCPUs, at least 2GB of RAM, and at least 25 GB of storage.

It will need a public facing IP address and a valid domain name pointing to it (e.g. portal.myisp.com).

## Getting started

SSH into your VM.

Install required packages:
`sudo apt-get -y update && sudo apt-get -y upgrade && sudo apt-get -y install git unzip`

Clone the repository:
`git clone https://github.com/SonarSoftwareInc/customer_portal.git`

Now change directory into the repository that we've just cloned:
`cd customer_portal`

Run the install script:
`sudo ./install.sh | tee customerportal-install.log`

Follow the instructions as prompted by the installation script.
You can view the installation log by running
`cat customerportal-install.log`

### Define a Role

#### SonarV1 Role Instructions ####
1. Go to System > Roles
1. Create a new role called Customer Portal
1. Assign the following permissions:
   * Accounts: Read, Create, Update, Delete
   * Financial: Read
   * Ticketing: Read, Create, Update, Delete
   * Ticket Super User: Enabled

#### SonarV2 Role Instructions ####

The Sonar version 2 instructions have been moved to the [Sonar Knowledge Base](https://docs.sonar.expert/baseline-config/customer-portal-configuration-checklist#api_user_permissions).

### Define a Username

The API username and API password you are prompted for are credentials for your Sonar instance. You should create a dedicated user to utilize for the customer portal - **do not use your admin username/password!** Create the user as instructed above and assign to this "Customer Portal" role.

**Please be aware that at this time, you cannot use a `^`, `\` or `'` character in the API password. This is a known issue that may be addressed in the future.**

## Post-Installation Setup

After the setup process is complete, your instance should be up and running. You can navigate to the settings URL (which is `/settings` on the domain you setup, e.g. `https://portal.myisp.com/settings`) and use the settings key that should have been generated for you with the installation script.

## Running behind a proxy

The standard installation expects customers to connect to the portal server directly. If you put a load balancer, reverse proxy, CDN or tunnel in front of a portal that has `TRUSTED_PROXIES_ENABLED=true` in its `.env` file (new installations do), also set `TRUSTED_PROXIES` there so the portal can see each customer's real IP address. See [UPGRADE.md](UPGRADE.md) for details.

## Common tasks

Starting the customer portal:
`sudo docker compose start`

Stopping the customer portal:
`sudo docker compose stop`

Viewing the logs:
`sudo docker compose logs`

## Commands you can use after setup

From the `customer_portal` directory, you can execute `sudo docker compose exec app /bin/bash` to access the docker container that the portal is running in. After doing this, you can execute the commands below.

* `php artisan sonar:settingskey` will generate a new key for the `/settings` page if you forget the one you had.
* `php artisan sonar:test:smtp {email}` will test your email configuration. Replace `{email}` with your email address, and the portal will attempt to send you a test email.
* `php artisan sonar:test:paypal` will test your PayPal configuration, if it is enabled.

## Upgrading

Upgrades for the customer portal are done automatically and require no interaction on your part! The customer portal will automatically check for updates every 5 minutes and update itself. The updater keeps itself up to date in the same way. For further customization such as configuring notifications, please see https://github.com/getwud/wud

### Viewing the self-updater dashboard (optional)

WUD has a web dashboard that shows the running portal version, any pending update, and what the updater last did. It is turned off by default. To turn it on, run this from the `customer_portal` directory:

```
sudo tee docker-compose.override.yml > /dev/null <<'EOF'
services:
  selfupdater:
    environment:
      - WUD_SERVER_ENABLED=true
    ports:
      - "127.0.0.1:3000:3000"
EOF
sudo docker compose up -d selfupdater
```

Docker Compose reads `docker-compose.override.yml` automatically alongside `docker-compose.yml`, and `git pull` leaves it alone.

The dashboard then listens only on the server itself. To open it from your own computer, start an SSH tunnel (use the account you normally SSH in with):

```
ssh -L 3000:localhost:3000 your-user@portal.myisp.com
```

and browse to http://localhost:3000. Log in with the username and password this prints on the server:

```
sudo docker compose exec selfupdater printenv WUD_AUTH_ADMIN_USER WUD_AUTH_ADMIN_PASSWORD
```

The dashboard is served over plain HTTP and can control the containers on the server, so keep it bound to `127.0.0.1` where you can. If you publish it on the network instead (`"3000:3000"`), restrict port 3000 to trusted addresses with your hosting provider's firewall: ports published by Docker bypass `ufw` rules.

To turn the dashboard off again, run `sudo rm docker-compose.override.yml && sudo docker compose up -d selfupdater`.

### Migrating an existing installation

Installations created before the move to WUD need a one-time migration to keep updating, and to keep working on Docker Engine 29 and newer. Follow the steps in [MIGRATION.md](MIGRATION.md).

## Troubleshooting

If you get the following error during setup:

```
[/var/www/html/storage]:rw': invalid mount config for type "volume": invalid mount path: '[/var/www/html/storage]' mount path must be absolute
```

Try removing the created storage volume by executing `sudo docker volume rm customer_portal_storage` and rerunning the installation script.

## Customizing the portal

This portal is built using [Laravel](https://laravel.com/). You are welcome to fork and modify this repository for your own needs! Do not attempt to customize the files inside the existing Docker container, as they will be automatically overwritten during upgrade. If you need help customizing this portal beyond what is currently available, we recommend [Solutions4Ebiz](https://www.solutions4ebiz.com/) & [SBRConsulting](https://www.sbrconsulting-llc.com/) as experienced third party developers.

## Running the tests

There are two suites. Both run in GitHub Actions on every pull request that is ready for review and on every push to `master` (see `.github/workflows/tests.yml`), and neither needs a Sonar instance or any credentials.

**PHP tests** use [Pest](https://pestphp.com) and live in `tests/`. They need PHP 8.2 or newer with the `pdo_sqlite` extension, and Node 20 or newer:

```bash
composer install
vendor/bin/pest
```

Tests in `tests/Unit` are plain PHP with no framework. Tests in `tests/Feature` boot Laravel and get a freshly migrated in-memory database and a fake Sonar API (`e2e/stub/`, which is why Node is needed) that serves made-up data. A test changes what Sonar returns with `sonar()->respondWith(...)` or `sonar()->failWith(...)`; see `tests/Feature/SonarApiFakeTest.php` for examples. `vendor/bin/pest --coverage` reports line coverage and needs the `pcov` or `xdebug` extension.

If your PHP is missing an extension, `tests/docker/pest.sh` runs Pest in a Docker container instead and takes the same arguments.

**End-to-end tests** use [Playwright](https://playwright.dev) and live in `e2e/`. Playwright starts the portal on PHP's built-in web server and points it at a fake Sonar API (`e2e/stub/`) that serves made-up data, then drives a real browser against it. They need Node 20 or newer, and PHP with the `pdo_sqlite` and `bcmath` extensions:

```bash
composer install
cd e2e
npm ci
npx playwright install chromium
npm test
```

If your PHP is missing an extension, `E2E_PHP_DOCKER=1 npm test` runs the portal's PHP in a Docker container instead. `npm run test:ui` opens Playwright's interactive runner, and `npm run report` shows the report of the last run. When a page calls a Sonar API endpoint the fake API does not know yet, add the endpoint to `e2e/stub/server.mjs` and its data to `e2e/stub/fixtures.mjs`.

A few things worth knowing about the end-to-end suite:

- The registration tests need working DNS, because the portal checks that an email address's domain can receive mail. Without it they are skipped, not failed.
- Emails are written to `e2e/.runtime/portal.log` instead of being sent; the tests read one-time links from there.
- The settings page is unlocked with the key the start script writes to `e2e/.runtime/settings-key`.
- `e2e/support/known-problems.ts` lists the browser errors the smoke tests tolerate, each with a skipped test describing the fix. Remove the entry when the problem is fixed.
