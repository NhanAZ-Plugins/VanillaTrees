"""Run isolated Suite-managed BDS shards and stop them after completion."""
import argparse
import json
import os
import re
import subprocess
import time
from pathlib import Path


def main():
    p = argparse.ArgumentParser()
    p.add_argument("root", type=Path)
    p.add_argument("--shards", type=int, default=4)
    args = p.parse_args()
    processes, streams, buffers, finished = [], [], [], set()
    failed = False
    try:
        for i in range(args.shards):
            root = args.root / f"shard-{i}"
            log = root / "instances/oaktest/logs/server.log"
            if log.exists():
                stream = log.open("rb")
                stream.seek(0, 2)
            else:
                stream = None
            streams.append((log, stream))
            buffers.append(b"")
            proc = subprocess.Popen([str(args.root / "oakverify.exe"), "serve", str(root)],
                stdin=subprocess.PIPE, stdout=subprocess.PIPE, stderr=subprocess.STDOUT,
                creationflags=subprocess.CREATE_NO_WINDOW if os.name == "nt" else 0)
            processes.append(proc)
        last_status = time.monotonic()
        last_activity = [time.monotonic()] * args.shards
        while len(finished) < args.shards:
            if (args.root / "STOP").exists():
                print("Stop requested; closing BDS shards", flush=True)
                return
            for i, proc in enumerate(processes):
                if i in finished:
                    continue
                log, stream = streams[i]
                if stream is None and log.exists():
                    stream = log.open("rb")
                    streams[i] = log, stream
                data = stream.read() if stream else b""
                if data:
                    last_activity[i] = time.monotonic()
                    buffers[i] += data
                    lines = buffers[i].split(b"\n")
                    buffers[i] = lines.pop()
                    for raw in lines:
                        line = raw.decode("utf-8", errors="replace")
                        if "NATIVESAT PROGRESS " in line:
                            payload = json.loads(line.split("NATIVESAT PROGRESS ", 1)[1])
                            (args.root / f"progress-{i}.json").write_text(json.dumps(payload), encoding="utf-8")
                        if "NATIVESAT DONE " in line or "NATIVESAT ERROR " in line:
                            failed |= "NATIVESAT ERROR " in line
                            proc.stdin.write(b"\n")
                            proc.stdin.flush()
                            proc.wait(timeout=90)
                            finished.add(i)
                            print(f"Shard {i} stopped", flush=True)
                            break
                if i not in finished and (proc.poll() is not None or time.monotonic()-last_activity[i] > 600):
                    raise RuntimeError(f"Shard {i} exited or stopped producing progress")
            if time.monotonic() - last_status >= 60:
                summary = []
                for i in range(args.shards):
                    f = args.root / f"progress-{i}.json"
                    if f.exists():
                        jobs = json.loads(f.read_text(encoding="utf-8"))["jobs"]
                        summary.append({"shard": i, "samples": sum(j["n"] for j in jobs),
                            "saturated": sum(j["status"] in ("saturated", "wood_saturated", "canopy_saturated", "wood_rules_saturated") for j in jobs),
                            "localOnly": sum(j["status"] == "local_saturated_full_unresolved" for j in jobs),
                            "woodAndLocal": sum(j["status"] == "wood_local_saturated_full_unresolved" for j in jobs),
                            "blocked": sum(j["status"] == "blocked" for j in jobs),
                            "limited": sum(j["status"] == "sample_limit" for j in jobs)})
                print(json.dumps(summary), flush=True)
                last_status = time.monotonic()
            time.sleep(1)
        if failed:
            raise SystemExit(1)
    finally:
        for proc in processes:
            if proc.poll() is None:
                try:
                    proc.stdin.write(b"\n")
                    proc.stdin.flush()
                    proc.wait(timeout=60)
                except (OSError, subprocess.TimeoutExpired):
                    proc.kill()
        for _, stream in streams:
            if stream:
                stream.close()


if __name__ == "__main__":
    main()
