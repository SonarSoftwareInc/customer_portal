# Upgrading

## December 2026: restricting forwarded headers (optional, recommended)

**No action is required. Existing portals keep working exactly as before.**

By default the portal accepts `X-Forwarded-For` and similar headers from whichever address connects to it. On a portal
that customers reach directly (the standard installation), this lets a client choose the IP address that the limits on
failed login, sign-up and password reset attempts are counted against. A new setting, `TRUSTED_PROXIES_ENABLED`, turns
this off. New installations have it on; existing portals have it off until you turn it on.

To turn it on, edit the `.env` file in your `customer_portal` directory:

1. Add this line:
	```
	TRUSTED_PROXIES_ENABLED=true
	```

2. **Only if your portal is reached through a load balancer, reverse proxy, CDN or tunnel** (for example Cloudflare
	Tunnel), also add one line, without quotes, listing the addresses or CIDR ranges your proxy connects from:
	```
	TRUSTED_PROXIES=192.0.2.10,198.51.100.0/24
	```
	If nothing but the proxy can reach the portal, you can use `TRUSTED_PROXIES=*` instead. If requests pass through
	more than one proxy, list the addresses of all of them rather than using `*`.

	If you skip this step on a portal behind a proxy, the portal treats the proxy as the client: every customer then
	shares the same limits on failed sign-up and password reset attempts, so one person's failed attempts can briefly
	lock those pages for everyone.

	With `TRUSTED_PROXIES_ENABLED=true` the portal also stops using `X-Forwarded-Host`, so your proxy must pass the
	original `Host` header through. Most do by default; in nginx this is `proxy_set_header Host $host;`.

3. Recreate the container so it picks up the settings:
	```
	sudo docker-compose up -d
	```

## Framework upgrade

We've applied some framework upgrades to the Sonar Customer Portal in order maintain long term support and security.

If you are setting up a new instance of the customer portal, you will automatically be running the updated version and no further action is required.


If you are running an existing deployment of the customer portal, manual action is required:

**Please ensure you are on a version of Ubuntu newer than 16.**
To upgrade, follow the instructions from our knowledge base:
https://docs.sonar.expert/system/upgrading-your-ubuntu-os-customer-portal-upgrades

1. Stop the customer portal by running
	```
	sudo docker-compose down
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
	sudo docker-compose up -d
	```
4. Verify that your customer portal is functional by visiting it in a browser. If you are able to load and navigate around, it should be good to go!

	a. If it does not work, you can revert by repeating steps 1 through 3, but changing the image tag back to 
	```
	image: sonarsoftware/customerportal:stable
	```
	b. Reach out to support@sonar.software for further assistance.

