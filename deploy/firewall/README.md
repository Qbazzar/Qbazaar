# Guard firewall (OPS-18.9, SRV-03)

`qbazaar-guard.nft` adds one nftables table, `inet qbazaar_guard`, with one input chain at priority -10: loopback is accepted, and the ports below are dropped from everywhere else. Deploys use SSH (22), which this table does not touch.

## Ports

| Dropped | Service | Why |
|---|---|---|
| TCP 3306 | MariaDB | The app reaches it locally; cPanel's firewall accepts it from outside. |
| TCP 3000 | Next.js | Apache proxies to `127.0.0.1:3000`; nothing outside needs it. |
| TCP 110, 143 | Cleartext POP3 / IMAP (dovecot) | Passwords travel in the clear. Mail clients use 993/995; cPanel webmail talks to dovecot over loopback, which is accepted first. |
| TCP + UDP 111 | rpcbind | No NFS on the box, so nothing uses it; it is also disabled (see Install). |

Left open on purpose: 22 (SSH, deploys), 80/443 (the site), 993/995 (IMAPS/POP3S), 25/465/587 (SMTP), and the cPanel/WHM ports 2082/2083/2086/2087, which the owner uses for the hosting panel, and the cPanel webmail ports 2095 (cleartext) and 2096 (TLS). Webmail on 2095 is plain HTTP; closing it needs the owner's approval like the mail ports above.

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

On a fresh box, also turn rpcbind off. First make sure nothing needs it: no NFS mounts (`findmnt -t nfs,nfs4` is empty), no exports, and `nfs-server` is not active.

```bash
systemctl disable --now rpcbind.service rpcbind.socket
ss -lntu | grep -c ':111 '                          # 0
```

**Check:** `nft list table inet qbazaar_guard` shows the chain. From a machine outside the box, ports 3306, 3000, 110, 143 and 111 time out while 22, 443, 993, 995 and 2083 answer. On the box, `mysql -e 'select 1'` and `curl -sI http://127.0.0.1:3000` still work, and IMAP on `127.0.0.1:143` still greets with `* OK`, so webmail keeps working.

## Rollback

```bash
# ExecStop deletes the qbazaar_guard table; deleting it by hand first would
# make the stop fail and leave the unit marked failed.
systemctl disable --now qbazaar-guard-firewall
# Only if something turns out to need rpcbind:
systemctl enable --now rpcbind.socket rpcbind.service
```
