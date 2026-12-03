# Guard firewall (OPS-18.9)

`qbazaar-guard.nft` adds one nftables table, `inet qbazaar_guard`, with one input chain at priority -10: loopback is accepted, TCP 3306 (MariaDB) and 3000 (Next.js) are dropped from everywhere else. Apache reaches Next.js on `127.0.0.1:3000`, and the app reaches MariaDB locally, so nothing legitimate is affected. Deploys use SSH (22), which this table does not touch.

## Why a separate table

cPanel's firewall owns `table inet filter` and rewrites it on its own reloads, and its input chain accepts 3306. A private table with an earlier priority is not touched by those reloads and drops the ports before cPanel's accept rule is reached.

## Why `nftables.service` must NOT be enabled

Its default configuration starts with `flush ruleset`, which would delete cPanel's rules and ours at boot or on a restart. Our own unit, `qbazaar-guard-firewall.service`, loads only this file and, on stop, deletes only `inet qbazaar_guard`. Never `systemctl restart nftables` on this box; never run `nft flush ruleset`.

## Install (root)

```bash
install -d /etc/nftables
install -m 600 ~qbazaar/qbazaar/deploy/firewall/qbazaar-guard.nft /etc/nftables/qbazaar-guard.nft
nft -c -f /etc/nftables/qbazaar-guard.nft          # syntax check, changes nothing
install -m 644 ~qbazaar/qbazaar/deploy/systemd/qbazaar-guard-firewall.service /etc/systemd/system/
systemctl daemon-reload && systemctl enable --now qbazaar-guard-firewall
```

**Check:** `nft list table inet qbazaar_guard` shows the chain. From a machine outside the box, ports 3306 and 3000 time out while 22 and 443 answer. On the box, `mysql -e 'select 1'` and `curl -sI http://127.0.0.1:3000` still work.

## Rollback

```bash
# ExecStop deletes the qbazaar_guard table; deleting it by hand first would
# make the stop fail and leave the unit marked failed.
systemctl disable --now qbazaar-guard-firewall
```
