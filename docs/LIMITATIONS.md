# Known limitations

This document records the current boundaries of VanillaTrees and the evidence needed to close them. The reference studies use BDS 1.26.71.1. Results apply to the versions, inputs and capture bounds recorded in each study.

## Confirmed limitations

| Area | Current limitation | Evidence and next step |
| --- | --- | --- |
| Water and underwater growth | Waterlogging and underwater growth are incomplete. Mangrove roots and propagules are especially sensitive to water placement and block state. | Test placement, growth, breakage and water restoration in shallow and deep water on BDS and Axolotl-PM. See [growth placement](../src/VanillaTrees/Growth/NativeTreeGenerator.php). |
| World generation | The plugin exposes feature placement and some biome rules. It does not replace the complete world generator. The caller supplies terrain, biome selection, feature order and loaded chunks. `generateAt()` derives a plugin seed and does not reproduce BDS placement from the world seed alone. | Compare candidate positions and feature streams separately before comparing complete chunks. See [Architecture](ARCHITECTURE.md) and [world-generation rules](../src/VanillaTrees/Worldgen). |
| Huge fungi | Crimson and warped fungus use finite pools of 256 runtime templates each. The BDS captures contained 1,024 and 1,025 distinct full samples respectively. The pools cannot cover all observed structures. | Infer procedural rules for stems, caps and decorations, then test on fresh captures. See the [fungal shape report](../tests/bds/fungi-report.json) and [grower](../src/VanillaTrees/Growth/GiantFungalGrower.php). |
| Chorus | The seeded generator differs from BDS in aggregate shape. In the recorded 512-sample comparison, mean height is 13.492 versus 12.814 for BDS, and mean block count is 33.613 versus 30.887. | Investigate vertical growth and branching probabilities. Validate the seeded generator and live server ticks separately. See the [chorus report](../tests/bds/chorus-report.json). |
| Ecosystem scope | Bee nests and creaking hearts can be placed, but bee entities, creaking mobs and resin production are outside the current scope. | Keep these boundaries explicit in release notes. Integrate with the relevant server systems if the project scope changes. |

## Behavior requiring further validation

These items are implementation risks or evidence gaps. They should not be treated as confirmed BDS mismatches without a reproduction.

| Area | Existing coverage | Remaining work |
| --- | --- | --- |
| Growth timing and probability | [Independent growth comparison](../tests/bds/runs/2027-01-01-growth-holdout-v14/confirmation.json) and [timing fit](../tests/bds/growth-timing-fit.json) compare populations and use accelerated observations. | Measure normal-speed waiting times, stage transitions and bone-meal consumption under matched conditions. Check light thresholds and creative mode. Statistical non-significance alone does not establish equivalence. |
| Soil and obstructions | [Placement comparison](../tests/bds/runs/2027-01-01-soil-placement/comparison.json) matched 216 tested cases. [Growth rules](../tests/bds/growth-rules-report.json) cover selected obstacles and neighbors. | Test support removal, mixed soil under 2×2 groups, overlapping groups, obstruction direction and height, loaded boundaries and partial placement. Placement and successful growth are separate outcomes. |
| Tree selection | [Controlled selectors](../tests/bds/runs/2027-01-01-selectors-v25/summary.json) and [direct replays](../tests/bds/runs/2027-01-01-sapling-direct-v27) cover selected features. | Measure unconditional feature frequencies during independent growth. Shared feature RNG does not establish the same RNG sequence during normal play. |
| Leaves and decorations | Connected natural leaves receive an extended support check. Disconnected leaves cannot be associated with their original tree. Unloaded chunks, large canopies and edits that bypass events can delay rechecks. | Compare decay timing and loot with BDS, and test decoration frequency and orientation. Separate sapling-grown and world-generated decorations. See [Leaf support](VANILLA_BEHAVIOR.md#leaf-support). |
| Chorus live growth | Planted chorus uses Axolotl-PM's chorus blocks and random ticks. The plugin provides a separate seeded placement method. | Compare age transitions, branching, support removal and obstruction handling against BDS during live growth. The shape report does not cover every tick transition. |
| Mushrooms and fungi | [Fungal rules](../tests/bds/fungi-rules-report.json) cover selected substrates. The mushroom model has six observed height forms. | Test spreading, light and density boundaries, obstacles, block states, and failed bone-meal attempts on the target server version. Six observed forms do not prove exhaustive coverage. |
| Biome placement | Rules and placement APIs exist for selected features. | Verify candidate selection, terrain checks, RNG consumption and decoration order against BDS in complete worlds. Track unimplemented or unverified biome rules individually. |

## What the structure results establish

The [native feature holdout](../tests/bds/runs/2027-01-01-native-14-v26/summary.json) matched 480/480 cases for each of 14 variants within the captured volume, using the same feature RNG and position. Random block ticks and an independent jungle vine decoration were disabled. The [vine intervention](../tests/bds/runs/2027-01-01-jungle-vine-intervention/comparison.json) documents that separate decoration.

These results do not establish exact natural growth, every possible terrain interaction, or full world parity. See [Vanilla Bedrock plant behavior](VANILLA_BEHAVIOR.md) for the behavioral reference and [Roadmap](ROADMAP.md) for the work required to close the gaps.
