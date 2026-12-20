# Apache includes

| File | Vhost | What |
|---|---|---|
| [`api.include.conf`](api.include.conf) | API | docroot access, `/storage` as static files, Reverb websocket proxy |
| [`web.include.conf`](web.include.conf) | web | reverse proxy to Next.js, `www` redirect, `/.well-known` left to Apache |
| [`cloudflare-only.conf`](cloudflare-only.conf) | both | template of the origin lock: only Cloudflare, this server and loopback get an answer |
| [`ea4-mpm-event.json`](ea4-mpm-event.json) | server | EasyApache 4 profile for the event MPM |

Install steps for the first two are in their headers.

## Origin lock (OPS-18.9, OPS-18.18)

`cloudflare-only.conf` is a template. [`../scripts/cloudflare-origin-lock.sh`](../scripts/cloudflare-origin-lock.sh) fills in this server's address and Cloudflare's published ranges, installs it as `zz-cloudflare-only.conf` in the `std` and `ssl` tiers of both vhosts, runs `apachectl configtest`, reloads Apache only when a file changed, smoke-tests both hosts and puts the old files back if anything fails.

- On a fresh box, install the vhost includes first (the steps in the headers of `api.include.conf` and `web.include.conf`, then `ensure_vhost_includes`): the script refuses to run when a vhost's include directory does not exist.
- Install: `bash deploy/scripts/install-ops.sh` (copies the script and the template to `/usr/local/lib/qbazaar-ops`, installs the cron line). The cron runs it daily at 05:40 Qatar time, so a new Cloudflare range reaches the lock within a day. Log: `/var/log/qbazaar/cloudflare-lock.log`.
- Check only: `/usr/local/lib/qbazaar-ops/cloudflare-origin-lock.sh --check` says whether a change is due.
- Verify from outside: `curl -sk -o /dev/null -w '%{http_code}' --resolve <host>:443:<server IP> https://<host>/` is `403` for the API host. The web host answers `404` there: Apache's 403 error page is itself proxied to Next.js. Through Cloudflare both answer `200`.
- Rollback: copy the files from `/var/backups/qbazaar/cloudflare-lock/<timestamp>/` back (names are the directory path with `/` as `_`), or delete `zz-cloudflare-only.conf` in the four directories, then `systemctl reload httpd`.
- `/.well-known/acme-challenge/` and `/.well-known/pki-validation/` stay open (a `Require` inside the same list, so section order cannot undo it) so AutoSSL works however the validation arrives.
- The script refuses a Cloudflare answer that is not `success`, has fewer than 13 IPv4 or 6 IPv6 ranges, holds a malformed or too-wide range, or drops more than 3 ranges against the installed file. The lock also admits every non-loopback address of the box, IPv4 and IPv6. After the reload it retries the smoke test for about 10 s and treats only 403 or no answer as a failure.
- Only Apache is locked. Ports 22, 80, 443, 2083 and 2087 stay open in the firewall: cPanel needs them, and `nftables` is not used for this.
- `RemoteIPTrustedProxy` (real visitor addresses) is WHM's `includes/cloudflare.conf`, which cPanel refreshes itself; Laravel's list is `qbazaar-api/config/trustedproxy.php`. Behind this Apache setup Laravel already sees the visitor in `REMOTE_ADDR`.
