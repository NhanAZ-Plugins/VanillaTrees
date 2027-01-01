# Development roadmap

The roadmap tracks work toward Bedrock behavior and world-generation parity. Priorities are based on the [known limitations](LIMITATIONS.md). Milestones are ordered by dependency and impact. A milestone is complete only when its evidence and regression checks are recorded.

## 1. Behavior coverage and repeatable measurements

- [ ] Build a versioned behavior matrix for each sapling, propagule, fungus, mushroom and chorus flower. Separate placement, support removal, growth, item consumption and resulting blocks.
- [ ] Extend BDS and Axolotl-PM probes for light thresholds, mixed soil, blocked growth, overlapping 2×2 groups, nearby trees and chunk boundaries.
- [ ] Measure natural growth at default random-tick speed and record censored observations. Compare stage transitions and bone-meal attempts in survival and creative modes.
- [ ] Record server versions, game rules, seeds, coordinates, sample counts, uncertainty and a BDS-versus-BDS baseline. Define comparison tolerances before collecting the independent holdout.

**Completion evidence** A reproducible matrix identifies each tested case, failures and remaining gaps. Placement, growth and timing results are reported separately. Existing controlled feature scores remain available as regression checks.

## 2. Water and mangrove behavior

- [ ] Verify propagule placement, hanging stages, support removal and bone-meal use with water above, below and beside the block.
- [ ] Implement and test water retention and restoration for supported waterlogged blocks across placement, growth, breaking and server restart.
- [ ] Compare mangrove roots, muddy roots and terrain replacement in shallow and deep water, including blocked root paths. Check azalea placement near water separately.

**Completion evidence** BDS and Axolotl-PM probes compare block and fluid states before and after each action. Fresh holdouts cover water depth and obstruction cases, and existing dry-land growth tests still pass.

## 3. Fungal structures and chorus

- [ ] Infer crimson and warped huge-fungus rules for stems, caps, decorations and terrain interaction from independent BDS captures.
- [ ] Replace or extend the finite template pools where procedural rules are supported. Measure discovery rates and document any remaining sampled components.
- [ ] Compare chorus height, block count, branching, flower age and radius. Investigate the recorded height and block-count differences.
- [ ] Test live chorus growth on Axolotl-PM against BDS, including support removal and obstructions. Test mushroom spreading and huge-mushroom clearance at light and density boundaries.

**Completion evidence** New captures and holdouts report structure, block states and behavior separately. Record residual differences and saturation criteria for each fungus and mushroom study.

## 4. Leaves and tree decorations

- [ ] Compare leaf decay, persistence, support distance and drops for each leaf type, including tool and enchantment effects.
- [ ] Verify bee-nest placement, flower search and orientation. Compare sapling-grown and world-generated trees separately.
- [ ] Check pale moss, creaking-heart states, shelf mushrooms, vines, cocoa and other supported decorations against BDS captures and block updates.
- [ ] Document integrations needed for bee entities, creaking mobs and resin. Implement them only if the project scope is extended to include those systems.

**Completion evidence** Focused tests cover placement, updates, drops and decoration frequency for the supported blocks. Any server-owned behavior is identified explicitly.

## 5. Seeded world placement

- [ ] Verify candidate positions and feature selection per supported biome using the same world seed, dimension and coordinates as BDS.
- [ ] Compare population and feature random streams, draw order, failed placements and interactions with preceding features.
- [ ] Integrate standing and fallen trees and separate decoration passes in the caller's generation order. Check chunk boundaries and terrain changes.
- [ ] Run paired world comparisons on independent seeds and positions. Report candidate, structure and full block-state matches separately.

**Completion evidence** Reproducible world comparisons identify the first differing decision and record coverage by biome and feature. Claim parity only for the tested versions and scope.

## Release and maintenance

For each milestone, follow [Maintenance](MAINTENANCE.md) and [Updating](UPDATING.md). Keep historical captures intact, use fresh holdouts for changes fitted to data, and rebuild the PHAR for the Axolotl-PM runtime probe. Record remaining limitations in release notes.

The existing [14-variant feature holdout](../tests/bds/runs/2027-01-01-native-14-v26/summary.json) is a controlled regression baseline. Its 480/480 result per variant does not replace independent growth or full-world validation.
