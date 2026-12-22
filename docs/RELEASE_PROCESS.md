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

1. Update `plugin.yml` to the intended SemVer release.
2. Add a dated entry to CHANGELOG.md.
3. Merge the reviewed release changes into `main`.
4. Create and push a tag exactly matching the manifest, for example
   `v4.2.0`.
5. Wait for the tag-triggered workflow to pass.
6. Confirm the GitHub Release contains `RealErfanLogin.phar` and
   `RealErfanLogin.phar.sha256`.
7. Verify the checksum and perform a staging installation before production.

The workflow refuses a tag whose version does not match `plugin.yml`. It
publishes only from version tags; pushes to `main` produce CI artifacts but do
not mutate an existing public release.

## Rollback

Do not move or overwrite a published version tag. Publish a new patch version
with a documented fix. Keep prior release assets available for controlled
rollback, and restore the matching database backup if a release changed the
schema.
