[![Customer Portal](https://i.imgur.com/AMoOuyg.png)](https://github.com/SonarSoftwareInc/customer_portal)

# Sonar Customer Portal

This is a prebuilt and self-hosted customer portal for [Sonar](https://sonar.software).

## Quick start

These instructions will get you set up and running with SSL through [LetsEncrypt](https://letsencrypt.org) as well as automatic updates provided by [WUD (What's Up Docker)](https://github.com/getwud/wud).

**_If you are a current Sonar customer, and you need assistance with any part of this process, please don't hesitate to reach out to support@sonar.software for help. We are more than happy to help you get your portal setup!_**

> **Already running the customer portal?** Installations that still use Watchtower for updates need a one-time migration to keep updating, and to keep working on Docker Engine 29 and newer. If `sudo docker ps -a` lists a `watchtower` container, or `docker-compose` fails with `client version 1.36 is too old`, follow the steps in [MIGRATION.md](MIGRATION.md).

You'll need a machine running Ubuntu 22.04 or newer (x64). **Ubuntu releases older than 22.04 are not supported.** Ubuntu 22.04 is supported until it reaches end of life on May 31, 2027; after that date our support for it ends and Ubuntu 24.04 or newer is required. The installation script currently assumes a Debian-based distro. We recommend a minimum of 2 vCPUs, at least 2GB of RAM, and at least 25 GB of storage.

It will need a public facing IP address and a valid domain name pointing to it (e.g. portal.myisp.com). If your own reverse proxy, load balancer or CDN will handle HTTPS for the portal instead, read [HTTPS handled by your proxy](#https-handled-by-your-proxy) before you install.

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

### HTTPS handled by your proxy

The installer gets the portal's certificate from Let's Encrypt, which has to reach the portal server on port 80 at your portal domain. If your proxy passes port 80 through to the portal server, the standard installation works. If the domain points at a proxy that handles HTTPS itself, Let's Encrypt cannot reach the portal server and the installation stops at the certificate step. Trying again does not help, and repeated attempts can run into Let's Encrypt's rate limits. Install with `--skip-certbot` instead:

```
sudo ./install.sh --skip-certbot | tee customerportal-install.log
```

The installer then gives the portal a self-signed certificate, valid for 10 years, instead of requesting one from Let's Encrypt. It does not ask for an email address, and on a new installation it asks for your proxy's addresses for `TRUSTED_PROXIES`.

Set up your proxy to:

* Connect to the portal server over HTTPS on port 443. Do not send requests to port 80: the portal redirects them to HTTPS, so they would loop.
* Pass the original `Host` header through, and set `X-Forwarded-For` to the customer's address.
* Wait at least 240 seconds for an answer. A payment can take that long, and if your proxy gives up first, the customer sees an error for a payment that may have gone through. nginx waits 60 seconds unless `proxy_read_timeout` is set. If your provider does not let you raise the limit, set it as high as it allows.

Then make sure nothing but your proxy can reach the portal server on ports 80 and 443, with a firewall or your hosting provider's network rules. Otherwise customers can go around the proxy, and if `TRUSTED_PROXIES` is `*`, they can choose the address the portal sees for them. See [UPGRADE.md](UPGRADE.md).

The self-signed certificate encrypts the connection between your proxy and the portal, but your proxy cannot use it to check that it reached your portal server. Unless the two share a private network, have your proxy verify the portal's certificate: replace `fullchain.pem` and `privkey.pem` in `data/certbot/conf/live/<your portal domain>/` with a certificate your proxy trusts, such as a Cloudflare Origin CA certificate, then run `sudo docker compose restart app`. Running the installer again keeps these files.

In Cloudflare, for example, set the SSL/TLS encryption mode to **Full (strict)** with an Origin CA certificate, or **Full** to accept the self-signed one; **Flexible** connects on port 80 and loops. nginx accepts any certificate from the server it passes requests to unless `proxy_ssl_verify` is on:

```
location / {
    proxy_pass https://203.0.113.10;
    proxy_set_header Host $host;
    proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
    proxy_set_header X-Forwarded-Proto $scheme;
    proxy_read_timeout 240s;

    # To verify the portal's certificate, with the CA that issued it:
    # proxy_ssl_verify on;
    # proxy_ssl_trusted_certificate /etc/nginx/portal-ca.pem;
    # proxy_ssl_name portal.example.com;
}
```

The installer saves the choice as `SKIP_CERTBOT=true` in `.env`, so running it again keeps it without the option. To switch to Let's Encrypt, make sure it can reach the portal server on port 80, set `SKIP_CERTBOT=false` in `.env`, and run the installer again. This replaces the certificate in `data/certbot/conf/live/<your portal domain>/`, so keep a copy of one you put there yourself. If Let's Encrypt still cannot reach the server, the installer stops with the portal down; running it again with `--skip-certbot` brings the portal back with a new self-signed certificate.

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

If the installation stops while requesting the Let's Encrypt certificate, check that your portal domain points at this server and that port 80 is open to the internet, and fix the cause before you try again: repeated failures can run into Let's Encrypt's rate limits. If your own proxy handles HTTPS for the portal, see [HTTPS handled by your proxy](#https-handled-by-your-proxy).

If you get the following error during setup:

```
[/var/www/html/storage]:rw': invalid mount config for type "volume": invalid mount path: '[/var/www/html/storage]' mount path must be absolute
```

Try removing the created storage volume by executing `sudo docker volume rm customer_portal_storage` and rerunning the installation script.

Each run of the installation script requests a new Let's Encrypt certificate for your domain, and Let's Encrypt issues at most 5 certificates for the same domain in a week. If certbot stops the installation with a "too many certificates already issued" error, wait until the time given in the error and run the script again.

If the script stops after `### Switching certificate renewal to the webroot method...`, your certificate was issued but is not yet set to renew through the portal. Run the `certbot reconfigure` command the script prints instead of running the whole script again, which would request another certificate.

## Customizing the portal

This portal is built using [Laravel](https://laravel.com/). You are welcome to fork and modify this repository for your own needs! Do not attempt to customize the files inside the existing Docker container, as they will be automatically overwritten during upgrade. If you need help customizing this portal beyond what is currently available, we recommend [Solutions4Ebiz](https://www.solutions4ebiz.com/) & [SBRConsulting](https://www.sbrconsulting-llc.com/) as experienced third party developers.

## Running the tests

There are two suites. Both run in GitHub Actions on every pull request that is ready for review and on every push to `master` (see `.github/workflows/tests.yml`), and neither needs a Sonar instance or any credentials.

**PHP tests** use [Pest](https://pestphp.com) and live in `tests/`. They need PHP 8.3 or newer with the `pdo_sqlite` extension, and Node 20 or newer:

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
