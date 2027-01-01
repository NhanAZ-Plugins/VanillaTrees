# Vanilla Bedrock plant behavior

## Scope and evidence

This reference covers saplings, propagules, azaleas, giant fungi, mushrooms and chorus. It separates Bedrock observations from the plugin's implementation. The main experimental reference is BDS 1.26.71.1. Results are specific to the tested setup and do not establish behavior for every version or terrain.

See [Vanilla plant behavior by edition](VANILLA_EDITION_COMPARISON.md) for the Java comparison and its evidence boundaries.

Evidence labels used here

- **BDS measured** means a result is recorded in a linked local capture or report.
- **Implemented** means the current PHP code implements the behavior. It may approximate Bedrock.
- **Reference only** means a general description from documentation or the community wiki that has not been independently verified by the linked tests.

A block placed by a script may exist where a player cannot place it. A successful placement does not guarantee growth. A failed growth attempt can reflect randomness, clearance, soil or the probe setup. Test these questions separately.

## Trees and saplings

| Plant | Growth form | Main behavior to check |
| --- | --- | --- |
| Oak | One sapling | Regular or branching fancy oak. Height and branch choices vary. |
| Spruce | One sapling or a 2×2 group | A group selects a large form. Compare single and grouped forms separately. |
| Birch | One sapling | Usually a straight trunk with a layered crown. World features can also include taller birch. |
| Jungle | One sapling or a 2×2 group | Single and large forms have different structures. Vines and world decorations need separate checks. |
| Acacia | One sapling | Bent trunk and branching crown. Direction and height vary. |
| Dark oak | 2×2 saplings | Growth requires a group. Check overlapping groups and blocked trunk volume. |
| Cherry | One sapling | Branched canopy and pink petals can be part of the generated feature. |
| Pale oak | 2×2 saplings | Large trunk and branching crown. World decoration can differ from sapling growth. |
| Poplar | One sapling | Check trunk, crown color and attached shelf mushrooms separately. |
| Mangrove | One planted propagule | Roots, terrain and hanging propagules affect the result. Hanging stages mature before a propagule can be harvested. |
| Azalea | One azalea | Bone meal grows a tree with rooted dirt below it. |
| Flowering azalea | One flowering azalea | Bone meal grows an azalea tree. Compare both leaf types and the rooted soil. |

The forms above describe the plugin's supported sapling variants. World-generated features can differ from sapling growth, including fallen trees, decorations and biome selection. The [controlled selector study](../tests/bds/runs/2027-01-01-selectors-v25/summary.json) and [native feature study](../tests/bds/runs/2027-01-01-native-14-v26/summary.json) cover selected features with a shared random stream. They do not measure the frequency of trees in a complete world.

### Height and large forms

Height is selected during feature generation. The resulting total height also depends on the crown, branches, terrain and placement checks. The following are **implemented selector rules**, useful when diagnosing a mismatch.

| Variant | Selection in the plugin |
| --- | --- |
| Oak | One draw selects fancy oak on 1 of 10 outcomes. Otherwise the simple feature is used. |
| Spruce and jungle | A 2×2 group selects the large feature. A single sapling selects the single-trunk feature. |
| Dark and pale oak | A 2×2 group is required. Without a group, the grower returns no tree. |
| Mangrove | The default generator chooses the tall form on 85 of 100 outcomes before checking terrain. |
| Other single saplings | Feature code draws height and branch choices from the random stream. |

For example, the simple feature draws oak trunk height from 4–6, birch from 5–7 and jungle from 4–10. The acacia selector draws a base height of 5 plus two draws from 0–2. These are code-level parameters, not a guarantee of final tree height or independently measured Bedrock probabilities.

See [SaplingFeatureSelector](../src/VanillaTrees/Growth/SaplingFeatureSelector.php), [SimpleTreeFeatureGenerator](../src/VanillaTrees/Generation/Feature/SimpleTreeFeatureGenerator.php) and [NativeTreeGenerator](../src/VanillaTrees/Growth/NativeTreeGenerator.php). Use a controlled selector study for feature choice and independent growth samples for actual frequency estimates.

### Soil and obstructions

The table below is **BDS measured**. Each cell is grown / valid plots after up to 12 dispenser bone-meal attempts in the [growth matrix](../tests/bds/growth-matrix-report.json). For oak, mangrove and azalea, the [growth rules report](../tests/bds/growth-rules-report.json) supplies the corresponding cases with up to 10 attempts. Blocks were placed by script. These figures are observations, not per-attempt probabilities.

| Plant | Grass | Mud | Clay | Stone | Center stone | Side stone |
| --- | --- | --- | --- | --- | --- | --- |
| oak | 16/16 | 16/16 | 0/16 | 0/16 | 0/16 | 8/16 |
| spruce | 16/16 | 16/16 | 0/16 | 0/16 | 0/16 | 0/16 |
| birch | 16/16 | 16/16 | 0/16 | 0/16 | 0/16 | 0/16 |
| jungle | 16/16 | 16/16 | 0/16 | 0/16 | 0/16 | 0/16 |
| acacia | 16/16 | 16/16 | 0/16 | 0/16 | 0/16 | 0/16 |
| dark oak | 15/16 | 16/16 | 0/16 | 0/16 | 0/16 | 0/16 |
| cherry | 16/16 | 16/16 | 0/16 | 0/16 | 0/16 | 0/16 |
| pale oak | 16/16 | 16/16 | 0/16 | 0/16 | 0/16 | 0/16 |
| poplar | 16/16 | 16/16 | 0/16 | 0/16 | 0/16 | 0/16 |
| mangrove | 16/16 | 15/16 | 15/16 | 0/16 | 0/16 | 0/16 |
| azalea | 16/16 | 16/16 | 16/16 | 0/16 | 0/16 | 0/16 |
| flowering azalea | 16/16 | 16/16 | 16/16 | 0/16 | 0/16 | 0/16 |

The center stone was at offset (0, 2, 0) and the side stone at (1, 2, 0) from the plant origin. The test does not prove that all other positions are clear or blocked. Consult the raw rows for consumption and the exact setup. For example, oak grew in 8 of 16 side-stone plots and none of 16 center-stone plots. Leaves above the origin did not prevent growth in the tested oak, mangrove and azalea cases.

The [neighbor cases](../tests/bds/growth-rules-report.json) tested a single nearby sapling, log or leaves at specified distances. For oak, a same-species neighbor at distance 1 gave 15/16 and at distance 3 gave 14/16. These small samples do not establish a fixed exclusion radius. A matching 2×2 group has a distinct role for spruce, jungle, dark oak and pale oak.

### Growth and bone meal

Ordinary saplings can advance through random ticks and bone meal. The growth stage and the selected shape affect whether a given attempt produces a tree. Azaleas require bone meal to grow into trees. A hanging mangrove propagule has stages and does not grow a tree while hanging. See the [propagule and stage observations](../tests/bds/growth-rules-report.json).

In the single-application experiment, azalea grew in 22/64 plots, flowering azalea in 36/64 and mangrove in 27/64. Oak recorded 0/64 in that setup. A zero on the first application is compatible with an intermediate stage and does not mean the plant cannot grow. The report also records bone-meal consumption.

Natural growth depends on random ticks, light, loaded areas and successful placement. The [timing fit](../tests/bds/growth-timing-fit.json) uses accelerated observations and a statistical model. It does not establish a fixed normal-speed growth time. The [independent growth comparison](../tests/bds/runs/2027-01-01-growth-holdout-v14/confirmation.json) compares populations and cannot identify the exact tree from a shared seed.

### Implemented behavior

[TreeSapling](../src/VanillaTrees/Block/TreeSapling.php) uses a 45% bone-meal advancement check for non-hanging plants and approximate random-tick rates. The normal random-tick path checks light of at least 9 above the plant. Azaleas do not tick for tree growth. Hanging propagules advance their stage instead. These are implementation choices and should be retested after tick-rate or server changes. The plugin does not promise a fixed wall-clock delay.

[TreeGrowthRules](../src/VanillaTrees/Growth/TreeGrowthRules.php) accepts dirt and mud tags, moss and farmland for growth, plus clay for azalea and mangrove. [TreeGrower](../src/VanillaTrees/Growth/TreeGrower.php) finds 2×2 groups. [NativeTreeGenerator](../src/VanillaTrees/Growth/NativeTreeGenerator.php) checks the origin, loaded chunks and replaceability when placing blocks. It can skip some obstructed or unloaded cells, so a partial crown is possible. Feature-specific clearance checks also apply on some paths.

The [placement comparison](../tests/bds/runs/2027-01-01-soil-placement/comparison.json) records 216/216 matching cases for its tested BDS simulated-player placement and Axolotl canBePlacedAt checks. Recompare with the current runtime readback when changing placement. This is separate from the bone-meal growth counts above.

`TreeSapling::canBeSupportedAt()` is called by Axolotl-PM's `StaticSupportTrait` during placement and neighboring block updates. The [runtime readback](../tests/bds/runs/2027-01-01-runtime-layout-v29/readback.json) records placement and growth-support checks separately. Compare it with actual BDS player placement before changing block support rules. Support removal still needs a dedicated behavioral comparison.

The [sapling selector](../src/VanillaTrees/Growth/SaplingFeatureSelector.php) currently selects fancy oak on one of ten draws for the single-oak selector. That is the implemented selector rule. The controlled holdout checks feature output with a supplied stream and does not independently establish an unconditional 10% natural-growth frequency.

### Decorations

The plugin's [bee-nest pass](../src/VanillaTrees/Decoration/BeeNestDecoration.php) handles eligible sapling-grown oak, birch, cherry and mangrove trees. Its chance and nearby-flower checks are implemented rules. Bee entities are outside the plugin's scope. [Pale oak decorations](../src/VanillaTrees/Decoration/PaleOakDecorations.php) run on the world-generation path and can add creaking hearts and hanging moss. Do not use a sapling-only capture to infer world-decoration frequency.

## Fungi and mushrooms

Crimson and warped fungi grow into their corresponding huge fungi with bone meal on matching nylium. The [fungal rules report](../tests/bds/fungi-rules-report.json) records success on matching nylium and failure on the opposite nylium in its tested cases. Planting support and huge-growth support can differ.

Red and brown mushrooms can grow into huge mushrooms with bone meal on suitable soil and with enough space. Small mushrooms can spread independently; this does not make them grow into huge mushrooms naturally. The report records successful growth on dirt, podzol, mycelium and both nyliums, and failures on the tested farmland and stone cases. The report used forced placement and a finite number of attempts. Test placement and light separately before generalizing.

[The fungal grower](../src/VanillaTrees/Growth/GiantFungalGrower.php) checks matching nylium for huge fungi. Huge mushrooms use a procedural height and crown with clearance checks. [GiantMushroom](../src/VanillaTrees/Growth/GiantMushroom.php) implements spreading and bone-meal interaction. The [fungus](../src/VanillaTrees/Growth/GiantFungus.php) and mushroom handlers use a 40% survival bone-meal check before attempting placement. Creative-mode behavior differs in these handlers.

The plugin allows manual mushroom placement on a solid top face and checks separate soil rules for huge growth. Its spread logic also checks light and nearby mushrooms. The [soil and obstacle report](../tests/bds/fungi-rules-report.json) and [placement implementation](../src/VanillaTrees/Growth/GiantMushroom.php) should be reviewed separately when versions change.

The [fungal shape report](../tests/bds/fungi-report.json) records sample counts and saturation status. The mushroom forms and the fungus template pools have different limits. Review the report before assuming a pool covers every possible shape.

## Chorus

Chorus flowers can grow from end stone and branch through random ticks. Bone meal does not accelerate chorus growth. Flower age and surrounding air affect upward growth and branching. The [chorus report](../tests/bds/chorus-report.json) compares BDS and generated shapes under accelerated ticks on end stone.

[ChorusGrower](../src/VanillaTrees/Growth/ChorusGrower.php) provides a seeded placement algorithm. Its shape comparison does not by itself validate every live random-tick behavior of the server. Test live chorus growth separately when updating the server.

## World generation

A planted tree and a world feature are separate contexts. Biomes, terrain, feature order, neighboring features and random streams can change world placement. The plugin exposes placement methods and does not replace the complete world generator. Waterlogging and underwater growth remain incomplete in the plugin. The controlled feature results do not establish whole-world parity.

Use [Architecture](ARCHITECTURE.md) for the integration API and [Methodology](METHODOLOGY.md) for collection and validation. Use [Maintenance](MAINTENANCE.md) to investigate a mismatch. Current evidence gaps and development priorities are tracked in [Known limitations](LIMITATIONS.md) and [Roadmap](ROADMAP.md).

## References

- Local primary observations [growth rules](../tests/bds/growth-rules-report.json), [growth matrix](../tests/bds/growth-matrix-report.json), [fungal rules](../tests/bds/fungi-rules-report.json) and [chorus](../tests/bds/chorus-report.json).
- [Microsoft Bedrock feature documentation](https://learn.microsoft.com/en-us/minecraft/creator/reference/content/featuresreference/examples/featuresintroduction) explains feature definitions and composition. [Mojang samples](https://github.com/Mojang/bedrock-samples) provide official add-on examples.
- Community references for further reading include [Tree](https://minecraft.wiki/w/Tree), [Sapling](https://minecraft.wiki/w/Sapling), [Bone Meal](https://minecraft.wiki/w/Bone_Meal), [Mangrove Propagule](https://minecraft.wiki/w/Mangrove_Propagule), [Azalea Tree](https://minecraft.wiki/w/Azalea_tree), [Huge Mushroom](https://minecraft.wiki/w/Huge_mushroom) and [Chorus Flower](https://minecraft.wiki/w/Chorus_flower). Check edition and version notes. These pages are secondary references.

## Leaf support

Axolotl-PM checks for nearby wood through a limited face-connected leaf search. VanillaTrees extends this check for natural leaves through connected leaves. The extension applies to natural leaves from any source, including existing worlds. Persistent player-placed leaves are never rearmed. Set `leaf-support.extended` to `false` to use the server's normal behavior.

The controller defers uncertain decay events while it checks the loaded network. A reachable log supports the connected leaves. After a wood or leaf removal, neighboring components are checked again. Unsupported natural leaves are marked for the server's normal random-tick decay and drops. The plugin does not store tree ownership or make leaves permanently persistent.

Work is limited to 256 steps and a target of 1 ms per tick. A single server API call can exceed the time target. Searches examine at most 32,768 positions. The queue, deferred jobs and result cache have fixed limits. Missing chunks are never force-loaded. Jobs waiting for a chunk are retried when that chunk loads. Searches reaching the position limit and new decay events when the queue is full fall back to the server's normal behavior. If the deferred queue is full, the seed is rearmed for a later random tick.

Detached leaves cannot be associated with their original tree. Direct edits that bypass block events may leave cached results stale until expiry. Deferred work is held in memory. A normal plugin shutdown rearms queued leaves in loaded chunks, but a crash can lose deferred checks. Very large or partly unloaded canopies may therefore need further testing.

The previous `tree-leaves.sqlite3` file is not used or migrated. Back up the world and plugin data before upgrading and retain the old PHAR and database for rollback. Huge fungi, mushrooms and chorus do not use this mechanism. The extended check has not been established as an exact BDS decay algorithm.

The [leaf runtime probe](../tests/leaf-probe/Probe.php) checks connected leaves, external wood, removal of the last support and persistent leaves. The [older readback](../tests/bds/runs/2027-01-01-runtime-leaf-support-v33/leaf-readback.json) applies to the previous ownership implementation.
