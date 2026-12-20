# A&E Trophy (ae-order-queue)

WordPress plugin with the order tools for aetrophy.com: live order queue, proof portal, item requests, rush fees and more. See `CHANGELOG.md` for what each version changed.

## How updates reach the site

The plugin checks this repo (via the bundled [Plugin Update Checker](https://github.com/YahnisElsts/plugin-update-checker), MIT) about every 12 hours. When the newest **version tag** is higher than the installed version, it shows on **Dashboard → Updates** and the Plugins page. If "Enable auto-updates" is switched on for the plugin, WordPress installs it on its own.

## Releasing a new version

1. Bump the version in **both** places in `ae-order-queue.php` (the `Version:` header and `const VERSION`).
2. Add an entry at the top of `CHANGELOG.md`.
3. Commit and push to `main`.
4. Tag it and push the tag (the tag must match the version):

   ```
   git tag v5.23.1
   git push origin v5.23.1
   ```

Pushing to `main` alone does **not** release anything: only tags do. To see it right away, click **Check for updates** under the plugin on the Plugins page.

## Optional: GitHub token

Anonymous update checks are limited to 60 an hour per server IP, which shared hosting can run into. If "Check for updates" ever reports a rate-limit error, create a GitHub token (no permissions needed for a public repo) and add to `wp-config.php`:

```php
define( 'AE_OQ_GITHUB_TOKEN', 'github_pat_...' );
```
