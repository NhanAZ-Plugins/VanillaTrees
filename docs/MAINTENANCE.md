# Maintenance and troubleshooting

## Triage a report

Collect the plugin commit or PHAR hash, Axolotl-PM and PHP versions, BDS version if available, world seed, dimension, coordinates, plant, growth method, soil, light, nearby blocks and relevant logs. Record whether the tree came from a sapling or a world-generation caller. A screenshot helps identify the symptom. Save a minimal disposable reproduction with the expected and actual blocks and states.

| Symptom | First places to inspect |
| --- | --- |
| Sapling never grows | `TreeSapling`, `TreeGrower`, `TreeGrowthRules`, random ticks, light and 2×2 grouping. |
| Wrong height or branch shape | `SaplingFeatureSelector`, the relevant `Generation/Feature` class and the random draw order. |
| Wrong canopy or decorations | Feature code, `Generation/Shape`, model resources and decoration settings. |
| Tree partly missing near a boundary | `NativeTreeGenerator::placeShape()`, loaded chunks, world bounds and replaceability. |
| Seeded world placement differs | Caller feature order, seed and salt, `FeatureSeeds`, offsets, biome rules and terrain. |
| Unknown block or startup failure | `Main` registration, class map, resource schema, server API and PHAR contents. |

For a discrepancy that resembles an upstream algorithm change, consult [Upstream references](UPSTREAM_REFERENCES.md). Compare the pinned Helix revision and the relevant Unastar source snapshot with the local implementation. Check BDS at the same version and position before attributing the mismatch to either upstream project.

## Reproduce and narrow the difference

1. Reproduce on a disposable world. Capture origin-relative block positions and states, including log axes and decorations. Check whether clipping, unloaded chunks or pre-existing blocks explain missing cells.
2. For a controlled feature, hold the seed, position and terrain constant. Compare RNG draws and the first differing decision. Inspect `FeatureRandom` and the feature-specific generator.
3. For natural growth, collect independent BDS and plugin samples under comparable conditions. Compare distributions against a BDS-versus-BDS baseline using `compare-growth-distributions.py`. Do not infer a seed mismatch from two independent trees.
4. For world generation, record the feature identifier, population and rule seed, draw offset and preceding placements. The plugin's `generateAt()` seed is independent of BDS seed derivation. Compare candidate selection separately from shape.
5. Add a focused regression fixture or probe. Preserve the original capture and record the hypothesis, scope and changed files.

## Validate a fix

Run the source checks and build a candidate PHAR from the project root.

~~~powershell
php tests/source-layout.php
php tests/generator.php
php tests/native-shapes.php > $null
php tests/cherry-crowns.php
php tests/chorus-shapes.php > $null
php tests/fungal-shapes.php > $null
php -d phar.readonly=0 tools/build-phar.php
~~~

Replay affected frozen captures with the relevant comparator. For example:

~~~powershell
php tests/bds/instrumentation/compare-native-neighbors-v2.php tests/bds/runs/2027-01-01-native-14-v26/oak-spruce.json.gz C:\vt-runs\oak-spruce-check.json native --details
~~~

Compare the result with the stored report, including failures and block-state differences. Use a new independent holdout for changes fitted to existing data. Run the affected behavior and placement probes on a disposable Axolotl-PM server using the candidate PHAR.

When a fix changes an upstream-derived rule, record the source revision, affected files, local changes and BDS evidence. Follow [Updating](UPDATING.md) for dependency and packaged-worker changes.

## Evidence and rollback

`tests/bds/verify-release.py` checks frozen inputs, stored study results, runtime readback and the exact packaged PHAR. It does not rerun BDS or the runtime probe. The current PHAR hash must match the runtime manifest.

The [source layout migration record](../tests/bds/source-layout-migration.json) maps historical paths and hashes to the reorganized files. The [resource layout migration record](../tests/bds/resource-layout-migration.json) records subsequent path changes and the unchanged asset hashes. Frozen inputs are checked against these records. Do not silently change historical manifests or expected scores to make a failing check pass.

Keep the last working PHAR and its matching source revision. If a release fails, stop the server, restore the previous compatible PHAR and configuration, and test on a world backup before reopening it. Back up production worlds before changing plugins that register block states.

Track unresolved behavior differences in [Known limitations](LIMITATIONS.md) and schedule follow-up work in the [Roadmap](ROADMAP.md).
