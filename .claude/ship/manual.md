# /blogy-ship - the manual pass (steps 4 and 7)

Read before launching `manual-tester` and before step 7.

- **Needs the running stack:** `docker compose up -d --build`, then
  `docker compose exec php php bin/seed.php --fresh`. If that does not exist yet (before the Docker milestone),
  skip the pass and say so in the report.
- **What to give it:** the task, the file list, the acceptance checklist from the plan, the base URL
  (`APP_URL` from `.env`, else `docker compose port nginx 80`; never a guessed port), and the reminder that the seed is deterministic.
- **Early pass:** when `coder` reported its checks green and the change has a page or a CLI path, launch it in the
  same message as the review. Review fixes rarely change what a visitor sees. Its findings join the next `coder`
  round.
- **Re-check (step 7):** only if later rounds changed the tested path. It re-checks the main path plus its
  earlier findings, not a new hunt.
- **Classify what it found:** a bug the change caused -> `coder` -> scoped review. A bug the change merely
  exposed (older code) is not fixed silently - put it to the owner as a separate item. Environment noise
  (container down, stale seed) is fixed by `manual-tester` and the pass repeated; it is not a `coder` finding.
- It never runs while `tester` runs integration tests on the same MySQL: let it finish first.
