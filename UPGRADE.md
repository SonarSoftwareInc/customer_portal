# Upgrading

## December 2026: new optional security setting for client IP detection

**This update adds an optional security setting, `TRUSTED_PROXIES_ENABLED`. It is off on existing portals, which keep
working as before. We recommend turning it on if customers connect to your portal server directly.**

The update also makes two security improvements that apply automatically: sign-up and password reset links now use
long random tokens, and the limits on failed attempts on those links now work.

If your portal still runs Watchtower (`sudo docker ps -a` lists a `watchtower` container), follow
[MIGRATION.md](MIGRATION.md) first. The commands below use Docker Compose v2 (`docker compose`), which the migration
installs.

### What the setting does

The portal limits failed login, sign-up and password reset attempts per client IP address. By default it accepts
`X-Forwarded-For` and similar headers from whichever address connects to it. On a portal that customers reach directly
(the standard installation), this lets a client choose the IP address those limits are counted against, and so avoid
them. With `TRUSTED_PROXIES_ENABLED=true` the portal ignores these headers unless they come from a proxy you list.

New installations have the setting on. Existing portals have it off until you turn it on.

### Customers connect to the portal directly (standard installation)

Turn the setting on. Edit the `.env` file in your `customer_portal` directory and add this line:

```
TRUSTED_PROXIES_ENABLED=true
```

Then recreate the container so it picks up the setting:

```
sudo docker compose up -d
```

### The portal is behind a load balancer, reverse proxy, CDN or tunnel

The best protection here is on your network: make sure the portal server only accepts connections from your proxy, so
nobody can go around it. If that is the case you can leave the setting off; the portal already sees each customer's
real address.

If the portal server can also be reached directly, either close that off or turn the setting on and list your proxy:

1. Add these lines to `.env`, without quotes, using the addresses or CIDR ranges your proxy connects from:
	```
	TRUSTED_PROXIES_ENABLED=true
	TRUSTED_PROXIES=192.0.2.10,198.51.100.0/24
	```
	If requests pass through more than one proxy, list the addresses of all of them. `TRUSTED_PROXIES=*` trusts
	whichever address connects, so only use it when nothing but the proxy can reach the portal.

2. Recreate the container:
	```
	sudo docker compose up -d
	```

Do not turn the setting on behind a proxy without setting `TRUSTED_PROXIES`. The portal would treat the proxy as the
client, so all customers would share the same limits on failed attempts and one person's failures could briefly lock
sign-up and password reset for everyone.

With the setting on, the portal also stops using `X-Forwarded-Host`, so your proxy must pass the original `Host` header
through. Most do by default; in nginx this is `proxy_set_header Host $host;`.

## Framework upgrade

We've applied some framework upgrades to the Sonar Customer Portal in order maintain long term support and security.

If you are setting up a new instance of the customer portal, you will automatically be running the updated version and no further action is required.


If you are running an existing deployment of the customer portal, manual action is required:

**If your installation still runs Watchtower (it predates the move to WUD), follow [MIGRATION.md](MIGRATION.md) instead. The current `docker-compose.yml` already includes steps 2 and 3 below.**

**Ubuntu 22.04 or newer is required; older Ubuntu releases are not supported.**
Ubuntu 22.04 is supported until it reaches end of life on May 31, 2027; after that date our support for it ends and Ubuntu 24.04 or newer is required.

To upgrade Ubuntu, follow the instructions from our knowledge base:
https://docs.sonar.expert/system/upgrading-your-ubuntu-os-customer-portal-upgrades

1. Stop the customer portal by running
	```
	sudo docker compose down
	```

2. Update the docker-compose.yml file so that
	the image tag points to
	```
	image: sonarsoftware/customerportal:next
	```

3. Update the docker-compose.yml file so that the FCC labels directory is persisted.  In the `volumes` section under the `app` service, add the following line under the existing volumes listed.
	```
	- ./public/assets/fcclabels:/var/www/html/public/assets/fcclabels
	```

4. Start the customer portal
	```
	sudo docker compose up -d
	```
4. Verify that your customer portal is functional by visiting it in a browser. If you are able to load and navigate around, it should be good to go!

	a. If it does not work, do not change the image tag back to `sonarsoftware/customerportal:stable`. That image is no longer updated, and switching back to it renames a database table that this version needs, which breaks password resets.

	b. Reach out to support@sonar.software for further assistance.

