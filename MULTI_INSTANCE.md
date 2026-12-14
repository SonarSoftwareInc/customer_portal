# Running several portal instances on one host

This fork runs one Sonar Customer Portal per clone of the repo. Several clones can share a host:
each gets its own private IP (with its own public IP and DNS name), container names, image tag,
certificate, settings database and branding.

```
/opt/sonar/customer_portalNB/   clone for instance "nb"  -> container sonar-portal-nb, BIND_IP 10.0.1.11
/opt/sonar/customer_portalPZ/   clone for instance "pz"  -> container sonar-portal-pz, BIND_IP 10.0.1.12
```

Per clone (not in git): `.env` (settings and secrets, mode 600), `data/certbot/` (certificates),
`branding/` (logo.png, cover.png, fcclabels/), and the Docker volume `portal-<instance>_storage`.

## Requirements

- Ubuntu 22.04 LTS or newer; `install.sh` installs Docker Engine and the Compose plugin if missing.
- A private IP on the host for each instance, mapped in Azure to a public IP.
- An A record for the portal's domain pointing at that public IP (and no AAAA record).
- Inbound TCP 80 and 443 to that private IP allowed in the network security group.
- A dedicated Sonar API user. The password cannot contain `^`, `\` or `'`.

## Add an instance

```bash
sudo git clone https://github.com/Declaration-Networks/customer_portal.git /opt/sonar/customer_portalXX
cd /opt/sonar/customer_portalXX
sudo ./install.sh
```

`install.sh` asks for the instance id, bind IP, domain, Sonar URL and API credentials. It checks the IP,
ports and DNS, builds the image from this clone, gets a Let's Encrypt certificate, starts the portal,
switches renewal to webroot and prints the settings key for `https://<domain>/settings`.
Use `STAGING=1` for a test certificate while practising.

## Update an instance

1. Bring the fork up to date (on GitHub: **Sync fork**, or merge your own changes).
2. On the server: `cd /opt/sonar/customer_portalXX && sudo ./update.sh`

Instances update independently, so update one, check it, then the next.

## Back up and restore

`sudo ./backup.sh` writes `/opt/sonar/backups/<instance>/<instance>-<timestamp>.tgz` and keeps 14 days.
Schedule it for every instance in `/etc/cron.d/sonar-portal-backups`.

To restore an instance from a backup:

```bash
cd /opt/sonar/customer_portalXX
sudo docker compose down
mkdir /tmp/restore && sudo tar xzf /opt/sonar/backups/xx/<file>.tgz -C /tmp/restore
sudo cp /tmp/restore/env .env && sudo chmod 600 .env
sudo tar xzf /tmp/restore/files.tgz            # data/certbot/conf and branding
sudo docker compose up --no-start
sudo docker run --rm -v portal-xx_storage:/s -v /tmp/restore:/in:ro redis:7.4-alpine \
     sh -c 'rm -rf /s/* && tar xzf /in/storage.tgz -C /s'
sudo docker compose up -d
sudo rm -rf /tmp/restore
```

## Remove an instance

```bash
cd /opt/sonar/customer_portalXX
sudo ./backup.sh                 # last copy
sudo docker compose down -v      # containers, network and settings volume
sudo docker image rm dn-customerportal:xx
cd / && sudo rm -rf /opt/sonar/customer_portalXX
```

Then remove its IP from netplan and Azure, its NSG entry and its DNS record.

## Useful commands

```bash
docker ps --format 'table {{.Names}}\t{{.Ports}}\t{{.Status}}'
cd /opt/sonar/customer_portalXX && sudo docker compose logs -f --tail=100 app
cd /opt/sonar/customer_portalXX && sudo docker compose run --rm --entrypoint certbot certbot renew --dry-run
docker exec sonar-portal-xx sh -c "cd /var/www/html && setuser www-data php artisan sonar:test:smtp you@example.com"
```
