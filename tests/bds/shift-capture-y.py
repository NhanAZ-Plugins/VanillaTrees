"""Shift a newly prepared simulated-player BDS collector from Y=100 to Y=101."""
import argparse
import re
from pathlib import Path


def main():
    p = argparse.ArgumentParser()
    p.add_argument("root", type=Path, help="New setup-saturation root, before starting BDS")
    args = p.parse_args()
    if not (args.root / "oakverify.exe").is_file():
        raise ValueError("Not a Suite collector root")
    scripts = list(args.root.glob("shard-*/instances/oaktest/server/behavior_packs/OakVerify/scripts"))
    if not scripts:
        raise ValueError("No collector shards")
    changes = []
    for directory in scripts:
        capture, main_script = directory / "native-capture.js", directory / "main.js"
        native = capture.read_text(encoding="utf-8-sig")
        simulated = main_script.read_text(encoding="utf-8-sig")
        if "q.y-100" not in native or "spawnSimulatedPlayer" not in simulated or "y:100" not in simulated:
            raise ValueError(f"Unexpected collector configuration in {directory}")
        mapping = {92: 93, 98: 99, 99: 100, 100: 101, 102: 103, 151: 152}
        native = re.sub(r"\b(?:92|98|99|100|102|151)\b", lambda m: str(mapping[int(m[0])]), native)
        simulated = re.sub(r"\by:(100|101)\b", lambda m: f"y:{int(m[1]) + 1}", simulated)
        changes.append((capture, native, main_script, simulated))
    for capture, native, main_script, simulated in changes:
        capture.write_text(native, encoding="utf-8")
        main_script.write_text(simulated, encoding="utf-8")


if __name__ == "__main__":
    main()
