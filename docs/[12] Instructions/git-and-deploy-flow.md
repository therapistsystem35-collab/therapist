# Git & deploy flow (TheraLink)

Short reference for how code moves from a feature to staging to production.

---

## Environments

| Branch | Environment | URL | Deploy |
|---|---|---|---|
| `main` | Production | https://theralink.cloud | Auto after green **tests** on push to `main` |
| `dev` | Staging | https://staging.theralink.cloud | Auto after green **tests** on push to `dev` |
| `feature/...` | Local only | — | No deploy |

**Failed CI tests ⇒ auto-deploy does not run.**

---

## Mental model

```
feature/*  →  PR  →  dev (staging)  →  test  →  PR  →  main (production)
```

- **`feature/*`** = work in progress  
- **`dev`** = what is on staging  
- **`main`** = what customers use  

---

## Who does what

| Action | Who |
|---|---|
| Create branch, code, commit, push feature | You (laptop) |
| Open / merge Pull Request | You (GitHub) |
| Run Pint + Unit + Feature tests | GitHub Actions |
| Deploy staging / production | GitHub Actions (after green push) |
| Pull on the VPS | CI deploy job (not manual, normally) |

Env files (`.env.production`, `.env.staging`) stay **on the VPS only** — never commit them.

---

## New feature → staging → production

### 1. Start clean and branch

```bash
git checkout main
git pull origin main
git checkout -b feature/my-thing
```

### 2. Work, commit, push

```bash
git add -A
git commit -m "Describe the change"
git push -u origin feature/my-thing
```

### 3. Staging first

1. GitHub → **PR: `feature/my-thing` → `dev`**  
2. Wait for **tests** to pass  
3. **Merge** the PR  
4. Staging auto-deploys → verify on https://staging.theralink.cloud  

### 4. Production when staging is good

1. GitHub → **PR: `dev` → `main`**  
   (or PR the same feature branch → `main` if you prefer)  
2. Wait for **tests** to pass  
3. **Merge**  
4. Production auto-deploys → verify on https://theralink.cloud  

---

## Rules

1. Do not push features straight to `main` — use a PR.  
2. Prefer **staging (`dev`) before production (`main`)**.  
3. Merge only when CI is green.  
4. Do not SSH-pull for routine deploys; let Actions deploy.  
5. Hotfix: still use a branch → PR → `main`, then back-merge into `dev` so staging stays aligned.

---

## Related docs

- Staging setup: `docs/[11] Deployment/staging steps.md`  
- Production deploy notes: `docs/[10] Business Logic/Deployment/process.md`
