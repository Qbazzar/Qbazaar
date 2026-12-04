#!/usr/bin/env python3
"""A stand-in for the Cloudflare API endpoints cf-rules.sh calls, for the CI
tests only: no credentials, no network, Python's standard library only.

    python3 mock-api.py PORT

It answers on 127.0.0.1 with Cloudflare's envelope ({success, errors,
messages, result}) and keeps the zone in memory: the three rule phases (a
phase that was never written answers 404, as a missing entrypoint does) and
the two tiered cache settings. GET /__state returns that state for the tests.

Environment:
  MOCK_STATE       seed file: {"phases": {PHASE: [rules]}, "settings": {NAME: "on"|"off"}};
                   seed rules are stored as given, so they may carry fields only
                   the server sets (categories and the like), which a PUT refuses
  MOCK_TOKEN       the only API token accepted (default test-token)
  MOCK_ZONE        the only zone id accepted (default test-zone)
  MOCK_FAIL_PUT    a phase whose first PUT is rejected with 400
  MOCK_DRIFT_PUT   a phase whose first PUT stores a different expression
  MOCK_FORBID_PUT  a phase whose every PUT answers 403 (the token lacks that permission)
  MOCK_429_ONCE    "1": the first API call answers 429 with Retry-After: 1
"""

import itertools
import json
import os
import sys
from http.server import BaseHTTPRequestHandler, HTTPServer

PHASES = ("http_request_firewall_custom", "http_ratelimit", "http_request_cache_settings")
SETTINGS = {
    "argo/tiered_caching": "tiered_caching",
    "cache/tiered_cache_smart_topology_enable": "tiered_cache_smart_topology_enable",
}
# What a rule in a PUT body may hold (the Rulesets API's rule object). The
# fields the API adds on its own (id, version, last_updated, categories) are
# read-only; the mock refuses every field outside this list, so a body that
# cf-rules.sh builds from a GET answer must leave them all out.
WRITABLE_RULE_FIELDS = (
    "action",
    "action_parameters",
    "description",
    "enabled",
    "exposed_credential_check",
    "expression",
    "logging",
    "ratelimit",
    "ref",
)
STAMP = "2026-12-04T00:00:00.000000Z"


class Zone:
    def __init__(self, seed):
        self.phases = {}
        self.settings = {"tiered_caching": "off", "tiered_cache_smart_topology_enable": "off"}
        self.settings.update(seed.get("settings", {}))
        self.ids = itertools.count(1)
        self.puts = {}
        self.calls = 0
        self.rate_limited = False
        for phase, rules in seed.get("phases", {}).items():
            self.store(phase, rules)

    def store(self, phase, rules):
        stored = []
        for rule in rules:
            rule = dict(rule)
            rule_id = "rule%04d" % next(self.ids)
            rule.setdefault("enabled", True)
            rule.setdefault("ref", rule_id)
            rule.update(id=rule_id, version="1", last_updated=STAMP)
            if "ratelimit" in rule:
                # The API fills in defaults the request did not send.
                rule["ratelimit"] = dict(rule["ratelimit"], requests_to_origin=False)
            stored.append(rule)
        previous = self.phases.get(phase)
        self.phases[phase] = {
            "id": "ruleset-" + phase,
            "name": "default",
            "kind": "zone",
            "phase": phase,
            "version": str(int(previous["version"]) + 1 if previous else 1),
            "last_updated": STAMP,
            "rules": stored,
        }


class Handler(BaseHTTPRequestHandler):
    def log_message(self, fmt, *args):
        sys.stderr.write("mock-api: " + (fmt % args) + "\n")

    def send_json(self, status, body, headers=None):
        data = json.dumps(body).encode()
        self.send_response(status)
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(data)))
        for name, value in (headers or {}).items():
            self.send_header(name, value)
        self.end_headers()
        self.wfile.write(data)

    def fail(self, status, code, message, headers=None):
        body = {"success": False, "errors": [{"code": code, "message": message}], "messages": [], "result": None}
        self.send_json(status, body, headers)

    def ok(self, result):
        self.send_json(200, {"success": True, "errors": [], "messages": [], "result": result})

    def read_body(self):
        length = int(self.headers.get("Content-Length") or 0)
        if not length:
            return None
        try:
            return json.loads(self.rfile.read(length))
        except ValueError:
            return None

    def do_GET(self):
        self.route("GET")

    def do_PUT(self):
        self.route("PUT")

    def do_PATCH(self):
        self.route("PATCH")

    def route(self, method):
        zone = self.server.zone
        if self.path == "/__state":
            return self.send_json(200, {"phases": zone.phases, "settings": zone.settings, "calls": zone.calls})
        zone.calls += 1
        if os.environ.get("MOCK_429_ONCE") == "1" and not zone.rate_limited:
            zone.rate_limited = True
            return self.fail(429, 971, "Please wait and consider throttling your request speed", {"Retry-After": "1"})
        if self.headers.get("Authorization") != "Bearer " + self.server.token:
            return self.fail(403, 10000, "Authentication error")
        prefix = "/client/v4/zones/" + self.server.zone_id + "/"
        if not self.path.startswith(prefix):
            # Cloudflare echoes the path, zone id included: the script must hide it.
            return self.fail(400, 7003, "Could not route to %s, perhaps your object identifier is invalid?" % self.path)
        rest = self.path[len(prefix):]
        body = self.read_body() if method in ("PUT", "PATCH") else None
        if rest.startswith("rulesets/phases/") and rest.endswith("/entrypoint"):
            return self.entrypoint(method, rest[len("rulesets/phases/"):-len("/entrypoint")], body)
        if rest in SETTINGS:
            return self.setting(method, SETTINGS[rest], body)
        return self.fail(404, 7000, "No route for that URI")

    def entrypoint(self, method, phase, body):
        zone = self.server.zone
        if phase not in PHASES:
            return self.fail(400, 20217, "unknown phase " + phase)
        if method == "GET":
            if phase not in zone.phases:
                return self.fail(404, 10003, "could not find entrypoint ruleset in the %s phase" % phase)
            return self.ok(zone.phases[phase])
        if method != "PUT":
            return self.fail(405, 10405, "method not allowed")
        if os.environ.get("MOCK_FORBID_PUT") == phase:
            return self.fail(403, 10000, "Authentication error")
        if not isinstance(body, dict) or not isinstance(body.get("rules"), list):
            return self.fail(400, 20021, "the body needs a rules array")
        for rule in body["rules"]:
            if not isinstance(rule, dict) or not rule.get("expression") or not rule.get("action"):
                return self.fail(400, 20021, "every rule needs an expression and an action")
            unknown = [key for key in rule if key not in WRITABLE_RULE_FIELDS]
            if unknown:
                return self.fail(400, 20021, "unexpected rule field(s): " + ", ".join(sorted(unknown)))
        attempt = zone.puts.get(phase, 0) + 1
        zone.puts[phase] = attempt
        rules = body["rules"]
        if attempt == 1 and os.environ.get("MOCK_FAIL_PUT") == phase:
            return self.fail(400, 20021, "filter parsing error: the expression was rejected")
        if attempt == 1 and os.environ.get("MOCK_DRIFT_PUT") == phase and rules:
            rules = [dict(rules[0], expression=rules[0]["expression"] + " or false")] + rules[1:]
        zone.store(phase, rules)
        return self.ok(zone.phases[phase])

    def setting(self, method, name, body):
        zone = self.server.zone
        if method == "PATCH":
            if body not in ({"value": "on"}, {"value": "off"}):
                return self.fail(400, 1007, "value must be on or off")
            smart = name == "tiered_cache_smart_topology_enable"
            if smart and body["value"] == "on" and zone.settings["tiered_caching"] != "on":
                return self.fail(400, 1015, "turn on Tiered Cache first")
            zone.settings[name] = body["value"]
        elif method != "GET":
            return self.fail(405, 10405, "method not allowed")
        return self.ok({"id": name, "value": zone.settings[name], "editable": True, "modified_on": STAMP})


def main():
    seed = {}
    if os.environ.get("MOCK_STATE"):
        with open(os.environ["MOCK_STATE"], encoding="utf-8") as handle:
            seed = json.load(handle)
    server = HTTPServer(("127.0.0.1", int(sys.argv[1])), Handler)
    server.zone = Zone(seed)
    server.token = os.environ.get("MOCK_TOKEN", "test-token")
    server.zone_id = os.environ.get("MOCK_ZONE", "test-zone")
    server.serve_forever()


if __name__ == "__main__":
    main()
