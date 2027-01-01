"""Compare models on the same held-out BDS samples."""
import argparse
import json
import statistics
from pathlib import Path

METRICS=("height","wood","leaves","canopy_x","canopy_z","canopy_depth")


def main():
    p=argparse.ArgumentParser()
    p.add_argument("--model",action="append",required=True,help="Name=report.json")
    p.add_argument("--report",type=Path,required=True)
    args=p.parse_args()
    result={}
    reference=None
    for spec in args.model:
        name,path=spec.split("=",1)
        data=json.loads(Path(path).read_text(encoding="utf-8"))
        current={k:(v["heldout_samples"],v["bds"]) for k,v in data.items()}
        if reference is not None and current!=reference:
            raise ValueError("Reports use different BDS holdouts")
        reference=current
        errors={key:{m:abs(v["generated"][m]["mean"]-v["bds"][m]["mean"])/max(1,v["bds"][m]["mean"])
                     for m in METRICS} for key,v in data.items()}
        result[name]={"meanAbsoluteRelativeErrorPercent":{m:round(100*statistics.mean(v[m] for v in errors.values()),3)
            for m in METRICS},"byVariant":{k:{m:round(100*x,3) for m,x in v.items()} for k,v in errors.items()}}
    report={"definition":"Unweighted mean across variants of absolute relative error in the metric mean; 128 generated trees per variant.",
            "models":result}
    args.report.write_text(json.dumps(report,indent=2)+"\n",encoding="utf-8")


if __name__=="__main__":
    main()
