#!/usr/bin/env python3
"""Turns the files of a capacity run into the markdown report (issue #191).

    report.py OUT_DIR --commit SHA [--run-url URL] [--prod-vcpu 2] [--prod-ram-mb 7935]

Reads the per-scenario files that run-scenario.sh and capacity.js wrote
(<scenario>-breakpoint.json, -cpu.jsonl, -server-before/after.txt, -queues.txt,
-slow.log) plus runner.txt, stack.txt, data.txt and timings.txt, and writes
OUT_DIR/report.md.
"""
import argparse
import json
import re
from collections import defaultdict
from pathlib import Path

SCENARIOS = [
    ("feed", "Home feed"),
    ("search", "Search"),
    ("chat", "Chat"),
    ("upload", "Upload"),
]
COUNTERS = [
    "mariadb.Slow_queries",
    "mariadb.Created_tmp_disk_tables",
    "mariadb.Select_full_join",
    "mariadb.Innodb_row_lock_waits",
    "mariadb.Innodb_buffer_pool_reads",
    "mariadb.Threads_created",
    "redis_cache.evicted_keys",
    "redis_cache.keyspace_hits",
    "redis_cache.keyspace_misses",
    "fpm.max_children_reached",
    "fpm.slow_requests",
    "apache.errors",
]


def read_keyvalues(path):
    values = {}
    if path.exists():
        for line in path.read_text().splitlines():
            if "=" in line:
                key, _, value = line.partition("=")
                values[key.strip()] = value.strip()
    return values


def read_jsonl(path):
    return [json.loads(line) for line in path.read_text().splitlines() if line.strip()] if path.exists() else []


def cell(value, suffix=""):
    return "-" if value is None else f"{value}{suffix}"


def step_window(samples, start_ms, step, seconds):
    low = start_ms / 1000 + step * seconds
    return [row for row in samples if low <= row["t"] < low + seconds]


def window_cpu(samples, report, step):
    rows = step_window(samples, report["startedAtMs"], step, report["stepSeconds"])
    if not rows:
        return None, None, "-"
    server = sum(r["server"] for r in rows) / len(rows) / 2
    load = sum(r["load"] for r in rows) / len(rows) / 2
    totals = defaultdict(float)
    for row in rows:
        for name, pct in row["procs"].items():
            totals[name] += pct / len(rows)
    top = ", ".join(f"{n} {p:.0f}" for n, p in sorted(totals.items(), key=lambda kv: -kv[1])[:3])
    return round(server), round(load), top


def scenario_table(report, samples):
    names = [c["label"] for c in report["steps"][0]["cells"]]
    head = ["step", report["levelUnit"]] + [f"{n} p95/p99 ms" for n in names] + ["req/s", "failed", "server CPU %", "load gen CPU %", "busiest (cores)", "verdict"]
    lines = ["| " + " | ".join(head) + " |", "|" + "---|" * len(head)]
    for entry in report["steps"]:
        if not any(c["requests"] for c in entry["cells"]) and not entry["broken"]:
            continue
        server, load, top = window_cpu(samples, report, entry["step"])
        timings = [f"{cell(c['p95'])} / {cell(c['p99'])}" for c in entry["cells"]]
        rps = sum(c["perSecond"] or 0 for c in entry["cells"] if c["requests"] is not None)
        failed = max((c["failureRate"] or 0 for c in entry["cells"]), default=0)
        verdict = "BREAKS: " + "; ".join(entry["breaches"]) if entry["broken"] else "ok"
        row = [entry["step"], entry["level"]] + timings + [round(rps, 1), f"{failed * 100:.1f}%", cell(server), cell(load), top, verdict]
        lines.append("| " + " | ".join(map(str, row)) + " |")
    return "\n".join(lines)


def summary_row(label, report):
    if report is None:
        return f"| {label} | not run | | | |"
    unit = report["levelUnit"]
    steady = report["steadyLevel"]
    if report["breakingStep"] is None:
        verdict = f"not reached (top step {report['steps'][-1]['level']} {unit} held)" if not report["abortedEarly"] else "run stopped early"
        broke = verdict
    else:
        first = report["steps"][report["breakingStep"]]
        broke = f"{report['breakingLevel']} {unit}: {'; '.join(first['breaches'])}"
    if report["breakingStep"] == 0:
        return f"| {label} | none | | | | {broke} |"
    reached = [e for e in report["steps"] if any(c["requests"] for c in e["cells"])]
    good = report["steps"][report["breakingStep"] - 1] if report["breakingStep"] else (reached[-1] if reached else report["steps"][0])
    p95s = ", ".join(f"{c['label']} {cell(c['p95'])} ms" for c in good["cells"])
    p99s = ", ".join(f"{c['label']} {cell(c['p99'])} ms" for c in good["cells"])
    rps = sum(c["perSecond"] or 0 for c in good["cells"] if c["requests"] is not None)
    return f"| {label} | {cell(steady)} {unit} | {p95s} | {p99s} | {rps:.0f} | {broke} |"


def counter_diff(scenario, out):
    before = read_keyvalues(out / f"{scenario}-server-before.txt")
    after = read_keyvalues(out / f"{scenario}-server-after.txt")
    rows = []
    for name in COUNTERS:
        if name in before and name in after:
            try:
                rows.append(f"| {name} | {int(after[name]) - int(before[name])} |")
            except ValueError:
                pass
    queues = read_keyvalues(out / f"{scenario}-queues.txt")
    rows += [f"| {name} (left after the run) | {value} |" for name, value in queues.items() if value != "0"]
    return "| counter | change during the run |\n|---|---|\n" + "\n".join(rows) if rows else "No counters."


def normalise(sql):
    sql = re.sub(r"'(?:[^'\\]|\\.)*'", "?", sql)
    sql = re.sub(r"\b\d+(\.\d+)?\b", "?", sql)
    sql = re.sub(r"\(\s*\?(\s*,\s*\?)+\s*\)", "(?)", sql)
    return re.sub(r"\s+", " ", sql).strip()


def slow_queries(path, limit=6):
    if not path.exists():
        return []
    totals = defaultdict(lambda: [0, 0.0, 0.0, 0])
    block, timing = [], None
    for line in path.read_text(errors="replace").splitlines() + ["# Time:"]:
        if line.startswith("# Time:") or line.startswith("# User@Host"):
            statement = " ".join(l for l in block if not l.startswith(("SET timestamp", "use ")))
            if timing and statement:
                entry = totals[normalise(statement)[:220]]
                entry[0] += 1
                entry[1] += timing[0]
                entry[2] = max(entry[2], timing[0])
                entry[3] += timing[1]
            block, timing = [], None
        elif line.startswith("# Query_time:"):
            match = re.search(r"Query_time: ([\d.]+).*?Rows_examined: (\d+)", line)
            if match:
                timing = (float(match.group(1)), int(match.group(2)))
        elif not line.startswith("#"):
            block.append(line.strip())
    ranked = sorted(totals.items(), key=lambda kv: -kv[1][1])[:limit]
    return [f"| | {c} | {t:.1f} | {m:.2f} | {r // c} | `{q.replace('|', '/')}` |" for q, (c, t, m, r) in ranked]


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("out")
    parser.add_argument("--commit", default="")
    parser.add_argument("--run-url", default="")
    parser.add_argument("--prod-vcpu", default="2")
    parser.add_argument("--prod-ram-mb", default="7935")
    args = parser.parse_args()
    out = Path(args.out)

    reports = {}
    for name, _ in SCENARIOS:
        path = out / f"{name}-breakpoint.json"
        reports[name] = json.loads(path.read_text()) if path.exists() else None
    data = read_keyvalues(out / "data.txt")
    timings = read_keyvalues_spaces(out / "timings.txt")

    md = ["# Capacity baseline: k6 on an ephemeral production-like stack (issue #191)", ""]
    md += [f"Commit under test: `{args.commit}`" + (f" - [run]({args.run_url})" if args.run_url else ""), ""]
    md += ["## How to read these numbers", "",
           "This is a **relative baseline**, not production's capacity. Nothing was run against production or through Cloudflare. "
           "The stack was built on a GitHub-hosted runner from the repository's own deploy files (PHP 8.4 with production's OPcache and PHP-FPM pool, "
           "Apache event MPM, MariaDB 10.11 with `zz-qbazaar.cnf`, the two Redis roles, Meilisearch 1.12.8 with `limits.toml`, Reverb, Horizon). "
           "The server side was pinned to 2 of the runner's 4 cores (the production box has 2 vCPU) and k6 to the other 2, so the generator does not steal server CPU. "
           "What differs: no TLS and no Cloudflare in front, the runner's CPU model and disk are not the production VPS's, and the runner has more RAM, so the page cache is bigger than production's.", "",
           "| | Production box | This runner |", "|---|---|---|",
           f"| vCPU | {args.prod_vcpu} | {read_keyvalues(out / 'runner.txt').get('nproc', '?')} (server pinned to 2, k6 to 2) |",
           f"| RAM | {args.prod_ram_mb} MB | {read_keyvalues(out / 'runner.txt').get('mem_total_mb', '?')} MB |", ""]
    md += ["## Data", "", "| | |", "|---|---|"] + [f"| {k} | {v} |" for k, v in data.items()] + [""]
    if timings:
        md += ["Setup time in seconds: " + ", ".join(f"{k} {v}" for k, v in timings.items()), ""]

    md += ["## Result", "", "p95 and p99 are those of the last step that held every target; the breaking point is the first step "
           "with a p95 above its target or more than 1% failed requests.", "",
           "| Scenario | Last good level | p95 | p99 | req/s | Breaking point |", "|---|---|---|---|---|---|"]
    md += [summary_row(label, reports[name]) for name, label in SCENARIOS] + [""]

    for name, label in SCENARIOS:
        report = reports[name]
        md += [f"## {label}", ""]
        if report is None:
            md += ["Not run (no result file).", ""]
            continue
        samples = read_jsonl(out / f"{name}-cpu.jsonl")
        for note in report.get("relaxed", []):
            md += [f"**{note['label']}: the target of {note['target']} ms is already missed at the lightest step (p95 {note['lightLoadP95']} ms).** "
                   f"The breaking point below judges it against twice that light-load p95 instead; the miss itself is a finding.", ""]
        md += [f"Steps of {report['stepSeconds']} s. Server CPU is percent of the 2 pinned cores; busiest lists the processes using the most CPU (in cores' percent, 100 = one core).", "",
               scenario_table(report, samples), "", counter_diff(name, out), ""]
        slow = slow_queries(out / f"{name}-slow.log")
        if slow:
            md += ["Slowest statements during the run (over 0.5 s, MariaDB slow log):", "",
                   "| | count | total s | max s | avg rows examined | statement |", "|---|---|---|---|---|---|"] + slow + [""]

    (out / "report.md").write_text("\n".join(md) + "\n")


def read_keyvalues_spaces(path):
    values = {}
    if path.exists():
        for line in path.read_text().splitlines():
            key, _, value = line.rpartition(" ")
            if key:
                values[key] = value
    return values


main()
