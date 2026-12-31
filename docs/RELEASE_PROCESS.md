# Release Process

## Version source

The canonical version is the `version` field in `plugin.yml`. Keep the
CHANGELOG entry and plugin manifest aligned.

## Candidate validation

Every push to `main` runs:

1. PHP syntax checks and extension checks.
2. Deterministic multi-player integration scenarios.
3. Form-only manifest checks.
4. PHAR packaging and archive-content verification.
5. Two independent Bedrock protocol clients against a real PocketMine-MP
   process, including registration, language selection, reconnect, and
   password/account isolation.
6. Artifact upload containing the PHAR and SHA-256 checksum.

## Publishing

1. Update the `version` field in `plugin.yml` to the intended SemVer version.
2. Add a dated section to CHANGELOG.md and create matching release notes under
   `docs/releases/` (for example `docs/releases/4.3.0.md`).
3. Merge the reviewed release changes into `main`. A version bump on `main` is
   an explicit publication request.
4. The successful `main` workflow builds and tests the PHAR, then checks whether
   the matching `vX.Y.Z` GitHub Release already exists. If it does not, the
   workflow creates the version tag and publishes the release assets.
5. Alternatively, maintainers may push a tag that exactly matches the manifest;
   the tag-triggered workflow validates it and publishes the same assets.
6. Confirm the GitHub Release contains `RealErfanLogin.phar`,
   `RealErfanLogin.phar.sha256`, and the version-specific release notes.
7. Verify the checksum and perform a staging installation before production.

Pull requests never publish. A mismatched tag fails validation. The workflow
does not move existing version tags or overwrite an already-published release.
Every release artifact is produced by the same successful build-and-test job.

## Rollback

Do not move or overwrite a published version tag. Publish a new patch version
with a documented fix. Keep prior release assets available for controlled
rollback, and restore the matching database backup if a release changed the
schema.
