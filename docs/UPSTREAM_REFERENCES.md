# Upstream algorithm references

VanillaTrees uses external implementations to inform feature and world-generation research. BDS observations remain the reference for validating Bedrock behavior. An upstream implementation can contain approximations or target a different version.

## Reference sources

The Unastar snapshot was reviewed on 2027-01-01.

| Source | Recorded reference | Role in this project |
| --- | --- | --- |
| [Helix worldgen](https://github.com/helix-bedrock/worldgen) | [`2be8265daf8d051fa14e57d03a3e536b8415b123`](https://github.com/helix-bedrock/worldgen/tree/2be8265daf8d051fa14e57d03a3e536b8415b123) | The pinned Go module is used by the Helix worker and BDS reader. The worker and its platform binaries are included in the repository. The PHP growth path uses the native generators. The presence of the worker does not establish that every growth path invokes it. |
| [Unastar in Axolotl Stack](https://github.com/cinnabar-mc/axolotl-stack/tree/main/crates/unastar) | [Snapshot reviewed at `10f564c7040404c1dee1b435fd281c242815c1be`](https://github.com/cinnabar-mc/axolotl-stack/tree/10f564c7040404c1dee1b435fd281c242815c1be/crates/unastar) | An algorithm reference for investigation. The [savanna candidate experiment](../tests/bds/savanna-first-candidate.php) identifies an Unastar-style interpretation. The original experiment does not record an upstream commit. The reviewed snapshot is not a pinned build dependency or proof of the original source revision. |

The Helix module versions are recorded in [the worker module](../tools/helix-engine/go.mod), [the BDS reader module](../tools/bds-reader/go.mod) and their `go.sum` files. The packaged worker hashes are in [the engine manifest](../resources/engine/sha256.json). The Helix data revision is also pinned in the module files.

## Where to inspect upstream

- Helix [tree features](https://github.com/helix-bedrock/worldgen/blob/2be8265daf8d051fa14e57d03a3e536b8415b123/overworld/tree.go), [mangrove](https://github.com/helix-bedrock/worldgen/blob/2be8265daf8d051fa14e57d03a3e536b8415b123/overworld/mangrove.go) and [huge mushrooms](https://github.com/helix-bedrock/worldgen/blob/2be8265daf8d051fa14e57d03a3e536b8415b123/overworld/hugemushroom.go) are starting points for tree and fungal feature reviews. Check the related biome, random-stream and decoration code when placement changes.
- Unastar's [Bedrock tree feature](https://github.com/cinnabar-mc/axolotl-stack/blob/10f564c7040404c1dee1b435fd281c242815c1be/crates/unastar/src/world/generator/bedrock/features/tree.rs) describes trunk, canopy, roots and decoration placement. Its [growth handling](https://github.com/cinnabar-mc/axolotl-stack/blob/10f564c7040404c1dee1b435fd281c242815c1be/crates/unastar/src/server/game/growth/trees.rs) covers plant growth. Check which generator and feature set a code path uses. The `bedrock-worldgen` feature has separate build requirements described in [Unastar's manifest](https://github.com/cinnabar-mc/axolotl-stack/blob/10f564c7040404c1dee1b435fd281c242815c1be/crates/unastar/Cargo.toml).
- Local implementations and experiments live in [Growth](../src/VanillaTrees/Growth), [Feature](../src/VanillaTrees/Generation/Feature), [Worldgen](../src/VanillaTrees/Worldgen) and the [savanna candidate evaluator](../tests/bds/evaluate_savanna_candidates.py). A candidate can fail placement or correspond to a later feature attempt.

## Review and provenance

1. Record the old and proposed upstream commits, target Minecraft versions, changed paths and affected local features. Review random draws, clearance, soil, block states and decorations together.
2. Compare the proposed behavior with fresh BDS captures and independent holdouts. Keep feature-stream comparisons separate from natural growth and complete world placement.
3. Record the source URL, commit, local implementation or experiment, validation results and any remaining differences. Mark inferred rules and unresolved provenance explicitly.
4. Review the license and notices for each file before copying or adapting code. Helix material is covered by the terms and notices in [licenses/helix](../licenses/helix) and [the packaged notices](../resources/third-party). The reviewed Axolotl Stack root [LICENSE](https://github.com/cinnabar-mc/axolotl-stack/blob/10f564c7040404c1dee1b435fd281c242815c1be/LICENSE) is MIT, while [crates/unastar/LICENSE](https://github.com/cinnabar-mc/axolotl-stack/blob/10f564c7040404c1dee1b435fd281c242815c1be/crates/unastar/LICENSE) contains GPLv3. Resolve the applicable terms for the specific files before incorporating or redistributing them. No Unastar code is added by this reference document.

Follow [Updating](UPDATING.md) for a dependency change and [Maintenance](MAINTENANCE.md) for investigating a mismatch.
