[![Customer Portal](https://i.imgur.com/AMoOuyg.png)](https://github.com/SonarSoftwareInc/customer_portal)

# Sonar Customer Portal

This is a prebuilt and self-hosted customer portal for [Sonar](https://sonar.software).

## Quick start

These instructions will get you set up and running with SSL through [LetsEncrypt](https://letsencrypt.org) as well as automatic updates provided by [WUD (What's Up Docker)](https://github.com/getwud/wud).

**_If you are a current Sonar customer, and you need assistance with any part of this process, please don't hesitate to reach out to support@sonar.software for help. We are more than happy to help you get your portal setup!_**

> **Already running the customer portal?** Installations that still use Watchtower for updates need a one-time migration to keep updating, and to keep working on Docker Engine 29 and newer. If `sudo docker ps -a` lists a `watchtower` container, or `docker-compose` fails with `client version 1.36 is too old`, follow [Migrating an existing installation](#migrating-an-existing-installation).

You'll need a machine running Ubuntu 18 or 22 x64. **Please note that the customer portal will not work Ubuntu 19, as Docker is currently unsupported.** The installation script currently assumes a Debian-based distro. We recommend a minimum of 2 vCPUs, at least 2GB of RAM, and at least 25 GB of storage.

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

Installations created before the move to WUD need a one-time manual migration. Symptoms that you need this: `docker-compose` fails with `client version 1.36 is too old` or with `Supported filenames: docker-compose.yml, docker-compose.yaml`.

From the `customer_portal` directory:

1. **Install Docker Compose v2.** The installer used to pin the standalone `docker-compose` v1 binary, which speaks an API version that Docker Engine 29 and newer reject. This is what blocks installs and restarts.

   ```
   sudo apt-get update && (sudo apt-get install -y docker-compose-plugin || sudo apt-get install -y docker-compose-v2)
   ```

   `docker-compose-plugin` comes from Docker's own package repository; if Docker was installed from Ubuntu's `docker.io` package, the second command installs Ubuntu's `docker-compose-v2` instead. Use `docker compose` (a space, no hyphen) from here on. You can remove the old binary with `sudo rm -f /usr/local/bin/docker-compose`.

2. **Pull the latest repository changes.**

   ```
   git pull
   ```

   If `git pull` stops because of local changes to `docker-compose.yml` (for example edits made by following `UPGRADE.md`), run `git stash` and then `git pull` again. The new `docker-compose.yml` already uses the `:next` image and keeps the FCC labels directory.

3. **Add `WUD_ADMIN_PASSWORD` to your `.env`.** WUD requires an administrator account and will not start without one. The password is not used to log into the portal; you only need it if you turn on the optional [self-updater dashboard](#viewing-the-self-updater-dashboard-optional). This command generates a random one and adds it to the `.env` file in the `customer_portal` directory:

   ```
   printf '\nWUD_ADMIN_PASSWORD=%s\n' "$(head -c24 /dev/urandom | base64 | tr -d '/+=')" | sudo tee -a .env > /dev/null
   ```

   Alternatively, open `.env` in a text editor and add a line of the form `WUD_ADMIN_PASSWORD=` followed by any long random value, using only letters and numbers. Run the command or add the line only once; you can check with `sudo grep WUD_ADMIN_PASSWORD .env`.

4. **Check `.env` for `$` characters.** Docker Compose v2 reads `.env` differently from the old v1 binary: in a value without quotes, `$NAME` is replaced by another variable and everything after ` #` is dropped. If a value (most often `API_PASSWORD`) contains `$` or ` #`, wrap it in single quotes, for example `API_PASSWORD='pa$word'`.

5. **Restart the stack.** `--remove-orphans` deletes the old `watchtower` container, which would otherwise keep running alongside the new self-updater.

   ```
   sudo docker compose up -d --remove-orphans
   ```

6. **Check the result.** `sudo docker compose ps` should list `selfupdater` and no `watchtower` container. Within a few minutes the self-updater brings the portal up to the latest version; `sudo docker compose logs selfupdater` shows what it did.

If you previously configured Watchtower update notifications, those settings do not carry over. See https://github.com/getwud/wud for the equivalent WUD configuration, or contact support@sonar.software for help.

## Troubleshooting

If you get the following error during setup:

```
[/var/www/html/storage]:rw': invalid mount config for type "volume": invalid mount path: '[/var/www/html/storage]' mount path must be absolute
```

Try removing the created storage volume by executing `sudo docker volume rm customer_portal_storage` and rerunning the installation script.

## Customizing the portal

This portal is built using [Laravel](https://laravel.com/). You are welcome to fork and modify this repository for your own needs! Do not attempt to customize the files inside the existing Docker container, as they will be automatically overwritten during upgrade. If you need help customizing this portal beyond what is currently available, we recommend [Solutions4Ebiz](https://www.solutions4ebiz.com/) & [SBRConsulting](https://www.sbrconsulting-llc.com/) as experienced third party developers.
