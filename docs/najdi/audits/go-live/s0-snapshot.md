# s0 snapshot

## What it is
`.worktrees/s0` is a frozen, byte-equal copy of the main checkout's working tree, taken 2026-11-30 at about 00:45 (Wave 0 final state, nothing committed).
All overnight work is checked against builds and shots made from s0.

- Files: 6,007 present (tracked plus untracked, not ignored). 6,012 paths in the index, of which 5 are tracked files deleted in the working tree.
- Deleted tracked files (kept deleted in s0): `s0.deleted` (5 CSS files).
- Untracked files at snapshot time: `s0.untracked` (52 files).
- Base commit of the worktree: `0f9f58ceb` (detached HEAD).

## How it was made
1. `git worktree add --detach .worktrees/s0 HEAD`.
2. Copied every file from `git ls-files -co --exclude-standard` that exists on disk, then removed the 5 files from `git ls-files -d`.
3. Same as `ff-int-a2`: `.env` and `node_modules` are symlinks, `vendor` is a real copy, `resources/js/generated`, `bootstrap/cache/*.php` and `bootstrap/ssr` copied.
4. Checksums: `sha256sum` of every present file, relative paths, sorted with `LC_ALL=C sort -k2`. The same list generated inside s0 was diffed against it: empty.

Checksum files (copies kept in `docs/najdi/audits/go-live/s0-checksums/`, originals in `/home/user/playwright-verify/locks/overnight/`): `s0.sha256`, `s0.deleted`, `s0.untracked`.

## Morning check: do my commits match s0?
Run from `/home/user/myproject` after all commits are made. Both must print nothing.
The reports added under `docs/najdi/audits/go-live/` are excluded on purpose.

```bash
cd /home/user/myproject
S=docs/najdi/audits/go-live/s0-checksums/s0.sha256

# 1. Every file in the tree (committed or not) has the s0 content. Prints nothing when equal.
git -c core.quotepath=off ls-files -z -co --exclude-standard \
  | grep -zv '^docs/najdi/audits/go-live/' | sort -zu \
  | xargs -0 sha256sum 2>/dev/null | LC_ALL=C sort -k2 | diff - $S

# 2. Nothing is left uncommitted, and the committed tree has no diff to the working tree. Prints nothing when equal.
git status --short -- . ':(exclude)docs/najdi/audits/go-live'
git diff --stat HEAD -- . ':(exclude)docs/najdi/audits/go-live'
```

Step 1 proves the content equals s0 (also before committing). Steps 2 proves it is all committed. Together: HEAD tree = s0.
The `2>/dev/null` hides "No such file" for the 5 deleted paths while they are still in the index. After you commit, they are gone from the index.

Tested 2026-11-30 against the main checkout before committing: step 1 printed nothing. A deliberately altered line is reported as a diff, so the check is not blind.
