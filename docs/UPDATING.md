# Updating and releasing

## Plan the update

Record the target Minecraft Bedrock/BDS version, Axolotl-PM API and PHP version. Review the upstream block states, feature definitions and behavior changes relevant to trees, fungi and chorus. Keep the previous BDS executable, capture manifests and release PHAR available for comparison.

The current plugin metadata targets Axolotl-PM 5.53.0 and PHP 8.4. The [DevTools runtime manifest](../tests/bds/runs/2027-01-01-runtime-network-v34/manifest.json) records a test on Axolotl-PM 5.53.1. These are recorded versions, not a guarantee for later releases.

## Review upstream algorithms

Use [Upstream references](UPSTREAM_REFERENCES.md) for the current Helix pin and the Unastar review snapshot. Check both projects when a relevant Bedrock version or tree feature changes.

1. Compare the recorded and proposed revisions. Review feature selection, random draw order, clearance, terrain replacement and decorations for the affected species. Check the upstream target version and license changes.
2. For a Helix dependency update, update the Go module pins in `tools/helix-engine` and `tools/bds-reader` as appropriate, refresh their `go.sum` files and review the resolved Helix data versions. Run the Go tests in both modules. If the packaged worker changes, rebuild it with `tools/build-engines.ps1` and verify `resources/engine/sha256.json` and the packaged binaries.
3. For an Unastar-inspired rule, record the exact source commit and file with the local experiment. Review the applicable license before adapting code. The current savanna experiment has no recorded upstream commit.
4. Validate affected features against fresh BDS captures and independent holdouts. Record version and evidence changes before updating the reference table.

## Compare versions

1. Prepare a separate BDS installation and disposable world. The native training setup checks a pinned archive hash, and `setup.ps1` checks official links metadata. A new version requires reviewing and updating the pinned catalog and hashes before use.
2. Run the old and new BDS with comparable seeds, positions, terrain, game rules and collectors. Compare feature selection, block states, shape distributions, placement failures and growth timing separately.
3. Investigate changed variants with focused probes. Record whether a difference comes from the collector, versioned block names, feature rules, random draw order or placement constraints.
4. Keep old captures intact. Store new captures and manifests in a new run directory with the executable hash and scope.

## Update implementation and models

Update the relevant feature algorithms, growth rules or block mappings under `src/VanillaTrees`. Regenerate only affected resources using the tools described in [Methodology](METHODOLOGY.md). Preserve training and holdout separation, compare model size and schema, and inspect changes to block states. Record exact inputs, commands and hashes.

Check that `Main.php` loads the intended resources and DevTools packages them through `resources/` and `devtools.yml`. Update the class map for new classes. Review `plugin.yml` and PHP compatibility for the target server. Retain third-party licenses and notices.

## Validate and publish

1. Run the source and behavior checks in [Maintenance](MAINTENANCE.md). Run controlled BDS feature and selector studies and independent growth comparisons for affected behavior. Record failures and limits alongside improvements.
2. Build a candidate PHAR. Run the [runtime probe](../tests/runtime-probe/Probe.php) on a disposable Axolotl-PM world. The probe changes blocks in a fixed area and shuts down the server. Prepare the spawn chunk and its eight neighbors. The reference world used chunks 15 through 17 on both axes.
   Build the probe with a new output path and copy both PHARs into the disposable server's plugins directory. Start that server with its usual launch command and collect `probe-results.json` after it shuts down.

   ~~~powershell
   php -d phar.readonly=0 tests/runtime-probe/build.php C:\vt-runs\VanillaTreesRuntimeProbe.phar
   ~~~

3. Save the probe output and a manifest with the PHAR, probe source and readback SHA-256 hashes and server version. The [DevTools runtime manifest](../tests/bds/runs/2027-01-01-runtime-network-v34/manifest.json) shows the format. `verify-release.py` currently points to that specific run and asserts historical counts. Review and update its checks explicitly for a new release while retaining old evidence. Frozen source checks may fail after implementation changes. Verify the old study against its original revision and create a new study for the changed source.
4. Run `python -B tests/bds/verify-release.py --output <new-report.json>` and `python -B tests/bds/verify-historical-documents.py`. Resolve any mismatch before publishing. The release verifier checks stored evidence and the current PHAR contents. A changed PHAR needs a new runtime probe. The verifier does not collect new evidence.
5. Review the final diff, version and release notes. Publish the verified PHAR with the supported versions, known limitations and links to the new reports. Retain the previous release for rollback.

When only Axolotl-PM changes, prioritize block serialization, registration, random ticks, event hooks and the runtime probe. When only BDS changes, prioritize reference captures and behavior comparisons. Repeat both paths when both platforms change.

Review [Known limitations](LIMITATIONS.md) and the [Roadmap](ROADMAP.md) after each version comparison. Update their evidence links and completion criteria when the supported versions change.

The [leaf support migration record](../tests/bds/leaf-support-migration.json) tracks source changes after static analysis normalization. Update the migration chain when a frozen source changes. Run the separate [leaf probe](../tests/leaf-probe/Probe.php) on the candidate PHAR and update its manifest hashes and verification checks when recording new runtime evidence.

The [network mapping migration record](../tests/bds/network-mapping-migration.json) tracks the worker serialization changes. On each Axolotl-PM update, check the async worker start hooks, block serializer and network translator. Run the [network probe](../tests/network-probe/build.php) with the candidate PHAR on a disposable server with three or more async workers. Record both state comparisons and subchunk hashes in the runtime evidence.

## Bone-meal effect verification

Build the [particle probe](../tests/particle-probe/build.php) and run it with the candidate on separate disposable servers using the default configuration and `effects.bone-meal-particles: false`. The probe checks the emitted event and item consumption, then stops the server. Record the results, probe source hash and candidate PHAR hash in a new evidence directory. Client rendering and audio require a separate in-game check.

The release verifier retains older runtime reports as historical evidence and checks the current PHAR against the latest recorded particle probe. Update the verifier when a new release changes the tested artifact.
