# Leaf support performance

VanillaTrees no longer writes per-tree ownership records. Tree placement uses a normal block transaction. Leaf support checks run in bounded steps on the server thread and use only loaded chunks. See [Leaf support](VANILLA_BEHAVIOR.md#leaf-support) for behavior and limitations.

## Placement measurements

The following medians compare version 2.3.0 with the database-free implementation on an isolated Axolotl-PM 5.53.1 server using PHP 8.4. Each run used the same world seed, prepared ground, positions and 18 feature seeds per variant. The first two seeds were warmups. Timings cover transaction application, including the old ownership write, and exclude shape generation and restoration. Failed placements are excluded. Mangrove had 11 successful measured placements in each run, and the other variants had 16.

| Variant | 2.3.0 apply (ms) | Database-free apply (ms) |
|---|---:|---:|
| Oak | 2.72 | 1.00 |
| Spruce | 2.48 | 1.01 |
| Spruce 2×2 | 10.20 | 7.42 |
| Birch | 2.36 | 1.10 |
| Jungle | 2.57 | 1.18 |
| Jungle 2×2 | 8.93 | 6.41 |
| Acacia | 3.48 | 1.51 |
| Dark oak | 4.74 | 2.86 |
| Cherry | 7.59 | 4.83 |
| Pale oak | 4.79 | 2.63 |
| Poplar | 5.95 | 3.37 |
| Mangrove | 12.46 | 8.72 |
| Azalea | 2.57 | 1.26 |
| Flowering azalea | 2.58 | 1.24 |

The measured reduction in median application time ranged from 27% to 63%. Block counts and placement success counts matched across the two runs. These checks do not establish block-by-block shape parity or sustained TPS under player load. The legacy run used a temporary harness to clear the disposable ownership database outside the timed section after each placement.

## Repeat the candidate measurement

Build the [performance probe](../tests/performance-probe/build.php) with `php -d phar.readonly=0 tests/performance-probe/build.php <new-phar-path>`. Load it with VanillaTrees on a disposable Axolotl-PM server. It modifies a test area, writes `tree-performance.json` and shuts down the server. Use a fixed world seed and compare successful `apply_ms` values for each variant. Do not run the probe on a production world.

Measure tick p95 and p99, memory, and queue behavior separately under sustained growth and block changes. The per-tick time budget is a target because individual server API calls cannot be interrupted.
