# Maintaining get-station0 (this repo only)

These notes are for work on the skeleton repository itself. They are not shipped
to sites (`export-ignore`); `CLAUDE.md` / `AGENTS.md` are the site guide.

## Work log (required)

Every session that changes something in this repo writes its entry
`sessions/<start date>-<session id, 8 chars>.md` as its **last** step (so the
numbers cover all the work): run `python3 scripts/session_stats.py`, then fill
the format in `sessions/README.md` (When / duration, Model, What in 1–3
sentences for a human, Scope from git, Claude numbers). Commit it with the
session's work. Update the entry when the session goes on after it. A session
that also changes the library (`../station0`) writes an entry there too; the
Scope of each entry counts only that repo's files. A Stop hook
(`.claude/settings.json` → `scripts/hooks/require_session_log.py`, which also
runs the library's copy) blocks finishing without them. Then refresh the
dashboard (artifact "Station0 – development stats",
https://claude.ai/artifact/YS8fdWgs6t4pyssbRVUKWT, shared with the library):
`python3 scripts/export_stats.py` (writes `.stats/sessions.json`), upload the
JSON as an asset, point `datasets/skeleton` `source.url` at the new
`/_blob/…` with `updated: {at, by}`, delete the old asset. Question-only
sessions write nothing. `scripts/session_stats.py`,
`scripts/export_stats.py` and the hook are the same files as in station0 —
change them in both.

## PR screenshots (`pr-assets` branch)

Screenshots for a pull request description go on the branch `pr-assets`
(no history in common with `main`, so never in a tag or the package), in
a folder `pr-<number>/`, linked as
`https://raw.githubusercontent.com/lexislav/get-station0/pr-assets/pr-<number>/<file>`.
Add a commit on top of the branch (a worktree on `pr-assets`, or
`git read-tree --prefix` + `commit-tree` on its tip); never rewrite or
delete it — merged PRs load their images from it. No other `pr-assets/*`
branches (git can't have both).

## Guide screenshots

The admin screenshots in `/guide` topics are made by
`scripts/screenshots/shoot.py` (throw-away copy of the site, test account
only). After an admin UI change in station0, re-take them — shot list and
setup in `scripts/screenshots/README.md` — and rebuild the wipe-demo
manifest.
