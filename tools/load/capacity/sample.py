#!/usr/bin/env python3
"""CPU and memory sampler for a capacity run (issue #191).

Writes one JSON line every INTERVAL seconds: CPU use of the server cores and
of the load generator's cores (percent of one core, so 200 means two cores
full) and the CPU time per process name (php-fpm8.4, mariadbd, redis-server,
meilisearch, apache2, php for Reverb and Horizon, ...), for the whole machine.

    sample.py OUT.jsonl SERVER_CPUS LOAD_CPUS [INTERVAL]    (CPU lists like 0,1)
"""
import json
import os
import signal
import sys
import time

TICKS = os.sysconf("SC_CLK_TCK")
running = True


def stop(*_):
    global running
    running = False


def cpu_list(text):
    return [int(part) for part in text.split(",")]


def cores():
    """cpu index -> (busy, total) jiffies."""
    result = {}
    with open("/proc/stat") as stat:
        for line in stat:
            name, *fields = line.split()
            if name.startswith("cpu") and name != "cpu":
                values = list(map(int, fields))
                idle = values[3] + values[4]
                result[int(name[3:])] = (sum(values) - idle, sum(values))
    return result


def processes():
    """process name -> total CPU jiffies of every process with that name."""
    result = {}
    for pid in filter(str.isdigit, os.listdir("/proc")):
        try:
            with open(f"/proc/{pid}/stat") as stat:
                raw = stat.read()
        except OSError:
            continue
        name = raw[raw.index("(") + 1 : raw.rindex(")")]
        fields = raw[raw.rindex(")") + 2 :].split()
        result[name] = result.get(name, 0) + int(fields[11]) + int(fields[12])
    return result


def group(before, after, members):
    busy = sum(after[c][0] - before[c][0] for c in members)
    total = sum(after[c][1] - before[c][1] for c in members) / len(members)
    return round(100 * len(members) * busy / (total * len(members)), 1) if total else 0.0


def memory_used_mb():
    info = {}
    with open("/proc/meminfo") as meminfo:
        for line in meminfo:
            key, value = line.split(":")
            info[key] = int(value.split()[0])
    return (info["MemTotal"] - info["MemAvailable"]) // 1024


def main():
    out, server, load = sys.argv[1], cpu_list(sys.argv[2]), cpu_list(sys.argv[3])
    interval = float(sys.argv[4]) if len(sys.argv) > 4 else 5.0
    signal.signal(signal.SIGTERM, stop)
    signal.signal(signal.SIGINT, stop)
    before, procs_before, then = cores(), processes(), time.time()
    with open(out, "w") as sink:
        while running:
            time.sleep(interval)
            after, procs_after, now = cores(), processes(), time.time()
            elapsed = now - then
            per_process = {
                name: round(100 * (ticks - procs_before.get(name, ticks)) / TICKS / elapsed, 1)
                for name, ticks in procs_after.items()
            }
            row = {
                "t": round(now, 1),
                "server": group(before, after, server),
                "load": group(before, after, load),
                "mem_used_mb": memory_used_mb(),
                "procs": {name: pct for name, pct in per_process.items() if pct >= 1.0},
            }
            sink.write(json.dumps(row) + "\n")
            sink.flush()
            before, procs_before, then = after, procs_after, now


main()
