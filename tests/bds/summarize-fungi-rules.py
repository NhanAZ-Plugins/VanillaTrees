"""Extract rule-probe observations from disposable BDS logs."""
import argparse
import json
from pathlib import Path

p=argparse.ArgumentParser()
p.add_argument("report",type=Path)
p.add_argument("logs",nargs="+",type=Path)
args=p.parse_args()
reports=[];spread=[]
for log in args.logs:
    rows=[];done=False
    for line in log.open(encoding="utf8",errors="replace"):
        if "NATIVESAT ERROR " in line:raise ValueError(line)
        if "NATIVESAT RULE " in line:rows.append(json.loads(line.split("NATIVESAT RULE ",1)[1]))
        if "NATIVESAT SPREAD " in line:spread.append(json.loads(line.split("NATIVESAT SPREAD ",1)[1]))
        if "NATIVESAT DONE " in line:done=True
    if not done:raise ValueError(f"Incomplete probe: {log}")
    reports.append(rows)
args.report.write_text(json.dumps({"bdsVersion":"1.26.71.1","soilAndObstacle":reports[0],
    "mushroomClearance":reports[1] if len(reports)>1 else [],
    "mushroomSoils":reports[2] if len(reports)>2 else [],
    "mushroomSpread":spread,
    "note":"Forced block placement and up to 16 dispenser applications per case. A failure is an observation, not proof of impossibility."},indent=2)+"\n",encoding="utf8")
