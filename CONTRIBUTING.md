# Contributing

Thank you for helping improve RealErfanLogin.

## Project constraints

Contributions must preserve these product requirements:

- PocketMine-MP API 5 compatibility.
- Form-only player experience. Do not add plugin commands.
- No phone-number collection or external account registration.
- Player-facing text must support English and Finglish.
- Authentication state must be isolated per player UUID.
- Password hashing and verification must never run on the server tick thread.
- Database operations must use prepared statements.
- Unauthenticated players must remain restricted until authentication succeeds.
- Do not add external runtime dependencies without a clear, documented reason.

## Before opening a pull request

1. Explain the problem and expected behavior.
2. Keep changes focused and avoid unrelated formatting churn.
3. Add or update deterministic tests in `tests/integration.php`.
4. Update the real Bedrock protocol test in `tests/bedrock-e2e.js` when packet,
   form, reconnect, or multi-player behavior changes.
5. Update README and CHANGELOG for user-visible changes.
6. Run PHP lint, integration tests, PHAR packaging, and the Bedrock E2E test
   through the repository's GitHub Actions workflow.

## Security-sensitive changes

Changes involving passwords, authentication state, lockouts, database schema,
UUID identity, or event restrictions require explicit threat analysis and
regression tests. Never add plaintext password logging or include secrets in
fixtures, screenshots, issue reports, or commits.

## Pull request expectations

- Describe the behavior change and compatibility impact.
- List tests executed and their results.
- Call out database migrations and rollback considerations.
- Include documentation updates where applicable.
- Keep commits readable and do not commit generated PHAR files or server data.

By submitting a contribution, you confirm that you have the right to submit it.
No contributor license agreement is implied by this document.