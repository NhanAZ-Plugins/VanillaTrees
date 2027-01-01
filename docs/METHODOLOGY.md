# Measurement and inference methodology

## Evidence and scope

BDS is the reference for Bedrock behavior. Capture the server version, executable hash, world seed, coordinates, feature identifier, collector revision, game rules and substrate for every study. Keep raw captures and manifests alongside derived reports. The [native holdout](../tests/bds/runs/2027-01-01-native-14-v26/summary.json) documents controlled feature comparisons against BDS 1.26.71.1.

A controlled feature comparison shares the feature RNG and position. It does not establish identical natural sapling growth or complete world generation. Natural growth is measured independently as a distribution. Report those results separately.

## Collection

1. Prepare a disposable BDS installation using [setup-native-training.ps1](../tests/bds/setup-native-training.ps1). It builds the BedrockEngineeringSuite runner and checks a pinned BDS archive hash.
2. Choose the relevant collector under `tests/bds`. The native-feature runner uses `run-native-14-v26.py`. Selector testing uses `run-selectors-v25.py`. Real growth uses `run-growth-14.py`.
3. Use a new output directory and record the seed. The runners freeze selected inputs and use disposable server instances. Inspect the logs and sample counts before interpreting results.
4. Keep development and holdout samples separate. The native training script assigns held-out cells deterministically. Some studies use 480 held-out chunks after 32 development chunks. Follow the specific study's split and capture bounds.

Example controlled study from the project root, after preparing a suitable server directory:

~~~powershell
$server = "C:\bds-training\instances\oaktest\server"
python -B tests/bds/run-native-14-v26.py --source $server --output C:\vt-runs\native-new --seed-base 674829319670421903 --workers 2
python -B tests/bds/run-selectors-v25.py --source $server --output C:\vt-runs\selectors-new --seed-base 674829319670421903 --workers 2
~~~

Some older runners, including run-growth-14.py, enumerate only top-level PHP files when freezing inputs. After the source reorganization, record a recursive source snapshot or a clean Git commit separately before using those runners.

These scripts require the expected BDS behavior pack and world configuration. Do not run them against a production world. Limit workers to available CPU, RAM and free ports.

## Infer and validate

Separate decisions about height, trunk, branches, foliage, decorations and placement. Check block states such as log axes and vine directions as well as coordinates. Prefer a procedural rule when the observations support one. Use model sampling for distributions that remain unresolved and document its bounds.

When using [Helix or Unastar](UPSTREAM_REFERENCES.md) to infer a rule, record the source revision and file, the hypothesis, and the BDS observations that support or contradict it. Keep upstream behavior separate from measured Bedrock behavior.

The training pipeline contains several distinct tools.

- `train-native-model.py` builds a component model from `NATIVETRAIN TREE` log records. Optional `--oak-archive` and `--wood-archive` add separately collected samples.
- `train-coherent-model.py` builds joint wood and foliage samples. It reads named archives in `tests/bds` and supports `--clean-meal` for independent simulated-player samples.
- `export-feature-model.py` exports decoration and fallen-feature templates. Use `--world` for additional standing world features.
- `export-fungi.py` processes fungal samples. Some mushroom shapes are generated procedurally, as recorded in its report.

Use `--help` on each tool for its required inputs. Write candidates outside `resources` first. For example, with an existing native training archive:

~~~powershell
python -B tests/bds/train-native-model.py tests/bds/native-training.jsonl.gz C:\vt-runs\native-tree-candidate.json.gz
python -B tests/bds/train-coherent-model.py C:\vt-runs\native-coherent-candidate.json.gz
~~~

The second command uses the script's bundled inputs. Verify the input selection and held-out exclusions before treating a candidate as independent evidence.

## Interpret results

The controlled comparator reports presence, geometry, full block-state matches, wood and canopy metrics inside a bounded capture. A perfect score applies only to the measured inputs and scope. Independent growth comparisons use equal-sized samples and a BDS split baseline to expose sampling variation. They do not provide a per-tree match rate.

Saturation reports measure the discovery of local rules or observed shapes under a stated sampling scheme. Confidence depends on independence and stationarity. Record sample counts, new discoveries, stopping criteria and any boundaries or exclusions. A finite sample cannot establish that every possible tree has been observed.

See [Maintenance](MAINTENANCE.md) for investigating mismatches and [Updating](UPDATING.md) for version changes.
