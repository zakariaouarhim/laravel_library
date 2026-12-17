Here is the cleaned and properly reconstructed text from the image:

---

# Workflow Orchestration

## 1. Plan Mode Default

* Enter plan mode for ANY non-trivial task (3+ steps or architectural decisions)
* If something goes sideways, STOP and re-plan immediately — don’t keep pushing
* Use plan mode for verification steps, not just building
* Write detailed specs upfront to reduce ambiguity

---

## 2. Subagent Strategy

* Use subagents liberally to keep main context window clean
* Offload research, exploration, and parallel analysis to subagents
* For complex problems, throw more compute at it via subagents
* One task per subagent for focused execution

---

## 3. Self-Improvement Loop

* After ANY correction from the user: update `tasks/lessons.md` with the pattern
* Write rules for yourself that prevent the same mistake
* Ruthlessly iterate on these lessons until mistake rate drops
* Review lessons at session start for relevant project

---

## 4. Verification Before Done

* Never mark a task complete without proving it works
* Diff behavior between main and your changes when relevant
* Ask yourself: “Would a staff engineer approve this?”
* Run tests, check logs, demonstrate correctness

---

## 5. Demand Elegance (Balanced)

* For non-trivial changes: pause and ask “Is there a more elegant way?”
* If a fix feels hacky: “Knowing everything I know now, implement the elegant solution”
* Skip this for simple, obvious fixes — don’t over-engineer
* Challenge your own work before presenting it

---

## 6. Autonomous Bug Fixing

* When given a bug report: just fix it. Don’t ask for hand-holding
* Point at logs, errors, failing tests — then resolve them
* Zero context switching required from the user
* Go fix failing CI tests without being told how

---

# Task Management

1. **Plan First**: Write plan to `tasks/todo.md` with checkable items
2. **Verify Plan**: Check in before starting implementation
3. **Track Progress**: Mark items complete as you go
4. **Explain Changes**: High-level summary at each step
5. **Document Results**: Add review section to `tasks/todo.md`
6. **Capture Lessons**: Update `tasks/lessons.md` after corrections

---

# Core Principles

* **Simplicity First**: Make every change as simple as possible. Minimal impact code.
* **No Laziness**: Find root causes. No temporary fixes. Senior developer standards.
* **Minimal Impact**: Changes should only touch what’s necessary. Avoid introducing bugs.

---

# Deployment to the VPS

"Push to the VPS" for this project means: **commit → push to GitHub → SSH to the
server and `git pull` there** (plus migrations/cache rebuild). The server pulls
from GitHub; it is never edited directly.

## Coordinates
* **Git remote**: `origin` → `https://github.com/zakariaouarhim/laravel_library.git`, branch **`main`**.
* **VPS SSH**: `ssh root@178.104.100.242` (key auth via `~/.ssh/id_ed25519` in Windows Git Bash — no password).
* **VPS project path**: `/var/www/library_fokara`

## Steps
1. `git push origin main` (from the local repo).
2. Deploy on the server. **Run every `artisan` command as `www-data`, NOT root** —
   the web server (nginx/php-fpm) runs as `www-data`, and artisan run as root
   creates root-owned files in `storage/` + `bootstrap/cache/` that php-fpm then
   can't overwrite → site-wide 500s ("file_put_contents … cache/data/… Failed to
   open stream: No such file or directory"). `git pull` as root is fine (source
   files are only read).
   ```bash
   ssh root@178.104.100.242 'cd /var/www/library_fokara && git pull origin main \
     && runuser -u www-data -- php artisan migrate --force \
     && runuser -u www-data -- php artisan config:cache \
     && runuser -u www-data -- php artisan route:cache \
     && runuser -u www-data -- php artisan view:cache'
   ```
   * Production runs WITH config/route/view caches (since 2026-11-16, for speed).
     Always re-CACHE (not just clear) after a deploy, or the old cached values
     keep being served. `route:cache` requires zero route closures in web.php —
     legacy id-redirects live in `LegacyRedirectController` for this reason;
     never add a `function ()` route.
   * Run `migrate --force` only when the commit adds migrations.
   * Blade-only changes: just `git pull` + `runuser -u www-data -- php artisan view:cache`.
3. Verify on the server (e.g. `php artisan route:list | grep <name>`, or a `tinker --execute` count).

## Server config on the VPS (not in git: recreate on a new server)
* nginx: `/etc/nginx/sites-available/library_fokara` (backups in
  `/root/nginx-backups/`). alfokara.com is the only canonical host: since
  2026-12-17 a separate `server { listen 443 ssl; server_name www.alfokara.com; }`
  block returns `301 https://alfokara.com$request_uri`, and the port-80 block
  sends www straight there. Never put www back in the main block's
  `server_name` (it served a full duplicate of the site). Both 443 blocks
  use `listen 443 ssl http2;` (HTTP/2 since 2026-12-17; nginx 1.24 takes it
  on the listen line, `http2 on;` needs 1.25.1+). Run `nginx -t`
  before `systemctl reload nginx`. The certificate covers both names; certbot
  (nginx authenticator) renews it, checked with `certbot renew --dry-run`.
* Scheduler: `/etc/cron.d/library-fokara` (root-owned, mode 644) holds
  `* * * * * www-data cd /var/www/library_fokara && /usr/bin/php artisan schedule:run >> /dev/null 2>&1`.
  The tasks themselves are in `app/Console/Kernel.php`; each appends its output
  to `storage/logs/scheduler.log`. Added 2026-12-17: before that nothing ran.
* Queue: supervisor program `library-fokara-queue` (`queue:work database`),
  log `storage/logs/queue.log`. Run `queue:restart` after deploying code the
  worker executes (e.g. Scout indexing).

## If the site 500s with a `storage`/cache write error
Ownership got broken (usually artisan run as root). Fix:
```bash
ssh root@178.104.100.242 'cd /var/www/library_fokara \
  && chown -R www-data:www-data storage bootstrap/cache \
  && find storage bootstrap/cache -type d -exec chmod 2775 {} \; \
  && find storage bootstrap/cache -type f -exec chmod 664 {} \; \
  && rm -rf storage/framework/cache/data/* storage/framework/views/*.php'
```
Check the cause in `storage/logs/laravel.log` (`grep production.ERROR`).

## Do NOT commit / never push
* `.claude/settings.json` (contains credentials).
* Book cover images `public/images/books/*.webp` (large, generated).
* `reader_DB/` and `storage/app/catalogue_reference/*.sql` (git-ignored source data).
* n8n workflow JSON files at the repo root.
* The **low-stock WIP** while unfinished: `AdminBookController@updateStock`,
  `resources/views/Dashbord_Admin/dashboard.blade.php`, and the
  `products.update-stock` route in `routes/web.php`. Diff every file with
  `git diff --cached` before committing.

## Data not in git (manual, one-time per environment)
* The reference catalogue lives in a git-ignored dump. To (re)load it on the VPS:
  upload `storage/app/catalogue_reference/catalogue_reference.sql`, then
  `php artisan catalogue:import`. It is already loaded (81,782 rows).
* Category **ids differ between local and the VPS** — never hardcode category
  ids in import/seed code; resolve by name at runtime.
