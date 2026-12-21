# Migrating an existing installation

> [!IMPORTANT]
> **Ubuntu 22.04 or newer is required.** Ubuntu releases older than 22.04 (such as 18.04 and 20.04) are not supported. Ubuntu 22.04 is supported until it reaches end of life on May 31, 2027; after that date our support for it ends and Ubuntu 24.04 or newer is required. Check your version with `lsb_release -rs`. If it shows a version below 22.04, upgrade Ubuntu before you start, following [Upgrading your Ubuntu OS](https://docs.sonar.expert/system/upgrading-your-ubuntu-os-customer-portal-upgrades), or contact support@sonar.software for help.

Customer portal installations created before the move to [WUD (What's Up Docker)](https://github.com/getwud/wud) need this one-time migration. They use the standalone `docker-compose` v1 binary and Watchtower, both of which Docker Engine 29 and newer reject: on those servers the portal stops receiving automatic updates, and it can no longer be restarted with `docker-compose`. Servers that have not upgraded Docker yet are affected as soon as they do.

The migration keeps your portal's settings and data.

## Do you need it?

You need it if any of these is true:

* `sudo docker ps -a` lists a `watchtower` container.
* `docker-compose` fails with `client version 1.36 is too old`.
* `docker-compose` fails with `Supported filenames: docker-compose.yml, docker-compose.yaml`.

Installations made with the current `install.sh` already use WUD and need no action.

## Steps

Run these on the portal server, from the `customer_portal` directory:

1. **Install Docker Compose v2.** The installer used to pin the standalone `docker-compose` v1 binary, which speaks an API version that Docker Engine 29 and newer reject. This is what blocks installs and restarts.

   ```
   sudo apt-get update && (sudo apt-get install -y docker-compose-plugin || sudo apt-get install -y docker-compose-v2)
   ```

   `docker-compose-plugin` comes from Docker's own package repository; if Docker was installed from Ubuntu's `docker.io` package, the second command installs Ubuntu's `docker-compose-v2` instead. Use `docker compose` (a space, no hyphen) from here on. You can remove the old binary with `sudo rm -f /usr/local/bin/docker-compose`.

2. **Pull the latest repository changes.**

   ```
   git pull
   ```

   If `git pull` stops because of local changes to `docker-compose.yml` (for example edits made by following `UPGRADE.md`), run `git stash push -- docker-compose.yml` and then `git pull` again. This sets aside only your `docker-compose.yml` changes; a plain `git stash` would also put the default logo and cover image back in place of the ones you uploaded. The new `docker-compose.yml` already uses the `:next` image and keeps the FCC labels directory.

3. **Add `WUD_ADMIN_PASSWORD` to your `.env`.** WUD requires an administrator account and will not start without one. The password is not used to log into the portal; you only need it if you turn on the optional [self-updater dashboard](README.md#viewing-the-self-updater-dashboard-optional). This command generates a random one and adds it to the `.env` file in the `customer_portal` directory:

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

## After migrating

If you previously configured Watchtower update notifications, those settings do not carry over. See https://github.com/getwud/wud for the equivalent WUD configuration, or contact support@sonar.software for help.

The portal also has a new optional security setting, `TRUSTED_PROXIES_ENABLED`, which is off on existing portals. See [UPGRADE.md](UPGRADE.md) to decide whether to turn it on.

The self-updater's web dashboard is off by default. To see what it is doing, follow [Viewing the self-updater dashboard](README.md#viewing-the-self-updater-dashboard-optional).
