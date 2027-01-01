# Updating and releasing

## Plan the update

Record the target Minecraft Bedrock/BDS version, Axolotl-PM API and PHP version. Review the upstream block states, feature definitions and behavior changes relevant to trees, fungi and chorus. Keep the previous BDS executable, capture manifests and release PHAR available for comparison.

The current plugin metadata targets Axolotl-PM 5.53.0 and PHP 8.4. The [layout runtime manifest](../tests/bds/runs/2027-01-01-runtime-layout-v29/manifest.json) records a test on Axolotl-PM 5.53.1. These are recorded versions, not a guarantee for later releases.

## Compare versions

1. Prepare a separate BDS installation and disposable world. The native training setup checks a pinned archive hash, and `setup.ps1` checks official links metadata. A new version requires reviewing and updating the pinned catalog and hashes before use.
2. Run the old and new BDS with comparable seeds, positions, terrain, game rules and collectors. Compare feature selection, block states, shape distributions, placement failures and growth timing separately.
3. Investigate changed variants with focused probes. Record whether a difference comes from the collector, versioned block names, feature rules, random draw order or placement constraints.
4. Keep old captures intact. Store new captures and manifests in a new run directory with the executable hash and scope.

## Update implementation and models

Update the relevant feature algorithms, growth rules or block mappings under `src/VanillaTrees`. Regenerate only affected resources using the tools described in [Methodology](METHODOLOGY.md). Preserve training and holdout separation, compare model size and schema, and inspect changes to block states. Record exact inputs, commands and hashes.

Check that `Main.php` loads the intended resources and `tools/build-phar.php` packages them. Update the class map for new classes. Review `plugin.yml` and PHP compatibility for the target server. Retain third-party licenses and notices.

## Validate and publish

1. Run the source and behavior checks in [Maintenance](MAINTENANCE.md). Run controlled BDS feature and selector studies and independent growth comparisons for affected behavior. Record failures and limits alongside improvements.
2. Build a candidate PHAR. Run the [runtime probe](../tests/runtime-probe/Probe.php) on a disposable Axolotl-PM world. The probe changes blocks in a fixed area and shuts down the server. Prepare the spawn chunk and its eight neighbors. The README describes the reference world layout.
   Build the probe with a new output path and copy both PHARs into the disposable server's plugins directory. Start that server with its usual launch command and collect `probe-results.json` after it shuts down.

   ~~~powershell
   php -d phar.readonly=0 tests/runtime-probe/build.php C:\vt-runs\VanillaTreesRuntimeProbe.phar
   ~~~

3. Save the probe output and a manifest with the PHAR, probe source and readback SHA-256 hashes and server version. The [layout runtime manifest](../tests/bds/runs/2027-01-01-runtime-layout-v29/manifest.json) shows the format. `verify-release.py` currently points to that specific run and asserts historical counts. Review and update its checks explicitly for a new release while retaining old evidence. Frozen source checks may fail after implementation changes. Verify the old study against its original revision and create a new study for the changed source.
4. Run `python -B tests/bds/verify-release.py --output <new-report.json>` and `python -B tests/bds/verify-historical-documents.py`. Resolve any mismatch before publishing. The release verifier checks stored evidence and the exact PHAR. It does not collect new evidence.
5. Review the final diff, version and release notes. Publish the verified PHAR with the supported versions, known limitations and links to the new reports. Retain the previous release for rollback.

When only Axolotl-PM changes, prioritize block serialization, registration, random ticks, event hooks and the runtime probe. When only BDS changes, prioritize reference captures and behavior comparisons. Repeat both paths when both platforms change.

Review [Known limitations](LIMITATIONS.md) and the [Roadmap](ROADMAP.md) after each version comparison. Update their evidence links and completion criteria when the supported versions change.
