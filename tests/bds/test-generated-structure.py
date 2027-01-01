"""Check frozen poplar envelope and jungle vine route rules in the PHP generator."""
from collections import Counter, defaultdict
import json
from pathlib import Path
import runpy
import subprocess

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]
check = runpy.run_path(str(HERE / "probe-poplar-wood.py"))["check"]


def main():
    stats = defaultdict(Counter)
    command = ["php", "tests/sample-tree-shapes.php", "poplar", "1", "4096", "--sequential"]
    with subprocess.Popen(command, cwd=ROOT, stdout=subprocess.PIPE, text=True, encoding="utf-8") as proc:
        for line in proc.stdout:
            check(json.loads(line)["shape"], stats)
        if proc.wait():
            raise RuntimeError("Poplar generator failed")
    if stats["totals"]["analyzed"] != 4096 or stats["unsupported"]:
        raise AssertionError(f"Unsupported poplar shapes: {dict(stats['unsupported'])}")
    result = subprocess.run(["php", "tests/bds/probe-vine-paths.php", "4096"], cwd=ROOT,
                            check=True, capture_output=True, text=True, encoding="utf-8")
    jungle = json.loads(result.stdout)["results"]["jungle"]
    if (jungle["ordinary"]["trees_with_vines"] or jungle["feature"]["unknown_masks"] or
            jungle["ambiguous"]["trees"] or jungle["neither"]["trees"] or
            jungle["ordinary"]["trees"] + jungle["feature"]["trees"] != 4096):
        raise AssertionError(f"Unexpected jungle vine routes: {jungle}")
    print("Poplar wood and envelope: 4096/4096")
    print(f"Jungle: {jungle['ordinary']['trees']} ordinary without vines, "
          f"{jungle['feature']['trees']} feature trees with valid direction masks")


if __name__ == "__main__":
    main()
