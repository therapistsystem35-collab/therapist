## What Changed in Git Pull Behavior (and How to Fix It)

### Problem

- **Pushing is unchanged**: If someone else pushes commits you don’t have, Git will *still* reject your push—even in newer versions.
- **What actually changed:** In Git 2.53 and newer, `git pull` will **refuse to run automatically** when your branch has diverged from the remote **unless** you set a preferred strategy. Instead of silently merging, you’ll see an error:

> _error: need to specify how to reconcile divergent branches_

The command that works in this situation (assuming you want to merge):

```sh
git pull --no-rebase origin dev
```

If you haven’t set `pull.rebase` (locally or globally), you will see this every time.

---

### Restore the Old Git Pull Behavior

To keep using merge (the previous default), run this command once:

```sh
git config --global pull.rebase false
```

Now your usual workflow works again:

```sh
git pull
git push
```

---

### Recap: The Way Git Push/Pull Works

Suppose your friend pushed first and you also have local commits:

1. `git push` → **rejected** (_non-fast-forward_)
2. `git pull` → merges your friend's commits into yours
3. `git push` → **now works**

You’re never “pushing over” your friend’s work—Git pull always came first, but used to be quieter about how.

---

### Pull Strategies: Optional Alternatives

| Setting              | Effect                                         |
|----------------------|------------------------------------------------|
| `pull.rebase false`  | Merge (old style, likely what you want)        |
| `pull.rebase true`   | Rebase your commits on top of the remote       |
| `pull.ff only`       | Only pull if no merge/rebase is needed         |

**For most shared development,** `pull.rebase false` best matches the classic behavior you’re used to.
