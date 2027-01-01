# Vanilla plant behavior by edition

## Scope and evidence

This audit covers the plants and tree-related blocks in VanillaTrees. It does not cover every plant in Minecraft. Separate player placement, survival, growth, block updates, drops and world generation when testing a rule.

| Evidence | Scope |
| --- | --- |
| Bedrock | Existing [BDS 1.26.71.1 observations](VANILLA_BEHAVIOR.md), including [placement](../tests/bds/runs/2027-01-01-soil-placement/comparison.json), [growth](../tests/bds/growth-matrix-report.json), [obstructions](../tests/bds/growth-rules-report.json), [fungi](../tests/bds/fungi-rules-report.json) and [chorus](../tests/bds/chorus-report.json). These were not rerun for this audit. |
| Java | Official Java 26.4.1 dedicated server, SHA-1 `20079a472e74225dc17f924ae69eb7710b372f58`, obtained through the [Mojang version manifest](https://piston-meta.mojang.com/mc/game/version_manifest_v2.json). Generated vanilla server data and inspected the server bytecode for saplings, tree selection, propagules, azaleas, fungi, mushrooms, leaves and chorus. |
| Reference | [Microsoft feature documentation](https://learn.microsoft.com/en-us/minecraft/creator/reference/content/featuresreference/examples/features/minecraft_tree_feature) describes Bedrock feature components. Community [tree](https://minecraft.wiki/w/Tree), [sapling](https://minecraft.wiki/w/Sapling) and [bone meal](https://minecraft.wiki/w/Bone_Meal) pages provide additional descriptions that can vary by version. |

The editions were not tested at the same version or with paired gameplay runs. Java feature data describes configured features, not the complete live placement algorithm. Bedrock feature documentation describes the add-on API and does not establish every hardcoded vanilla rule. Treat unmeasured Bedrock probabilities as unknown.

## Trees

| Plant | Bedrock evidence and behavior | Java 26.4.1 behavior |
| --- | --- | --- |
| Oak | A single sapling can produce regular or branching oak. Selected side obstructions allowed some growth in the [growth rules test](../tests/bds/growth-rules-report.json). | One sapling selects regular or fancy oak with weights 9:1. Nearby flowers select the corresponding bee-decorated feature. |
| Spruce | Single and 2×2 forms are supported. Test mega forms and podzol separately. | One sapling selects spruce. A 2×2 group selects mega spruce or mega pine with equal weights. |
| Birch | Single sapling. World features can include taller birch. | Single sapling selects birch. Nearby flowers select a bee-decorated feature. Tall birch is a separate world feature. |
| Jungle | Single and 2×2 forms. Check vines and cocoa as separate decorations. | Single sapling uses the no-vine jungle feature. A 2×2 group selects mega jungle. World jungle features can include vines and cocoa. |
| Acacia | Single sapling with a bent or branching trunk. | Single sapling selects acacia with a forking trunk. |
| Dark oak | Requires a 2×2 group. The plugin implements a separate vine selection. | Requires a 2×2 group. The configured feature has a dark-oak trunk and foliage placer. |
| Cherry | Single sapling with branching canopy and petals. | Single sapling selects cherry. Nearby flowers select the bee-decorated feature. Petals belong to the feature. |
| Pale oak | Requires a 2×2 group. Compare sapling growth and pale-garden decoration separately. | Requires a 2×2 group. The bonemeal feature has no decorators, while world features include separate decorated variants. |
| Poplar | Single sapling with red, orange or yellow foliage. Check shelf mushrooms separately. | Single sapling selects one of three colors with equal weights. The three configured tree features include a shelf-mushroom decorator. |
| Mangrove | A planted propagule grows roots and may carry hanging propagules. Water and terrain affect placement. | Planted propagules select regular or tall features with weights 15:85. Hanging propagules mature through ages 0–4 and cannot grow a tree while hanging. |
| Azalea | Bone meal grows the tree. The [growth matrix](../tests/bds/growth-matrix-report.json) includes clay. | Bone meal grows the tree and replaces the block below the trunk with rooted dirt. Azalea placement uses the `supports_azalea` tag. |
| Flowering azalea | Bone meal grows the flowering form. Compare leaves and rooted dirt. | Uses the azalea tree grower. The configured foliage includes the relevant azalea leaf states. |

The 14 feature variants in the local holdout include separate single and mega spruce and jungle cases. They are not 14 independent plant species.

## Placement and growth

* Ordinary saplings need suitable support and space. A nearby tree is not a universal exclusion radius. Test the selected feature, its clearance volume and the exact obstruction coordinates.
* Java uses `supports_vegetation` for ordinary saplings. Its generated tag includes overworld substrate and farmland. Overworld substrate includes dirt, mud, moss blocks and grass blocks. Azalea and mangrove propagules additionally allow clay. Inspect the generated tags for the target version when testing individual blocks.
* Bedrock placement and growth are separate checks. The stored [placement comparison](../tests/bds/runs/2027-01-01-soil-placement/comparison.json) matched 216 of 216 tested cases. The growth reports used scripted placement and finite attempts. They do not establish every support or clearance case.
* In Java 26.4.1, an ordinary sapling checks brightness of at least 9 above it and advances on one of seven random-tick opportunities. It has an intermediate stage before attempting a tree. Bone meal has a 45% chance to advance the sapling, including its intermediate stage. Tree placement can still fail. Bone meal does not require the natural light check.
* Java's planted mangrove propagule has its own random-tick method. Do not apply the ordinary sapling light check to it without checking that method. Hanging propagules advance their age on random ticks or bone meal until mature.
* Java's planted propagule uses the inherited sapling stage before attempting a tree. The plugin currently attempts growth directly after its mangrove advancement check. Verify the Bedrock stage behavior independently before changing it.
* Azaleas do not naturally turn into trees. Java uses a 45% bone-meal success check before attempting tree placement. The stored Bedrock single-application experiment reported 22/64 azalea and 36/64 flowering azalea growths. These counts are observations and cannot establish distinct probabilities.
* A random tick is not a fixed time interval. Loaded and ticking areas, game rules, random-tick sampling, stages and failed placement affect elapsed time. Record survival and creative item consumption separately, including failed attempts.
* Java tree replacement rules use tags such as `replaceable_by_trees` and feature-specific rules. The community reference describes different handling of logs above mangrove propagules in Java and Bedrock. Test logs, leaves, dirt, water, snow, plants and solid blocks individually.
* Two-by-two groups can overlap. Record which group was selected, which saplings were removed and whether they were restored after failure. Test mixed support, neighboring saplings, world height and chunk boundaries.

## Java configured feature parameters

The values below are `base_height`, `height_rand_a` and `height_rand_b` in the official generated feature data. They describe trunk-placer parameters, not the final maximum canopy height. The feature algorithm and terrain can affect the final shape.

| Feature | Parameters | Trunk or foliage placer |
| --- | --- | --- |
| Oak | 4, 2, 0 | Straight / blob |
| Fancy oak | 3, 11, 0 | Fancy / fancy |
| Spruce | 5, 2, 1 | Straight / spruce |
| Mega spruce or pine | 13, 2, 14 | Giant / mega pine foliage |
| Birch | 5, 2, 0 | Straight / blob |
| Jungle | 4, 8, 0 | Straight / blob |
| Mega jungle | 10, 2, 19 | Mega jungle / jungle |
| Dark or pale oak | 6, 2, 1 | Dark oak / dark oak |
| Acacia | 5, 2, 2 | Forking / acacia |
| Cherry | 7, 1, 0 | Cherry / cherry |
| Azalea | 4, 2, 0 | Bending / random spread |
| Mangrove | 2, 1, 4 | Upwards branching / random spread |
| Tall mangrove | 4, 1, 9 | Upwards branching / random spread |
| Poplar | 7, 4, 0 | Poplar / poplar |

These are Java values. The [Bedrock feature holdout](../tests/bds/runs/2027-01-01-native-14-v26/summary.json) compares generated block states using controlled feature random streams and positions. It does not establish that Java parameters or feature selection are correct for Bedrock.

## Leaves and decorations

* Leaves generated by trees can decay after loss of support. The community reference describes a maximum face-connected distance of 6 to supporting logs in Java and 4 in Bedrock. Player-placed persistent leaves behave differently. Java uses the `prevents_nearby_leaf_decay` tag; the generated 26.4.1 tag includes logs.
* Test diagonal contact, mixed leaf species, stripped logs, external logs, persistent leaves and unloaded chunks. A tree's original wood ownership is not itself a vanilla support rule.
* Oak, birch and cherry can produce bee nests near flowers. Java's selected bee feature uses a 0.05 decorator probability. Mangrove's feature uses 0.01. The community reference reports a Bedrock plains-oak exception without nearby flowers. Check actual bee contents and orientation separately from the block.
* Jungle vines and cocoa, mangrove propagules and roots, cherry petals, poplar shelf mushrooms, spruce podzol and pale-oak moss or creaking hearts need separate tests. World-generated and sapling-grown decorations can differ.
* Bone meal on mangrove leaves can create a hanging propagule below. Small shelf mushrooms can grow into large ones with bone meal. Moss and pale moss can spread or place vegetation when fertilized. Rooted dirt can produce hanging roots. Test these block interactions separately from tree placement.
* Breaking leaves can yield saplings, sticks or species-specific items. Shears and enchantments affect drops. Record persistent and naturally generated leaves separately, including decay after removing the last supporting log.
* The plugin's [leaf ownership mechanism](VANILLA_BEHAVIOR.md#leaf-support) intentionally protects recorded canopies. It can retain leaves beyond vanilla support distance. Compare this behavior with BDS before claiming leaf-decay parity.

## Fungi, mushrooms and chorus

* Crimson and warped fungi can grow into huge fungi with bone meal on their matching nylium. Java checks the required block for bone meal and uses a 40% success check. Placement support is broader than the growth requirement. The [BDS fungal report](../tests/bds/fungi-rules-report.json) records matching and opposite nylium cases.
* Small red and brown mushrooms can spread through random ticks. They grow into huge mushrooms with bone meal. Java uses a 40% success check and a 1-in-25 chance to start a spread attempt on a random tick, subject to nearby density and support checks. Test light and substrate independently.
* Java's generated huge-mushroom support tags include overworld substrate, mycelium, podzol and both nyliums. The light-override tag contains mycelium, podzol and both nyliums. The [Bedrock fungal report](../tests/bds/fungi-rules-report.json) includes selected soil cases. Version-specific placement rules and growth rules can differ.
* Red and brown huge mushrooms have different cap geometry. Check clearance and replacement behavior with obstacles at the stem and cap separately. The plugin's clearance test is a distinct implementation.
* Chorus flowers grow from end stone and can branch through random ticks. Age 5 stops growth. Bone meal does not grow chorus. Test support removal, blocked space above, horizontal branching, age and drops. The [BDS chorus report](../tests/bds/chorus-report.json) measures shapes under accelerated ticks.
* Bone meal on mangrove leaves can create a hanging propagule below. Bone meal on a small shelf mushroom grows it into a large one. Moss fertilization can replace terrain and place vegetation. These interactions require separate tests from tree growth.

## Plugin boundaries and next checks

The plugin targets Bedrock. Java is a comparison reference and should not be used as a substitute for BDS observations.

### Shared behavior in the current implementation

The following rules also appear in Java 26.4.1. Matching values do not establish that the plugin copied Java or that the full algorithms are identical. The [upstream reference guide](UPSTREAM_REFERENCES.md) records the documented Helix and Unastar references.

| Rule in VanillaTrees | Implementation |
| --- | --- |
| 45% bone-meal advancement | [TreeSapling](../src/VanillaTrees/Block/TreeSapling.php) uses this for non-hanging plants, with additional checks. |
| 10% fancy oak selection | [SaplingFeatureSelector](../src/VanillaTrees/Growth/SaplingFeatureSelector.php) selects fancy oak on one of ten draws. |
| 85% tall mangrove selection | [NativeTreeGenerator](../src/VanillaTrees/Growth/NativeTreeGenerator.php) selects the tall form on 85 of 100 draws. |
| 3:1 azalea foliage weights | [AzaleaFeatureGenerator](../src/VanillaTrees/Generation/Feature/AzaleaFeatureGenerator.php) selects ordinary or flowering leaves with these weights. |
| 40% fungus and mushroom success checks | [GiantFungus](../src/VanillaTrees/Growth/GiantFungus.php) and [GiantMushroom](../src/VanillaTrees/Growth/GiantMushroom.php) use this check in survival. |
| 5% flower-related bee nest and 1% mangrove checks | [BeeNestDecoration](../src/VanillaTrees/Decoration/BeeNestDecoration.php) uses these probabilities with its own placement checks. |

The matching values alone cannot establish whether any particular rule originated from Java, Bedrock observations or an upstream implementation. Check the source history and BDS evidence for each rule before assigning provenance.

### Differences from Java

The planted 2×2 spruce selector has no separate mega-pine draw. The plugin's planted mangrove does not use Java's intermediate stage. Its leaf ownership mechanism can retain distant leaves beyond the vanilla support distance. These differences do not establish whether the plugin differs from Bedrock in the same way.

* The [sapling implementation](../src/VanillaTrees/Block/TreeSapling.php) uses approximate random-tick rates. It does not establish normal-speed Bedrock timing. The [timing fit](../tests/bds/growth-timing-fit.json) documents its assumptions.
* The [selector](../src/VanillaTrees/Growth/SaplingFeatureSelector.php) selects the large spruce generator without a separate pine draw for planted 2×2 groups. Verify the Bedrock selection frequency before changing it. Java's equal-weight choice is a useful comparison case.
* Waterlogging and underwater growth remain incomplete. Fungal templates are finite, and the [chorus comparison](../tests/bds/chorus-report.json) retains shape differences. See [Known limitations](LIMITATIONS.md).
* The [controlled feature study](../tests/bds/runs/2027-01-01-native-14-v26/summary.json) matched 480/480 cases per variant with shared random streams and positions. Independent natural growth and full worlds remain separate tests.
* Prioritize normal-speed growth, placement and consumption, obstruction grids, leaf decay and drops, water, decorations and world placement. Record versions, coordinates, random-tick settings, attempts and failures. Use independent BDS runs to estimate variability before setting a parity target.

## Reproducing the Java data inspection

Download the official server for the pinned version from the Mojang manifest and verify its SHA-1. With Java 25, run the data generator in a disposable directory.

~~~text
java -DbundlerMainClass=net.minecraft.data.Main -jar server.jar --server --reports --output generated
~~~

Inspect `generated/data/minecraft/worldgen/feature` and `generated/data/minecraft/tags/block`. The server bundle contains the inner server JAR under `META-INF/versions`. Use the matching JDK's `javap -c -p -constants` on that JAR to inspect `SaplingBlock`, `TreeGrower`, `MangrovePropaguleBlock`, `AzaleaBlock`, `NetherFungusBlock`, `MushroomBlock`, `LeavesBlock` and `ChorusFlowerBlock` in their `net.minecraft.world.level.block` packages. Data and code may change in later releases.
