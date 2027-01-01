"""Find independent random words for each node in a geometric witness.

This does not find an MT19937 seed or prove that the words occur consecutively.
"""
import argparse
import functools
import json
import struct
from pathlib import Path

from fancy_feasibility import f


def radius_for(height, layer):
    half = f(.5 * height)
    adj = f(half - layer)
    if adj == 0:
        dist = half
    elif half <= abs(adj):
        dist = 0.0
    else:
        dist = f((f(f(half * half) - f(adj * adj))) ** .5)
    return f(dist * .5)


def interval(n):
    if n > 0:
        return n - .5, n + .5
    if n < 0:
        return n - 1.5, n - .5
    return -1.5, .5


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--witness", required=True)
    parser.add_argument("--sine-table", required=True)
    parser.add_argument("--out", required=True)
    args = parser.parse_args()
    table = struct.unpack("<65536f", Path(args.sine_table).read_bytes())
    scale = 4294967296

    @functools.lru_cache(maxsize=None)
    def directions(count):
        result = []
        for i in range(count):
            word = int((i + .5) * scale / count)
            b = f(word / scale)
            angle = f(f(f(b + b) * f(3.1415927)) * f(10430.378))
            sx = table[int(angle) & 65535]
            sz = table[int(f(angle + 16384.0)) & 65535]
            result.append((word, sx, sz))
        return result

    @functools.lru_cache(maxsize=None)
    def find(height, layer, x, z):
        radius = radius_for(height, layer)
        low, high = f(f(.328) * radius), f(f(1 + f(.328)) * radius)
        for count in (256, 2048, 16384, 65536):
            for b_word, sx, sz in directions(count):
                lo, hi = low, high
                for direction, coordinate in ((sx, x), (sz, z)):
                    left, right = interval(coordinate)
                    if abs(direction) < 1e-12:
                        if not left <= 0 <= right:
                            hi = -1
                            break
                    else:
                        a, b = sorted((left / direction, right / direction))
                        lo, hi = max(lo, a), min(hi, b)
                if lo > hi:
                    continue
                for reach in ((lo + hi) / 2, lo + (hi - lo) * .1, lo + (hi - lo) * .9):
                    if radius == 0:
                        continue
                    a_word = min(scale - 1, max(0, round((reach / radius - f(.328)) * scale)))
                    a = f(a_word / scale)
                    actual_reach = f(f(a + f(.328)) * radius)
                    actual_x = int(f(f(sx * actual_reach) + .5))
                    actual_z = int(f(f(actual_reach * sz) + .5))
                    if (actual_x, actual_z) == (x, z):
                        return {"a": a_word, "b": b_word}
        return None

    rows = json.loads(Path(args.witness).read_text(encoding="utf-8"))["bds"]
    results = []
    for row in rows:
        words = [find(row["height"], n["layer"], n["x"], n["z"]) for n in row["nodes"]]
        results.append({"index": row["index"], "words": words, "verified": all(w is not None for w in words)})
    Path(args.out).write_text(json.dumps(results, indent=2), encoding="utf-8")


if __name__ == "__main__":
    main()
