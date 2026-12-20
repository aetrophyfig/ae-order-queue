# A&E Trophy (ae-order-queue)

WordPress plugin with the order tools for aetrophy.com: live order queue, proof portal, item requests, rush fees and more. See `CHANGELOG.md` for what each version changed.

## How updates reach the site

The plugin checks the **`stable`** branch of this repo (via the bundled [Plugin Update Checker](https://github.com/YahnisElsts/plugin-update-checker), MIT) about every 12 hours. When the `Version:` in `ae-order-queue.php` on `stable` is higher than the installed version, it shows on **Dashboard → Updates** and the Plugins page. If "Enable auto-updates" is switched on for the plugin, WordPress installs it on its own.

`main` is for work in progress; nothing on it reaches the site until it's copied to `stable`.

## Releasing a new version

1. Bump the version in **both** places in `ae-order-queue.php` (the `Version:` header and `const VERSION`).
2. Add an entry at the top of `CHANGELOG.md`.
3. Commit and push to `main`.
4. Release it by moving `stable` up to `main`:

   ```
   git push origin main:stable
   ```

   (On github.com you can do the same with a pull request from `main` into `stable`.)

To see it right away, click **Check for updates** under the plugin on the Plugins page.

## Rolling back

Install an older zip by hand (Plugins → Add New → Upload, "Replace current with uploaded"), then point `stable` back at that version's commit so the site isn't offered the bad one again.

## Optional: GitHub token

Anonymous update checks are limited to 60 an hour per server IP, which shared hosting can run into. If "Check for updates" ever reports a rate-limit error, create a GitHub token (no permissions needed for a public repo) and add to `wp-config.php`:

```php
define( 'AE_OQ_GITHUB_TOKEN', 'github_pat_...' );
```
