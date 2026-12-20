# /blogy-ship - the manual pass (step 8)

Read before launching `manual-tester` and before step 8.

- **Needs the running stack:** `docker compose up -d --build`, then
  `docker compose exec php php bin/seed.php --fresh`. If that does not exist yet (before the Docker milestone),
  skip the pass and say so in the report.
- **What to give it:** the task, the file list, the acceptance checklist from the plan, the base URL
  (`APP_URL` from `.env`, else `docker compose port nginx 80`; never a guessed port), and the reminder that the seed is deterministic.
- **When:** once, after the owner approved and `tester` finished. Never per owner round: the owner is the manual
  tester until then.
- **Classify what it found:** a bug the change caused -> `coder` -> scoped review. A bug the change merely
  exposed (older code) is not fixed silently - put it to the owner as a separate item. Environment noise
  (container down, stale seed) is fixed by `manual-tester` and the pass repeated; it is not a `coder` finding.
- It never runs while `tester` runs integration tests on the same MySQL: let it finish first.
