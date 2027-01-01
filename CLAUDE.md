# Nonprofit Manager (free plugin)

A WordPress plugin for small nonprofits. The free tier is on wordpress.org, Pro is sold through
the licence server at https://nonprofitmanager.app. This repo is the source of truth for the free
code and the wp.org listing. Product history lives in memory `project_nonprofit_manager` and
MemPalace (wing `handoffs`). Growth work runs from `~/Code/nonprofit-manager-growth/growth-queue.md`.

## Where things live

    ~/Code/nonprofit-manager                         free plugin (ericrosenberg1/nonprofit-manager, public)
    ~/Code/nonprofit-manager-pro                     Pro (ericrosenberg1/nonprofit-manager-pro), ships only through the licence server
    ~/Code/nonprofit-manager/nonprofit-manager-site  licence server + sales site, its own private repo, git-ignored here
    ~/wp-svn/nonprofit-manager-svn                   wp.org SVN working copy (trunk/, tags/, assets/), cached credentials
    ~/Code/nonprofit-manager-growth                  growth queue, link-scout ledger, drafts (not in git: contact addresses)

- Live test site, cloudpanel: `ssh cloudpanel 'sudo -n -u nonprofitmgr -- wp --path=/home/nonprofitmgr/htdocs/nonprofitmanager.ericrosenberg.com ...'`
  (that is also the WordPress half of nonprofitmanager.app).
- CACC (caccventura.com) is the longest-running live install, free + Pro: `ssh cacc`, `/var/www/html`,
  run wp-cli as `sudo -u www-data wp ...`. Read-only unless the task says otherwise.
- Free covers contacts, one-time Stripe donations, PayPal and Venmo buttons, newsletters, weekly
  digest, events with iCal, imports, share and contact blocks, the Membership Manager role.
  Pro adds dues auto-billing, recurring Stripe donations, the PayPal API gateway, custom fields,
  segmentation, automations, chunked imports, more email providers.

## Product facts that keep leaking into copy wrong

- **Free records Stripe gifts only.** Its PayPal and Venmo buttons send donors off-site and record
  nothing. Recording PayPal gifts is Pro's PayPal API gateway.
- **Custom SMTP is free** (since the release after 2026.12.6, handoff 191). Pro's providers are Amazon SES with an IAM
  key, SendGrid, Mailgun, Postmark, and Brevo. Ask `npmp_email_provider_needs_pro()`, never `npmp_is_pro()` alone
  (`tests/test-free-smtp.php`, rig `tests/rig/free-smtp.php` with `tests/rig/smtp-sink.py`, Pro inactive).
- 16 currencies (`npmp_currency`, helpers in `includes/npmp-currency.php`). Venmo is USD only.
- `NPMP_PRO_MIN_FREE_VERSION` was deliberately not raised for currencies. Pro falls back to USD on an
  older free.

## Brand tokens

One look on every Nonprofit Manager surface (site, plugin admin, front-end forms, tour, mailer pages,
emails). The source of truth is the site's Perdita tokens,
`nonprofit-manager-site/wordpress/child-theme/perdita.json`: primary #10B981, accent #34D399,
secondary #0f766e, link hover #115e59 (#059669 until 2026-12-03, 3.77:1 on white), heading #111827, text #1f2937, Playfair Display headings,
Inter body, radius 8. White text on #10B981 fails WCAG AA (2.5:1), so filled buttons, links and focus
rings in the plugin use #0f766e (5.5:1), hover #115e59, tint #ecfdf5, tint border #a7f3d0, and
#10B981 stays decorative (notice borders, glows). Leave WordPress's own `.button-primary` on the
admin color scheme. Front-end forms read `--npmp-accent`, `--npmp-accent-dark` and
`--npmp-accent-text` so a theme can override them. The site owner's Form color (option
`npmp_forms_accent`, `includes/npmp-forms-accent.php`) prints those three only when it differs from
#0f766e, derives the hover shade, and switches the label to dark text when white fails 4.5:1. The calendar's unsaved highlight falls back to #0f766e, and
`npmp_maybe_pin_legacy_calendar_accent()` saves the old blue once on sites that upgraded from
before 2026.10.11 so their public calendars don't change. Change a color here and on the site,
Pro and `~/Code/nonprofit-mailer/edge/src/index.js` in the same pass.

Since 2026.12.3 (brand pass, `~/Code/drafts/brand-pass-2026-12/04-npm.md`): every ground the plugin paints
sets its own text color, so a dark theme never puts light text on our white cards. Input edges are
#6b7280 (4.83:1 on white). Muted text on the theme's own ground uses
`color-mix(in srgb, currentColor 75%, transparent)` after a #6b7280 fallback, since #6b7280 reads 3.84:1 on a
#131313 theme. The calendar title follows the theme text color, and toolbar edges and weekday text sit on
`--npmp-cal-control-edge` and `--npmp-cal-weekday`. `tests/test-brand-front-end.php`, `test-brand-admin.php`,
and `test-brand-rig.php` pin these. **Emails a site owner writes stay byte for byte what 2026.12.2 sent**
(post, event, and digest notifications, newsletters): `tests/test-brand-email.php` compares them with
fixtures, and Pro's `tests/test-automation-email-unchanged.php` does the same for automations.

Since the release after 2026.12.4 (handoff decision 194, `~/Code/drafts/brand-pass-2026-12/`):
- **The mark is the tile** (194a). `assets/icon.svg` and the two PNGs are the site kit's
  `brand/live/wporg/` files byte for byte, never a new drawing. The admin menu keeps its Dashicon (194h).
  `tests/test-brand-mark.php` (SITE_DIR for the kit check).
- **Email frame** (194d, `includes/npmp-email-wrapper.php`). Post, event, and digest notifications only,
  never newsletters, Pro automations, or Mailer campaigns. Option `npmp_email_wrapper` (Newsletter Settings,
  "Email Frame") and filter `npmp_email_wrapper_enabled( $on, 'post'|'event'|'digest' )`.
  `npmp_maybe_set_email_wrapper_default()` saves 0 on a site `npmp_site_was_configured_before()` and 1 on a new
  install, once, from activation and `plugins_loaded`. The frame goes around the body, which stays byte for
  byte what the sender built, except our Powered by line, which takes #6b7280 (4.83:1) inside the frame. The
  frame uses neutral grays and a strip in the owner's saved Button color, never ours, and its dark rules name
  only `npmp-email-bg` and `npmp-email-card`, so the card stays white with the owner's colors. We give
  Outlook.com (`[data-ogsc]`, `[data-ogsb]`) only the outer ground rule, never a card rule: it lightens the
  owner's text across the email, and a card we forced white would put that gray on white (review of PR 130).
  `tests/test-email-wrapper.php` runs the real senders twice through `tests/email-wrapper-harness.php`
  (2026.12.2 fixtures and today's files) and compares every email.
- **The calendar, event cards, and archive cards follow the theme** (194e). `--npmp-ground` and `--npmp-ink`
  read Perdita's `--perdita-color-surface` and `-text`, then `--npmp-theme-ground` and `--npmp-theme-ink`, then
  #fff and #1f2937. `includes/npmp-theme-colors.php` prints the theme pair (pointing at
  `--wp--preset--color--base` and `--contrast`) only when the palette names both, so we never mix one theme
  color with one fallback, and adds body class `npmp-theme-dark` when the base is darker. Every other tone
  mixes ground and ink. Accent text, rings, and the print button edge read `--npmp-cal-accent-text` and
  `--npmp-nl-accent-text`, which we set only under `.npmp-theme-dark` or Perdita's
  `@media (prefers-color-scheme: dark) { .perdita-dark-ready ... }`: the theme text first, then
  `oklch(from <accent> max(l, 0.75) c h)` behind `@supports`. On a light ground they stay unset and we run no
  color math (Chrome 119 to 121 read oklch `l` as 0 to 100). Rings keep the `outline` shorthand on the plain
  accent and set `outline-color` apart, so a failed variable never drops the ring. The toolbar links carry
  `.npmp-calendar-wrapper` in front to outrank Perdita's `.perdita-styled a`, which prints after our stylesheet
  at the same specificity, so an owner's override needs that prefix too. `tests/test-brand-front-end.php`
  section 194e, `tests/test-theme-colors.php`, shots and probe
  `~/Code/drafts/brand-pass-2026-12/04-npm-audits/capture/shoot-1206.mjs`.

- **Admin screens print no `<style>` block** (A219, F10). The Get started list, the setup wizard, the Import screen, the
  gift file screen, and the greyed Pro menu entries load `assets/css/npmp-getting-started.css`, `npmp-setup-wizard.css`,
  `npmp-import.css`, `npmp-gift-csv.css` (after `npmp-import-hub`), and `npmp-admin-menu.css` (every admin screen while Pro
  is off) through `npmp_admin_enqueue_css()`. They hook `admin_enqueue_scripts` at priority 100 on purpose: the old blocks
  printed after every head sheet, and the free wizard's `.npmp-setup-wizard` and `.npmp-version-badge` rules tie Pro's
  `npmp-pro-admin.css` on specificity, so at priority 10 Pro's 8px badge radius and wizard width would win. Only email
  (`npmp-email-wrapper.php`) and the newsletter's standalone page keep a printed block. `tests/test-admin-styles-files.php`
  fails on any new one. Rig shots before and after matched pixel for pixel (Default and Midnight, 375 and 1440).
- **The newsletter archive carries the owner's Form color itself** (A219). `npmp_forms_accent_attach_vars()` adds
  `npmp_forms_accent_vars_css()` (the three `--npmp-accent` vars only) to `npmp-newsletter-archive`, since a page with
  the list and no form never loaded `npmp-forms` and fell back to #0f766e. The standalone newsletter page prints its own head
  with no `wp_head`, so `npmp_newsletter_archive_page_css()` puts the same vars in front of its printed block and reads
  `var(--npmp-accent, #0f766e)` and `var(--npmp-accent-dark, #115e59)` (`tests/test-admin-styles-files.php`).

## Commands

- All gates: `scripts/ci-gates.sh` (php -l, every `tests/test-*.php`, release lockstep). The
  pre-push hook runs it (`git config core.hooksPath .githooks`). GitHub Actions is retired on
  purpose, there is no CI. Git keeps `core.hooksPath` in the shared repo config, so every worktree
  runs the hook. Check with `git rev-parse --git-path hooks` (prints `.githooks`), since
  `git config --worktree core.hooksPath` reads only the worktree's own file and prints nothing.
  Without `~/Code/_tools/infra-leak-guard` the hooks stop (`NPM_SKIP_LEAK_GUARD=1` on a machine
  that never pushes here).
- One test: `php tests/test-<name>.php`. Tests are plain PHP against `tests/bootstrap.php` stubs.
- Lockstep across all three repos: `scripts/check-lockstep.sh` (versions, changelog entry,
  release signature). It reads each repo's working tree. `FREE_DIR`, `PRO_DIR`, and `SITE_DIR`
  pick the checkouts, then the sibling paths, then the repos beside the main checkout git names for a
  worktree (`git rev-parse --git-common-dir`), then `~/Code/nonprofit-manager`,
  `~/Code/nonprofit-manager-pro`, and `~/Code/nonprofit-manager/nonprofit-manager-site`, so a push
  from a worktree under `~/Code/npm-wt/` checks all three. The gate always checks its own checkout
  as its side and prints a `using` line for each repo, with a WARN when one sits behind origin. A
  repo it can't find fails the push. `NPM_ALLOW_MISSING_REPOS=1` skips a missing repo on a machine
  with only one (it also covers the help-article check in `tests/test-help-links.php` and the Pro
  scan in `tests/test-prepare-placeholders.php`). `tests/test-push-gate.php` pins all of this.
  **The main checkout `~/Code/nonprofit-manager-pro` sits at an old version** (2026.11.29 and 19
  commits behind origin on 2026-12-02), so never point `PRO_DIR` at it. Point `PRO_DIR` and
  `SITE_DIR` at current worktrees of the branches you release together.
- Build: `./build.sh` makes `dist/nonprofit-manager.zip` from `git archive HEAD`, so only committed
  code ships. Every dev-only file must be listed `export-ignore` in `.gitattributes` (this file is).

## Testing beyond unit tests

Don't call a static read a test. A throwaway WordPress at any version takes minutes: recipe in
memory `reference_headless_wp_test_rig`, plus `tests/rig/` here and in Pro. No MySQL on this Mac?
`tests/rig/stripe-return.php` also runs on SQLite: untar a cached core from `~/.wp-cli/cache/core/`,
add the `sqlite-database-integration` plugin with its `db.copy` as `wp-content/db.php` (fill its two `{SQLITE_...}` placeholders), `wp core
install`, symlink this repo into `wp-content/plugins/`, then `NPMP_RIG_WP=<wp dir> php tests/rig/...`
(verified 2026-10-16, 20 of 20). Three traps:
- mysqld's socket path must be under about 103 characters (`/tmp/x.sock`).
- Never name a top-level variable `$file` in a script that requires `wp-load.php`. Core clobbers it
  and `activate_plugin()` fails with a misleading message.
- Fire admin hooks in a real admin context (`define('WP_ADMIN', true)` plus `set_current_screen()`).
- You get Local's mysqld on Pacific time (SYSTEM), so you see a TIMESTAMP literal you seed come back 8 hours off. Seed under `SET time_zone = '+00:00'`, then put the session back before you run the code under test.
- You start a new site on plain permalinks. Before you request a pretty URL from a rig, switch the site to post-name links in the rig and put the old structure back at the end (see `tests/rig/event-sources.php`).
- When you narrow the free total with `NPMP_IMPORT_FREE_MAX_ROWS`, you also narrow one job's row limit. Widen `npmp_import_max_rows` in the import phase, or on a site with no contacts you get only the first few rows.
- To see which options you left behind, diff `SELECT option_name, MD5(option_value) FROM wp_options` before and after the run.
- With Pro's `tests/rig/stripe-fake.php` in `mu-plugins/`, we record every message in option `rig_mail` through `pre_wp_mail` and send none, so take the fake out before you run a rig that reads mail (`event-ics.php`, `contact-form.php`, `newsletter-queue-cron.php`).
- You can run the licence server locally for a licence test: `npm run build`, a dummy `dist/server/.dev.vars`, each `migrations/*.sql` through `wrangler d1 execute --local --persist-to <dir>`, then `wrangler dev --local --persist-to <dir>`. Send Pro's `nonprofitmanager.app/api/license/` calls to the local server with a `pre_http_request` mu-plugin, and play several public sites from one rig with a `home_url` filter.
- When a rig needs a theme or another plugin, check for it first and stop with a `NEEDS` line, the
  install command, and exit 2, before the rig changes anything. A missing dependency then never reads
  as a FAIL in the code under test (see `tests/rig/newsletter-archive.php`).

For SQL, run the exact statements against cloudpanel MySQL through `wp db query` with a throwaway
table. Anything with infra behind it: verify against the real endpoint and SHA-256 diff uploads.

## Publish listing copy with no release

wordpress.org reads the listing from `tags/<stable version>/readme.txt`. When only `readme.txt` copy
changed and `Stable tag:` still names the live version, commit that one file to `trunk/` and to
`tags/<stable version>/` in SVN. Sites get no update, Pro and the licence server stay put, and we skip
the release-day bot downloads. We did this on 2026-12-17 (SVN r3875462, 2026.12.9) and read the new
description on the listing and in the plugin API minutes later.

## wordpress.org Live Preview (blueprint)

A visitor who clicks Live Preview on the listing gets a private WordPress Playground site: the released
free plugin, every feature on, and a made-up group (26 people, 22 gifts, 8 events, 4 newsletters, 5 pages
of forms). Groups, recurring gifts, and the other Pro parts stay out.

- `blueprints/seed.php` holds the demo data. The group's name is `NPMP_DEMO_ORG` at the top, and every
  address is `example.org`.
- `blueprints/blueprint.json` is generated. After any edit run `php scripts/build-blueprint.php`.
- `tests/test-blueprint.php` (in `ci-gates.sh`) fails when the JSON is stale or the seed names a function,
  class, option, or meta key the plugin no longer has.
- Run `scripts/check-blueprint.sh` before a release and after any change to an admin screen or shortcode:
  it boots the blueprint in Playground's CLI with this checkout's committed code and reads 17 screens.
  `--released` tests the wordpress.org build instead.
- Publish by copying the JSON to SVN `assets/blueprints/blueprint.json` and committing `assets` alone, with
  no version bump. We mail nothing from a preview: the blueprint's mu-plugin answers `pre_wp_mail`.
- `scripts/shoot-wporg.cjs <folder>` retakes the eight listing screenshots from the same demo data.
- wordpress.org shows the button to committers only until a committer sets the preview to public on the
  plugin's Advanced page.

## Code landmines

- A host can run PHP without mbstring. WordPress polyfills only `mb_substr()` and `mb_strlen()`
  (6.0 and up) and `mb_chr()` and `mb_ord()` (absent in 6.8.2, present in 7.1), so any other `mb_*`,
  `iconv*`, or `grapheme_*` call needs a guard. Use the helpers in `includes/npmp-mb-compat.php`
  (`npmp_mb_upper()`, `npmp_mb_lower()`, `npmp_encode_numeric_entities()`).
  `tests/test-mbstring-fallbacks.php` runs them with the functions disabled.
- `$wpdb->prepare()` reads every `%` as a placeholder. A literal percent inside SQL, like
  `DATE_FORMAT('%Y-%m-%d')`, must be `%%` or the arguments shift and the query silently returns
  nothing. `tests/test-prepare-placeholders.php` scans both plugins.
- Recurring frequency is stored as both `'annual'` and `'yearly'`. Anything totalling recurring
  donations must match both (weekly counts 52/12 per month).
- wptexturize mangles `<` inside inline scripts on block themes and turns every later `&&` into
  `&#038;&#038;`. Keep `<` out of the donation forms' inline JS (`tests/test-inline-scripts.php`).
- **Plugin Check.** The wp.org team scans every update with Plugin Check, so we run the scan before a release. Build the SQLite rig above,
  install `plugin-check` (2.2.0 or later), unpack `git archive HEAD` into `wp-content/plugins/nonprofit-manager`, and run
  `wp plugin check nonprofit-manager --format=json` (about a minute, with a `FILE:` line and a JSON array per file).
  We ship with 0 ERRORs. Run the scan on a PR branch before you merge it, never only on the release build: on 2026-11-27
  we merged the privacy tools, tagged 2026.11.30, and then found 7 `NotPrepared` ERRORs, so 2026.11.30 never shipped.
  `phpcs:ignore` covers only the next line, so a multi-line query that interpolates a prepared fragment needs
  `phpcs:disable` and `phpcs:enable` around it, and a fragment concatenated inline (`"..." . self::f()`) is an ERROR no
  ignore of `InterpolatedNotPrepared` covers. Put the fragment in a variable first. We keep these ignores on purpose, each with its reason on the line: `strip_tags()` where
  `wp_strip_all_tags()` would drop script and style text a person typed (UM level name, past-newsletter subject, From name)
  or where no WordPress is loaded (ICS and meeting-ID fallbacks), `fread()` of 3 bytes for the CSV byte-order mark, and
  `OffloadedContent` on Cloudflare Turnstile's siteverify URL, the Cloudflare dashboard link, and the Amazon SES SMTP host.
  We bundle the PayPal button image (`assets/images/paypal-mark.png`) and never hotlink the PayPal CDN. We never use `%i` for table
  names, because we support WordPress 6.0 and `%i` needs 6.2. `readme.txt` keeps the long title on purpose, so
  `mismatched_plugin_name` stays. We keep each Upgrade Notice entry at 300 characters or fewer.
- **We date a Stripe gift when the donor paid, never when the webhook arrived.** Stripe retries for about three days, so
  a December 31 gift can land in January and count in the wrong year. Free passes the event's `created` and Pro passes the
  invoice's `status_transitions.paid_at` as `created_at` in site time. We leave off a time ahead of the server clock, since
  WordPress would hold that gift as scheduled and our totals count only published gifts.
- `get_all_donations()` is unbounded and has no caller, but it's public API, so it stays. The
  Donations screen table is unpaginated by product choice.
- Both Smart Buttons forms build their PayPal order from `npmp_paypal_purchase_unit()`. Pro's
  opt-in setting adds a DONATION item through the `npmp_paypal_donation_item` filter, and its
  checkbox hangs off `npmp_paypal_api_settings_fields` and `npmp_paypal_api_settings_save`.
- **No PayPal API secret, no PayPal API button** (Eric, 2026-12-29). With no secret saved for the mode in use, we drop
  `paypal_api` from every form (`npmp_drop_unverifiable_gateways()`), refuse the gift in `npmp_paypal_verify_order()`, and
  show administrators a missing-secret error on every admin screen (Payment Settings lists the gap itself). Until
  2026.12.13 we recorded those gifts unchecked. The PayPal email button (`paypal_link`) needs no secret and never changes.
  Unit `tests/test-paypal-missing-secret.php`, rig `tests/rig/security-regressions.php`.
- **`update_option()` on an option with no row never fires `update_option_<name>`.** WordPress hands it to
  `add_option()` and fires `add_option_<name>` instead. `npmp_enabled_features` has no row on a new install, so
  the first save of the Features screen and the setup wizard both took that path, and the newsletter queue
  drain (`npmp_process_queued_newsletters`), scheduled only from activation and `update_option_npmp_enabled_features`,
  was never scheduled: every newsletter queued, none sent, and the Scheduled Emails screen read "Sent to 2
  members" with an empty mail log (plord12 on wordpress.org, 2026-11-19, ROS-4612). Hook a cron
  schedule to `init`, never to a settings write alone. Unit `tests/test-scheduled-emails.php`, rig
  `tests/rig/newsletter-queue-cron.php`.
- **The email jobs run every minute only while work waits** (since the release after 2026.11.31). Armed forever,
  the drain and the sweep were 2,880 targets a day for overlapping cron runs, and WordPress logged "Cron reschedule
  event error ... could_not_set" when a slower run saved the cron list a faster run had just saved (reproduced with two
  processes on WordPress 7.1.5, no email lost). Now `init` arms only `npmp_email_cron_watch` (5 minutes,
  `npmp_five_minutes`, while newsletters are on). The watch, `queue_newsletter()`, the legacy queue migration,
  `recover_stuck()`, and `npmp_scheduled_emails_insert_row()`/`_update_row()` arm the jobs, and each job clears
  itself at the end of an idle run on the same test the watch uses (`npmp_newsletter_queue_work_waits()`: any pending
  row, `npmp_scheduled_emails_work_waits()`: pending within 10 minutes or any `sending`). A new writer of either table
  arms its job, or waits up to 5 minutes for the watch. A writer whose request read the cron list while the job was
  armed can miss a job that cleared itself since (`wp_next_scheduled()` reads the request's copy), and that row also
  waits for the watch (two-process check, 2026-12-02). `wp-cron.php` reads the due list once per pass, so a job armed
  in a pass runs a pass later. On a site with cron every 15 minutes that cost a pass, so the watch runs the sweep and
  one drain batch itself when work is due and the job wasn't armed, and the sweep mails the first batch of what it
  queued (`npmp_newsletter_queue_drain_now()`). We keep batches at least 55 seconds apart inside the drain's lock:
  `process_queue()` reads `npmp_newsletter_queue_last_batch` past the options cache (`npmp_newsletter_queue_last_batch()`),
  mails nothing and leaves the drain armed when the last batch started under `BATCH_SPACING_SECONDS` (55) ago, and
  writes the stamp before its first send. 55, not 60, so a per-minute event that fires a second early never skips a
  minute. Arming and `drain_now()` aim a minute after the stamp, and `drain_now()` clears every drain event earlier than
  that. Before this, a late pass on the per-minute grid (WordPress reschedules an overdue event to the next grid point,
  2 seconds out for one 58 seconds late) and a stamp cached in the request each let two batches out seconds apart
  (review of PR 113). Turning newsletters on only arms the jobs, so a settings save never mails.
  `npmp_scheduled_emails_recover_stuck()` claims each stuck row with a compare-and-swap on `updated_at` before it queues,
  since two overlapping recoveries each queued the newsletter and mailed every reader twice. A run that dies after the
  claim leaves the row in `sending` with a fresh `updated_at`, and the next recovery 15 minutes later takes it.
  When you downgrade to 2026.11.31, WordPress logs one "invalid_schedule" line for `npmp_email_cron_watch`, since that
  version has no `npmp_five_minutes` schedule, and then drops the event. Unit `tests/test-email-cron-on-demand.php`,
  `tests/test-email-cron-writers.php`, and `tests/test-newsletter-queue-retry.php`, rigs `tests/rig/email-cron-on-demand.php`,
  `tests/rig/email-cron-passes.php`, and `tests/rig/recover-stuck-race.php` (real `wp-cron.php` requests and processes,
  run on the released build too for a side-by-side count).
- **Every `npmp_` cron hook goes through `includes/npmp-cron-guard.php`** (since the release after 2026.11.31). On
  `pre_reschedule_event` and `pre_unschedule_event` we read the `cron` row past the request's option cache, drop the
  cached copy when it differs, and answer true without a write when another run already moved the event on, removed it,
  or took the old entry off. Two overlapping cron runs otherwise logged "could_not_set" (plord12 on wordpress.org,
  2026-11-29), and the slower run's stale copy then saved a list with no sweep at all (reproduced on WordPress 7.1.5 and
  MySQL 8.0.35, 3 of 3 runs). On-demand arming above makes the overlap rarer, and the guard covers the watch and any armed
  job. We never write a cached value, so a stale copy of another option can't reach a shared object cache. Unit
  `tests/test-cron-guard.php` (core's cron paths ported, with and without the guard), rig `tests/rig/cron-guard-race.php`
  (two real processes, `NPMP_RIG_NO_GUARD=1` for core alone).
- **Failed Sends, the daily limit, and the day of retries** (since 2026.12.10, Pete's "email failure cases" topic).
  `includes/email/delivery.php` keeps the last send's error, Message-ID, server queue ID, and route
  (`npmp_mail_last_send()`), fed by `wp_mail_failed` and `wp_mail_succeeded`. Core drops the SMTP codes from a refused
  recipient, so we swap in `NPMP_SMTP` (`class-npmp-smtp.php`) for our own sends and keep the whole answer. A client
  another plugin set stays. Queue schema 3 adds `last_error`. `NPMP_Newsletter_Manager::resend_failed()` uses the
  contact's address today, and leaves out anyone unsubscribed or already mailed. `mark_bounced()` is Pro's way in for a
  late bounce. The daily limit (`npmp_email_daily_cap`, 0 = off) counts every `wp_mail` in hourly buckets, and only
  newsletters, the digest, and notifications wait. Pro's API senders count through
  `npmp_email_count_send()`. Filter `npmp_mail_fallback` hands Pro one refused message, actions
  `npmp_newsletter_row_sent` and `npmp_newsletter_row_failed` report each row. `unsent` in `npmp_mail_last_send()` is
  true only when we know nobody got a copy. Never hand an email to a fallback without it, or a timeout after DATA mails
  the reader twice. Since 2026.12.11, `npmp_mail_skip_main( $reason )` sends the next `npmp_send_mail()` straight to that
  fallback (one use, then cleared), and filter `npmp_newsletter_row_main_refused` does the same for one queue row. SMTP without a login needs `no_login`, set on an Email Settings save, so an older site keeps its
  route. Unit `tests/test-newsletter-queue-retry.php`
  and `tests/test-mail-from-scope.php`, rig `tests/rig/failed-sends.php`.
- **A link tag in an email's running text becomes a link** (release 2026.12.12). `npmp_scheduled_emails_fill()`
  hands the HTML body to `npmp_scheduled_emails_swap_html()`, which writes `<a href="URL">URL</a>` for a `_url` or `_link`
  tag, and keeps the plain address inside a tag, comment, link, button, or longer address, and after HTML it can't read.
  Subjects stay plain. Pro passes the same function into its meeting marker fill, so keep its signature. With click
  tracking on, `track_links()` leaves an event email's link alone when its text is its address, since a visible Zoom
  address over a tracking address looks like a scam to mail apps. Unit `tests/test-email-link-anchors.php`.
- **A calendar with no `group` gets "Subscribe in your calendar app"** (`npmp_calendar_subscribe_link_html()`, option
  `npmp_calendar_subscribe_link`, unset = on, filter `npmp_calendar_subscribe_label`). Pro prints its own link on a group
  calendar, so never print ours there. `?npmp-ical=1&category=slug` narrows the feed (an unknown slug matches nothing).
  Unit `tests/test-calendar-subscribe.php`.
- **Queue schema 4 adds `sent_via`** (`main` or `backup`, `npmp_newsletter_queue_has_route()`). Reports reads sends through
  `NPMP_Newsletter_Stats::get_send_counts()`, one grouped query (cache key `npmp_sends_<id>`, cleared in `forget_counts()`).
  Rows sent before it are NULL, so `get_backup_count()` returns null and screens show a dash, never 0. Pro calls these
  behind `method_exists()`. Unit `tests/test-newsletter-send-counts.php`.
- **The newsletter queue table has a schema version** (option `npmp_newsletter_queue_db_version`, constant
  `NPMP_NEWSLETTER_QUEUE_DB_VERSION`, since the release after 2026.11.26). The old `npmp_newsletter_queue_table_created`
  flag ran dbDelta once, so an existing table never got a new column. We upgrade from the drain (inside its lock) and
  from an admin's screen load, never a visitor's page, since a new index on millions of rows can outlast the request.
  `npmp_upgrade_newsletter_queue_table()` runs dbDelta
  under `npmp_mail_queue_lock( 'newsletter_queue_schema', 600 )`, checks the result with
  `npmp_newsletter_queue_schema_missing()`, and after a refused ALTER waits an hour (transient
  `npmp_newsletter_queue_db_retry_later`). Until the version matches, we drain the 2026.11.26 way. Change the table, the
  constant, and that column list in the same pass. We put a failed send back to pending with `retry_at` (UTC) 5, 15, and
  45 minutes out (`npmp_newsletter_retry_delays`) and mark it failed on the fourth failure. We end a newsletter or digest
  batch after 3 failures in a row or 240 seconds (`npmp_mail_queue_batch_seconds`), and refresh the lock every 30 seconds
  with a compare-and-swap (`npmp_mail_queue_batch_continues()`). On 2026.11.26, with an SMTP sink at 1 second a message and
  330 readers, a run outlived the 300-second lock and a second run mailed 29 readers twice. Unit
  `tests/test-newsletter-queue-retry.php`, rig `tests/rig/newsletter-queue-cron.php` (MySQL and SQLite, `tests/rig/smtp-sink.py`).
- **A drain reads its batch once, so each send reads its row and contact again.** The newsletter and digest drains read
  their rows and `lookup_emails()` before the first send and then send for up to 240 seconds. A contact erased, a reader
  who unsubscribed, or a row another request deleted or settled in that time still got mail, and a signed open or click link
  in an erased contact's old email wrote an `npmp_newsletter_opens` or `_clicks` row for a contact that no longer exists
  (we reproduced both on MySQL 8.0.35 with a sink at 1 second a message, 2026-11-26). `npmp_queue_recheck_send()` now runs one
  query joined by primary key right before each send: skip a row that is gone or no longer pending, delete the row of a
  contact who is gone or no longer subscribed (the digest also needs its `_npmp_weekly_digest` flag), and never read it
  through the object cache. The retry, lock, 3-failure, and 240-second rules are unchanged. `track_open()` and `track_click()`
  return false for a contact that is not a published `npmp_contact`, and for the privacy eraser's stub (meta
  `_npmp_privacy_erased`, PR #105) until its status reads subscribed again, since a confirmed resubscribe reuses the
  stub and keeps the mark. The drains already refuse a stub, because the eraser keeps only unsubscribed contacts.
  With the members module off, a newsletter goes to WordPress users and the row's `user_id` holds a user ID, so the
  newsletter drain rechecks the row alone (contact ID 0). Reading that ID as a contact deleted every row unsent
  (found in review 3, rig `tests/rig/newsletter-members-off.php`).
  The recheck costs 0.066 ms a row at the median and 0.107 ms at p95 on MySQL 8.0.35 (5,000 rows), about 3 to 6
  seconds over 50,000 readers. Unit `tests/test-newsletter-drain-recheck.php`, rig
  `tests/rig/newsletter-queue-cron.php`.
- **The From rewrite is scoped, the SMTP connection is not.** `npmp_email_from_applies()` decides:
  mail sent through `npmp_send_mail()` gets the configured From, any other `wp_mail()` only when
  `from_all_mail` is on ("Send all site email from this address", default off). Custom SMTP and
  Amazon SES carry every message on the site either way. Before 2026.10.8 the transport called
  `setFrom()` on all site mail. Send plugin mail through `npmp_send_mail()`, never bare `wp_mail()`
  (`tests/test-mail-from-scope.php`, real-WordPress rig `tests/rig/mail-from-scope.php` with
  `tests/rig/smtp-sink.py`). `force_from` and `set_return_path` lost their checkboxes in 2.0.1, and
  every settings save through 2026.12.12 wrote 0 to both, so WordPress Default sent our mail as wordpress@. Since
  2026.12.13 a save keeps the stored value, and a stored `force_from` of 0 still applies a From address on the site's
  own domain (`npmp_email_from_is_on_site_domain()`). An address elsewhere, such as Gmail, keeps WordPress's From on
  those sites, since DMARC can sink it.
- **`npmp_send_mail()` returns true when the backup server sent the email.** To say the main server took it, check
  `npmp_mail_last_send()['via']`, and read `main_error` for the main server's answer (Email Settings' test email).
- **A bounced email waiting for the backup is `pending` with 0 tries and a `last_error`.** Failed Sends lists it on
  that reason, so `resend_failed()` clears `last_error` only when someone clicked.
- Amazon SES (provider `aws_ses`) sends over SMTP with the access key ID as login and the SMTP
  password derived from the IAM secret (`npmp_email_ses_smtp_password()`, AWS's SigV4 recipe),
  ports 587, 2587, 465, 2465. Before 2026.10.8 it fell back to PHP `mail()` without a word.
  DigitalOcean blocks 587 and 465, so SES users there need 2587.
- **Words on screen follow the kind of group** (option `npmp_org_type`, `includes/npmp-org-type.php`,
  since 2026.10.9). Ask for "Donors", "Donations", "Membership Levels" or the menu name with
  `npmp_label( 'donors' )` and friends, wrapped in `sprintf( __( 'Recent %s' ) )` with a translators
  comment. Never call it at file load (translations load at init). Pro goes through
  `npmp_pro_label( $key, $fallback )` so it still runs on an older free. Internal names (tables, options,
  post types, caps, hooks, REST routes, menu slugs) never change. `tests/test-org-type.php` fails on
  any `npmp_label()` key missing from the map, rig `tests/rig/org-type.php` drives the wizard and
  settings over HTTP.
- **WordPress names submenu screens after the parent's menu title.** Renaming "Nonprofit Manager" to
  "Club Manager" would turn `nonprofit-manager_page_npmp_general_settings` into
  `club-manager_page_...` and break every screen check. `npmp_pin_menu_hook()` right after each
  `add_menu_page()` keeps the old IDs. Any new top-level menu with a changing title needs it too.
- **Event lists render in one place.** `npmp_events_loop_render()` in `includes/npmp-events-loop.php`
  serves `[npmp_events]`, the Events block and the calendar's list view. Layout, order, image and
  excerpt come from option `npmp_events_loop`, then shortcode attributes or block attributes. The block
  skips its wrapper attributes inside a REST request, because the editor already puts the block
  supports on its own wrapper. Core writes block gap only for blocks with a layout, so the loop
  writes `gap` itself (`npmp_events_loop_gap_css()`). The excerpt keeps paragraph and line breaks (since
  2026.11.10): `npmp_events_loop_excerpt()` returns plain text with blank lines and
  `npmp_events_loop_excerpt_html()` prints one `<p>` per paragraph. On the theme's own `/events/` and event
  category archives, `npmp_events_archive_excerpt()` (`get_the_excerpt` at 11) hands a classic theme's
  `the_excerpt()` the same text, so it prints paragraphs. Block themes' Post Excerpt block strips breaks itself.
  `past` has three values (`npmp_events_loop_past_mode()`, since 2026.11.15): `"true"` lists only events that
  already started, `"all"` lists past and upcoming, anything else upcoming. Before 2026.11.15 `"true"` meant all
  (Pete, plord12). The Events block's "Include past events" toggle and the calendar's list view setting send `"all"`.
  Pro adds a Groups column on the Events Overview through `npmp_events_overview_columns` and
  `npmp_events_overview_cell`. The events post type sits outside core's menu, so the Events menu links
  Event Categories itself.
  Real-WordPress check: `tests/rig/events-loop.php`.
- **The calendar has a crawl trap guard** (`includes/npmp-calendar.php`, 2026-12-02). Search Console held 2,144 `?npmp_view=&npmp_date=` URLs
  on caccventura.com, dates to 2039, all answering 200. `npmp_calendar_date_bounds()` allows the first event month minus one through the last plus one
  (an end date counts only within a year of its start) and always the current month, cached in transient `npmp_calendar_bounds`. A bad view, a
  malformed or impossible date, or a month outside the bounds answers 404 (`npmp_calendar_template_redirect`, only on a page that holds the
  shortcode, the block, or the Events-settings page). Parameter views send `X-Robots-Tag: noindex, follow` plus the `wp_robots` meta, because AIOSEO
  prints its own robots tag. The base page gets no directive from us: on CACC the `noindex` is AIOSEO's per-page setting (`wp_aioseo_posts`
  row for page 1245). Every toolbar link carries `rel="nofollow"`, and a link past the bounds renders as a disabled span.
  The day loop in `npmp_calendar_query_events_by_day()` walks only the requested range, since an event ending in 9999 took 28 seconds per view.
  Its overlap query compared an earlier start's end with the range end until review, so an event from Nov 28 to Dec 3 was missing from December.
  Toolbar links keep `href` then `aria-label`, since Pro's `tests/rig/group-events.php` matches them side by side.
  Unit `tests/test-calendar-crawl-trap.php`, rig `tests/rig/calendar-crawl-trap.php` (HTTP, needs `NPMP_RIG_URL`).
- **Email bodies render through `npmp_email_the_content()`, never bare `apply_filters( 'the_content' )`**
  (since 2026.11.5). It takes browser-only callbacks from other plugins off the filter for the
  render and puts them back (list in `npmp_email_browser_only_content_filters()`, today Creative
  Commons' attribution box). `npmp_email_prepare_images()` then swaps local WebP, AVIF and HEIC
  files for PNG or JPG copies in `uploads/npmp-email-images/`. SVG is never rendered on the server
  (most hosts can't, and rendering an uploaded SVG can read server files), so the test send warns
  the author instead. Unit test `tests/test-email-image-formats.php`, rig
  `tests/rig/email-image-formats.php` with the Creative Commons plugin active.
- **The free import limit is a total for the site** (`includes/import/import-cap.php`, since the
  release after 2026.11.5): 100 new contacts, counted as the `npmp_contact` posts that carry
  `_npmp_free_import`. A listener on `npmp_import_row_imported` writes that mark when the status is
  `imported`, so an importer that creates contacts itself must ask `npmp_import_free_remaining()`
  before each new one and fire that action after. Updates never count, a deleted, trashed, or unsubscribed contact
  gives its place back (handoff 30(j), `tests/test-import-cap-unsubscribed.php`), and contacts imported before this carry no mark. `npmp_import_max_rows()` is still the
  row limit for one job, and Pro's filter on it turns both limits off. Unit
  `tests/test-import-cap.php`, rig `tests/rig/import-cap-total.php` (Pro inactive).
- **Switch Plugins hub** (`includes/import/import-hub.php`). Every importer that retires an old plugin
  registers a source on the `npmp_import_sources` filter (keys documented at the top of the file, TEC's in
  `includes/import/tec-hub-source.php`). Five steps in order, every refusal in `npmp_import_hub_run_step()`.
  Register only sources with a working importer. Data removal deletes only what the source names and shows
  as unavailable without a `batch` callable. TEC's removal refuses while Event Tickets is installed
  (tribe-common shares its option names) and never touches `npmp_*` options, the npmp_event posts, or their
  `_npmp_tec_*` meta, which the 301s read. Unit `tests/test-import-hub.php`, rig `tests/rig/import-hub.php`
  (needs the real TEC, deletes it, runs each step in its own `wp` process). MailPoet is the second source
  (`includes/import/mailpoet-hub-source.php`): removal drops every `{prefix}mailpoet_*` table, its options and
  `mailpoet_page`/`mailpoet_email` posts, and leaves Action Scheduler's rows. Verify counts MailPoet subscribers
  with no matching contact, since the free limit (`npmp_import_max_rows()`) leaves people only in MailPoet.
  Rig `tests/rig/mailpoet-hub.php` runs on real MailPoet (5.45.2 activates and takes API calls on SQLite).
  Every import runner takes `npmp_mail_queue_lock( 'import_<source>' )` first and hands back its state while another
  run holds it (a reload during a 47,501-row MailPoet run made 82 contacts twice). Left-behind counts go through
  `npmp_import_count_emails_not_on_contacts()`, never a `LOWER() = LOWER()` subquery, which timed the hub out at 50,000 rows.
  A gift keeps the contact's status (`NPMP_Member_Manager::status_after_gift()`), only a contact with none becomes Donor.
  When a source's data comes back after step 5 finished, the hub forgets the old check and removal
  (`npmp_import_hub_data_returned()`), so a new delete needs a new check and the typed word.
  A source with step 5 unavailable counts as finished once step 4 is done (`npmp_import_hub_finished()`), and step 4's
  line promises a last step only when the source has a `batch` (`npmp_import_hub_remove_plugin_text()`).
  A source's `import_running` callback puts step 1 at In progress while the importer screen is partway
  through, and every importer screen prints `npmp_import_hub_back_link( $slug )` with the hub's current step.
- **Never look contacts up by email one row at a time in an import.** `npmp_email` meta has no index, so
  50,000 MailPoet rows took 1,415 seconds that way. Call `NPMP_Member_Manager::lookup_emails()` once per
  batch. It fills a request-scoped index that `get_member_by_email()` reads, and `add_member()`,
  `update_member()`, `delete_member()`, and any `npmp_email` meta write keep it right. Rig `tests/rig/import-email-lookups.php`.
  With Pro, MailPoet and Newsletter batches also defer term counting, so a group is counted once per batch.
- **Free imports fill in passes** (`npmp_import_fill_passes()`: subscribed, pending, rest). MailPoet and
  Newsletter save the pass with the cursor and reset the cursor between passes, so a reload resumes in
  the right pass. CSV and API imports keep file or provider order.
- **TEC parents come from the term tables.** `npmp_tec_read_categories()` uses
  `npmp_event_import_post_terms()`, which marks parents `assign => false`, so the migrate step makes
  the whole tree with TEC off and assigns each event only its own categories (rig `tests/rig/tec-categories.php`).
- **Past gifts from GiveWP and Charitable** (`includes/import/past-gifts.php`, `gift-importer.php`,
  `givewp-source.php`, `charitable-source.php`). A past gift is an `npmp_donation` post written directly,
  never through `log_donation()`, so Pro's automations mail no receipt and the first-donation milestone
  stays unset (the Powered-by backfill in `npmp-credit-ask.php` skips posts with `_npmp_import_key`).
  `_npmp_import_key` = `<source>:<id>` makes a rerun skip what's here. Donors follow the free total, and a
  donor past it keeps every gift in the old plugin. Both sources read the old tables straight from the
  database, so the import runs with the plugin off, and read only the `currency` key of `give_settings`
  and `charitable_settings` (both hold Stripe keys), plus the one delete setting each (`uninstall_on_delete`,
  `delete_data_on_uninstall`). GiveWP money received is `publish` and
  `give_subscription`, meta in `give_donationmeta` or older tables by `give_completed_upgrades`, and its
  `createdAt` is site-local. Charitable's amount is the sum of `charitable_campaign_donations` rows, money
  received is `charitable-completed` only, and a Charitable Recurring renewal (paid add-on, no source)
  is stored with frequency `recurring`. Step 5 is unavailable for both: GiveWP's own uninstall and
  Charitable's Reset Data on deactivation delete their data. So GiveWP's source sets `delete_note` (step 4)
  while Remove Data on Uninstall is on, and Charitable's sets `deactivate_note` (step 3) while Reset Data is
  on, since Charitable deletes on deactivation even though its label says uninstall. Each note names the
  setting so the owner can switch it off first. The other five sources delete nothing on deactivation or
  deletion (checked in EM 7.4.14, Sugar Lite 3.17.0, Newsletter 9.5.7, MailPoet 5.45.2, TEC 6.18.3.1). Unit `tests/test-past-gifts.php`,
  `tests/test-gift-sources.php`, rig `tests/rig/gift-sources.php` (real GiveWP 4.19.1.1 and Charitable
  1.8.15.1, Pro inactive).
- **Past gifts from a file** (`includes/import/gift-csv-parse.php`, pure, and `gift-csv-source.php`). A CSV from Zeffy,
  Givebutter, Donorbox, or a spreadsheet goes through the GiveWP/Charitable gift engine as source `gift_csv`. It opens from
  a card on the Import screen (`npmp_import_source_cards`, printed in `admin-import.php`) and isn't on Switch Plugins, since
  it has no plugin to turn off. Its gift-engine filter goes on only inside its own handlers (`npmp_gift_csv_engine_on()`),
  so the plugin-switch gift screen never lists it. The check pass writes an index file beside the upload in `npmp-private/`,
  one line per donor (`email TAB byte offsets`), and the engine's cursor is a byte position in that file, so 50,000 rows
  cost one short string per donor. Presets map only columns the tool's own help center names: Givebutter's full list
  (help.givebutter.com article 2219206, dates UTC), Zeffy's Amount, Payment method, Payment status, and Refunded amount
  (support.zeffy.com, the rest by generic header match), and no Donorbox preset, since its help center never lists the
  donation export's columns. The engine has no refunded state, so refunded, disputed, failed, and unfinished rows stay out,
  a partial refund comes in as the amount kept, unknown statuses stay out until the owner ticks them, rows with no email
  stay out, and recurring payments come in as past gifts with their frequency and no plan. Identity: the transaction ID
  when mapped, else email, UTC date, amount, and currency. Uploads still expire three hours after the last step. Unit
  `tests/test-gift-csv.php` (fixtures in `tests/fixtures/gift-csv-*.csv`), rig `tests/rig/gift-csv.php` (and `big` for
  50,000 rows), run with Pro on and off.
  Vendor-documented headers (`tests/fixtures/gift-csv-*-docs.csv`, built by `make-gift-csv-docs-fixtures.php`, which cites each
  page) caught three breaks in 2026.11.19: a Givebutter lost dispute (`Dispute Status`) came in as a gift, a Givebutter
  offline gift with a blank `Email` was skipped though `Contact Email` held the donor (now a fallback, with the contact's
  name), and Donorbox's `Donation Type` never reached Frequency. Zeffy and Donorbox publish no export header list for the
  date, name, or email columns, so those fixtures are guesses from their import templates.
- **Events Manager and Sugar Calendar** (`includes/import/event-importer.php`, `events-manager-source.php`,
  `sugar-calendar-source.php`). One engine for event plugins other than TEC: sources register on
  `npmp_event_import_sources` and hand back one item per date, and the engine writes npmp_event posts with
  `_npmp_import_key` = `<source>:<id>` and `_npmp_import_old_path`, then 301s those paths on a 404. Both sources read
  the old tables straight from the database, so you can import with the plugin off. EM 7 saves a repeating
  series as `em_events` rows of type `recurrence` with no post of their own, so each date borrows the parent's
  post through `em_event_recurrences`, and only the first date carries the series link. A cancelled EM event
  comes over as a draft. Sugar Lite keeps only the meta keys it registers (`location`, no `url`), and its
  repeats come over as the first date. Categories bring their parents (`npmp_event_import_post_terms()`).
  Step 5 is unavailable for both. The hub's turn-off step drops `rewrite_rules` so a dead plugin's `/events/`
  routes stop answering. Neither plugin has a setting that maps to ours. Unit `tests/test-event-sources.php`,
  rig `tests/rig/event-sources.php` (EM 7.4.14, Sugar Calendar Lite 3.17.0, visit wp-admin once so both make
  their tables).
- **Event Organiser, My Calendar, and WP Event Manager** (`event-organiser-source.php`, `my-calendar-source.php`,
  `wp-event-manager-source.php`, same engine). Engine keys added for them: `brings`, `leaves`, `warning` (lines on the
  import screen), `query_args` (an old link like `/mc-events/x/?mc_id=12` leads to that one date), and a `settings`
  table of checkboxes (`npmp_event_settings[]`, unticked copies nothing). The hub's `npmp_event_hub_source()` takes a
  7th `$extra` array for `delete_note`, and a hub source sets `delete_note_setting` to false when the old plugin has
  no setting to switch off, so step 3 shows the warning without asking for a change (Event Organiser). EO 3.12.12: `event` posts (EM uses that post type too, so `has_data` checks
  `{prefix}eo_events`) plus `eo_events` rows in site time, all-day in `_eventorganiser_event_schedule`, venues are
  `event-venue` terms with `eo_venuemeta`. EO's uninstall always drops its tables and terms and leaves the posts, so
  `delete_note` is always on. My Calendar 3.8.13: tables `my_calendar` and `my_calendar_events`, `event_approved` 3 is
  cancelled (draft), 2 trash (stays), `event_flagged` spam (stays). It deletes only when `drop_tables` is `'true'`.
  WP Event Manager 3.4.2: `event_listing` posts, `_event_start_date` plus `_event_start_time`, a per-event time zone when
  `event_manager_timezone_setting` is `each_event`, `_cancelled` makes a draft, `expired` is a past event. It deletes only
  when `event_manager_delete_data_on_uninstall` is on. `event_manager_per_page` is the one setting that maps (list length).
  None deletes on deactivation, and step 5 is unavailable for all three. Seeding: EO's `eo_insert_event` needs
  `'venue' => array( $id )` (a bare int makes a term named after the number), MC needs a wp-admin visit first. Unit
  `tests/test-more-event-sources.php`, rig `tests/rig/more-event-sources.php` (phase `remove` runs step 4).
- **The Newsletter Plugin** (`includes/import/newsletter-importer.php`, loaded with the members module
  right after the MailPoet importer's files). Subscribers come from `{prefix}newsletter` (status letters C, S, U, B, P, and T for
  a signup that never finished, which stays behind) and go through the MailPoet writer,
  `npmp_mailpoet_import_subscriber( $row, $known, $lists, 'newsletter' )`, so status merging, signup dates,
  groups (Pro), and the free total match MailPoet. Settings come only from `newsletter_main` (sender name,
  sender email, reply-to), `newsletter_subscription` (`noconfirmation`, 0 for double opt-in), and
  `newsletter_lists`, through `npmp_import_apply_settings_plan()`. Newsletter ships no uninstall code, and its
  add-ons share the `newsletter_` names, so step 5 is unavailable. Unit `tests/test-newsletter-importer.php`,
  rig `tests/rig/newsletter-importer.php` (Newsletter 9.5.7, visit wp-admin once so Newsletter creates its tables).
- **Paid Memberships Pro** (`includes/import/pmpro-importer.php`, loaded right after the Newsletter importer). PMPro left
  wordpress.org in 2024, so get its source from GitHub (strangerstudios/paid-memberships-pro, tag `3.9.1` verified). Members
  are WordPress users with rows in `{prefix}pmpro_memberships_users`. A current member has a row with status `active` (PMPro's
  own test), anyone else is a past member. Current members come over as Active with their newest level, past members as
  Inactive with no level. Every PMPro level name joins `npmp_membership_levels`. A level set by hand on an existing contact
  stays. `startdate` holds site-local time (checkout writes `current_time( 'mysql' )`), `user_registered` holds UTC. The
  importer reads only the levels and memberships tables, the pmpro_b* address meta, and `pmpro_uninstall`, never orders,
  subscriptions, or gateway settings. Members with a renewing plan keep paying through the processor after PMPro is off, so
  Verify and the import screen warn. Step 5 is unavailable. PMPro's own uninstall drops its tables when "Uninstall PMPro on
  deletion?" is Yes, and the hub's optional `delete_note` then warns in step 4. PMPro's reads use MySQL's `CONVERT_TZ()`, which
  SQLite can't parse, so rig `tests/rig/pmpro-importer.php` seeds with PMPro's writers and reads its tables directly. Unit
  `tests/test-pmpro-importer.php`.
- **Ultimate Member** (`includes/import/ultimate-member-importer.php`, loaded right after the PMPro importer, whose
  writer `npmp_pmpro_import_member()` it reuses with `source`, `status`, `merge_status`, and `raw` options). Version
  2.14.2 from wordpress.org verified. UM has no tables: members are WordPress users, status is user meta
  `account_status` (approved, awaiting_email_confirmation, awaiting_admin_review, inactive, rejected, or empty for
  users from before UM), and its custom roles live in option `um_roles` plus `um_role_{key}_meta`, added to WordPress
  as `um_{key}` only while UM runs. Read roles from the capabilities meta, never `wp_roles()`, or they vanish with UM
  off. The owner ticks roles on Review (UM roles and registration roles start ticked, staff roles never). Approved
  members come over as Inactive unless the owner says they agreed to newsletters, awaiting statuses as Pending,
  deactivated as Inactive, rejected as Unsubscribed. Never read user meta `submitted`: UM stores the whole signup
  form there. Custom profile fields go out through `do_action( 'npmp_import_profile_fields', ... )` and
  `npmp_import_profile_fields_supported`, and Pro has no receiver yet. Step 5 is unavailable (UM's meta names are
  generic and its add-ons share the `um_` prefix), and `delete_note` warns when `um_options['uninstall_on_delete']`
  is on. UM's hourly job approves every user with no status, so rig `tests/rig/ultimate-member-importer.php` holds
  the `doing_cron` lock. Its registration action needs `um_register_allow_nonce_verification` off and
  `UM()->form()->usermeta_whitelist` filled when no form posts. Unit `tests/test-ultimate-member-importer.php`.
- **Every plugin importer runs inside `npmp_import_run_as_import()`**, so `npmp_is_importing()` is true and Pro's
  "someone signs up" automation and the Mailer's member_joined event skip imported contacts. PMPro, MailPoet, The
  Newsletter Plugin, and past gifts lacked it in 2026.11.10, and Pro queued a welcome for every new contact they made.
  Unit `tests/test-import-as-import.php` scans `includes/import/` and fails on any function that creates a contact
  without the flag (it sets the flag itself, or every caller does). Pro rig `tests/rig/import-no-welcome.php` proves it on
  a real site.
- **Custom fields as an import target** (`includes/import/extra-fields.php`, Pro's `includes/custom-fields/import-target.php`).
  Free offers the columns no contact field takes and Pro writes them through four filters: `npmp_import_extra_fields_supported`,
  `_targets`, `_prepare` (makes the fields), and `_write` (validates and saves, returns written, unchanged, and skipped counts). The
  wizard's mapping values are `cf_new` and `cf:<field id>`. A staged source (MailPoet, FluentCRM) registers on
  `npmp_import_extra_field_sources` and its screen fires `npmp_import_extra_fields_choices`, `_save`, and `_results` with the source
  key. Nothing gets made until the first imported row, and Pro remembers what it made in `npmp_pro_import_made_fields` so a rerun
  reuses the field. A value that doesn't fit is skipped and counted, an empty value never clears a field, and a single checkbox
  stays one yes-or-no box. Without Pro the controls show locked with the `import_custom_fields` link and nothing is written. Unit
  `tests/test-import-extra-fields.php`, rig `tests/rig/extra-fields.php` (CSV plus MailPoet, run with Pro on and off).
- **An existing unsubscribe always wins in the wizard.** `NPMP_Import_Manager::keep_unsubscribe()` drops a row's status on the
  Update path when the contact is unsubscribed here (`tests/test-import-keep-unsubscribe.php`). The staged importers get the same
  rule from `npmp_mailpoet_merge_status()`.
- **FluentCRM** (`includes/import/fluentcrm-importer.php`, hub source `fluent-crm`, 3.3.1 verified). Reads `fc_subscribers`,
  `fc_lists`, `fc_tags`, the pivot `fc_subscriber_pivot` (object_type `FluentCrm\App\Models\Lists` or
  `...\Tag`), and `fc_subscriber_meta`, and custom field definitions from `fc_meta` (`key` is a reserved word, so backtick it). `created_at` is site-local.
  Goes through the MailPoet writer with source `fluent-crm`: pending stays Pending, transactional comes over as Inactive, and
  bounced, complained, and spammed come over as Unsubscribed. Tags join the free Tags field (your letter case wins, a comma in a
  tag becomes a space), lists become Pro groups. Settings: only `fluentcrm-global-settings['email_settings']` from name, from email,
  and reply-to. Double opt-in is per form and list in FluentCRM, so nothing maps. FluentCRM deletes nothing on deactivation or
  deletion, and FluentCRM Pro and its add-ons share the `fc_` tables, so step 5 is unavailable. A WordPress user linked to a
  contact stays untouched. Unit `tests/test-fluentcrm-importer.php`, rig `tests/rig/fluentcrm-importer.php`.
- **Brevo API import** (`includes/import/brevo-api.php`, a source on the Import screen). Never run against the live Brevo API: rig
  `tests/rig/brevo-import.php` drives the real AJAX handlers through a `pre_http_request` fake (pagination, 401, 403, 429, a
  timeout). The pasted key goes only in Brevo's `api-key` header with redirects off. Between requests the site keeps it sealed with
  sodium secretbox in transient `npmp_import_brevo_<token>` (15 minutes, refreshed each step, deleted on finish or stop), and only
  the browser holds the secret (`brevo_secret`), so the database alone never has the key. A preview someone abandons leaves the
  sealed box until the transient expires. Every error message is ours and never quotes Brevo. A 429 (waits `x-sib-ratelimit-reset`
  seconds), a timeout, or a 5xx keeps the job and answers `code: retry`, and the wizard retries five times and then offers Resume.
  The step forces the status column, so a blocklisted address, or one that left the list you import, always comes over
  Unsubscribed. Transactional, calculated, and global attributes stay behind. `createdAt` becomes Added.
- **Editor boxes go in the sidebar** (since 2026.11.8). In the block editor a meta box with context `normal`
  lands in the collapsed "Meta Boxes" panel under the content, which Pete at U3A read as a different screen
  from the newsletter editor. Event Details and Pro's Scheduled Emails use `side`, with `widefat` inputs, and
  Pro stacks its tables there with `td[data-label]`. Every admin h1 needs `hr.wp-header-end` within two
  lines or core puts notices above the title (`tests/test-admin-ui.php` scans for it).
  Changing a box's context isn't enough: `do_meta_boxes()` re-adds each ID in the user option
  `meta-box-order_<screen>` in its saved area, so anyone who reordered a box while it sat in `normal`
  keeps it there (Pete again on 2026.11.12). `includes/npmp-editor-boxes.php` takes our IDs out of every
  area but `side` on `get_user_option_meta-box-order_npmp_event` and `_npmp_newsletter`. Every new box on
  those screens goes on `npmp_sidebar_box_ids()` (Pro adds its own through the filter of that name).
  Unit `tests/test-editor-box-order.php` scans `includes/` for unlisted boxes, rig `tests/rig/editor-box-order.php`
  reads the areas the block editor gets over HTTP (Pro on and off). The event editor's Email Template box
  (`templates.php`) feeds `npmp_scheduled_emails_pick_template()`, which skips a deleted or trashed template.
- **Every marketing email to a contact ends with `npmp_email_recipient_footer( $email )`** (newsletter
  footer with that reader's unsubscribe link, plus the preferences link) and carries
  `npmp_get_list_unsubscribe_headers()`. Notifications and the digest use it, and Pro's automation engine
  uses it and skips a contact whose status is `unsubscribed` at send time, except on a transactional
  trigger (only a failed payment, see Pro's CLAUDE.md), which gets the address and preferences link instead. Confirmation, unsubscribe,
  receipt, and admin mail stay without it. Unit `tests/test-signup-welcome-emails.php`, rig
  `tests/rig/signup-welcome-emails.php`, Pro rig `tests/rig/automation-footer.php`.
- **Public newsletters are opt-in, one newsletter at a time** (`includes/email-newsletter/archive.php`,
  pure parts in `archive-pure.php`). A newsletter is listed and gets a page at `/newsletter/<id>/<slug>/`
  only when `_npmp_newsletter_status` is `sent` and someone with the send capability ticked the sidebar
  box (meta `_npmp_newsletter_public` = `1`). Every newsletter starts unticked, older ones included. Event
  emails (`_npmp_newsletter_scheduled_event`) stay out of lists unless `event_emails="yes"`. The page renders
  `NPMP_Newsletter_Manager::render_base_content()` (made public for this) with tag defaults, never
  `personalize_content()`, and `npmp_newsletter_archive_scrub()` strips tokens, addresses, and tracking from
  any pasted link. It is noindex (wp_robots and an X-Robots-Tag header) unless Newsletter Settings says
  otherwise, and anything else answers 404. The page shows inside the theme: the main query becomes one fake
  `page` that carries the newsletter's ID and a marker as content, and `npmp_newsletter_archive_filter_content()`
  (the_content at PHP_INT_MAX) swaps in the finished content, built before the query changes so the body passes
  the_content once. That drops comments, share buttons, related posts, and the plugin's own page injections.
  When the theme's template never prints the content, `archive-theme-template.php` sends the standalone page
  (header `X-NPMP-Newsletter-View: standalone`), and the `npmp_newsletter_archive_use_theme` filter forces it.
  A newsletter's featured image (since the release after 2026.11.20) goes in lists (`image`, on by default, events-list
  markup) and on the page. Inside the theme we add nothing, since the fake page carries the newsletter's ID and the theme
  prints its own featured image, as it does for an event. The standalone page prints a `<figure>` and Open Graph tags. The
  email never carries it, as event emails carry an image only where the author puts `[event_image]`. Unit
  `tests/test-newsletter-image.php`, rig `tests/rig/newsletter-image.php`.
  `group="..."` needs Pro (`npmp_newsletter_archive_groups_supported`). Without it a list naming a group stays
  empty. Unit `tests/test-newsletter-archive.php`, rig `tests/rig/newsletter-archive.php` (pretty permalinks,
  site served at its home URL, Twenty Twenty-Five and Twenty Twenty-One installed, run with Pro on and off).
- **Past newsletters from MailPoet and The Newsletter Plugin** (`includes/import/past-newsletters.php`, pure parts in
  `past-newsletters-pure.php`, imported-newsletter guards in `includes/email-newsletter/imported.php`). A box on each importer's
  Approve step (hooks `npmp_import_approve_parts` and `npmp_import_after_migrate`) runs after contacts. Only MailPoet `standard`
  + `sent` + not deleted, and TNP `message` + `sent`, come over, as `npmp_newsletter` posts with status `sent`, `_npmp_import_key`
  `<source>:<id>` (a rerun skips them), no stats, and `_npmp_newsletter_public` unset. MailPoet's stored rendered HTML
  (`sending_queues.newsletter_rendered_body`, cleared after 30 days) wins over the JSON blocks, and the block converter reports which
  newsletters lost formatting. Never run MailPoet or TNP code to render. `npmp_past_nl_sanitize()` strips scripts, forms, pixels, the
  plugins' tracking (restoring the real link from MailPoet's `newsletter_links` or TNP's `nltr` and `/tnp/l/`), and unsubscribe, manage,
  and view-in-browser links, and turns personal tags into `[first_name default="..."]`. An imported newsletter can never send:
  `queue_newsletter()` returns 0, the drain empties its body, and the editor, Send now, and Send later all refuse
  (`npmp_newsletter_is_imported()`). The runner sends the source in the ajax action name (`npmp_past_newsletters_<slug>`), since
  `npmp-tec-import.js` posts only action, nonce, and restart. Pro's `includes/groups/past-newsletters.php` matches list names to existing
  groups and never creates one. Unit `tests/test-past-newsletters.php` and `tests/test-newsletter-public-bulk.php`, rig
  `tests/rig/past-newsletters.php` (real MailPoet 5.45.2 and Newsletter 9.5.7 together, `NPMP_RIG_SINK` set to `tests/rig/smtp-sink.py`'s
  output, Pro on and off). The stub-based `tests/rig/mailpoet-importer.php` overwrites a real MailPoet, so it refuses to run beside one.
- **Donation forms inside an email and prefill** (`includes/payments/npmp-donation-links.php`). `npmp_email_the_content()`
  sets `npmp_email_is_rendering()` for its render, and `npmp_render_donation_form()` then prints a table-based Donate button
  to the donation page (option `npmp_donation_page_id`, else the first published page holding the form, else nothing). The
  link ends in `npmp_donor=[npmp_donor_key]`, added after `esc_url()` because WordPress 7.1's `esc_url()` percent-encodes the
  brackets. A newsletter fills the tag through `npmp_email_recipient_tags` with a signed token (HMAC scoped `donor-prefill|`,
  90 days), and a `wp_mail` filter strips an unfilled tag from plugin mail. Forms prefill only from the logged-in user or a token
  that verifies, never from a bare address, and set `DONOTCACHEPAGE` when a token fills one in. The Payment link gateway
  (`payment_link`, free, option `npmp_payment_links`, up to 5) saves only https templates with no placeholder in the host, and
  swaps the placeholders out around `esc_url_raw()`, which strips braces. Unit `tests/test-donation-links.php`, rig
  `tests/rig/donation-links.php` (set `NPMP_RIG_URL` for the HTTP prefill checks, run with Pro on and off).
- **Meeting ID, passcode, and "Show the meeting link only in emails"** (`includes/npmp-event-meeting.php`, loaded on
  every request). Meta `_npmp_event_meeting_id`, `_npmp_event_passcode`, `_npmp_event_link_email_only` sit beside the
  unchanged `_npmp_event_url`. With the box ticked, we leave all three off the event page, and `npmp_get_event_details()`
  returns them blank unless the caller passes `true`. Until the release after 2026.11.19 we printed the link on no other
  public surface (lists, blocks, calendar views, iCal, REST, oEmbed, feeds, search). The iCal feed now carries it for an
  event that shows it, through `npmp_get_event_details()` without the flag. Print it on any new surface only through
  `npmp_event_meeting_public()`, and never through `npmp_event_meeting_details()`, which adds Pro's group defaults. We fill emails from `npmp_event_meeting_details()` (filter `npmp_event_meeting_details`, where
  Pro adds group defaults), and we take out the whole line of a `[meeting_id]` or `[passcode]` with no value
  (`npmp_scheduled_emails_collapse_empty()`). We mark an event email from a private event with
  `_npmp_newsletter_meeting_private` and never give it a public newsletter page. We added the two lines to the built-in
  Tomorrow body once, only where nobody changed it (option `npmp_scheduled_email_bodies_meeting`). Unit
  `tests/test-event-meeting.php`, rig `tests/rig/meeting-links.php` (run its `before` phase on the released free, then
  the branch, and we compare an old event's page and email byte for byte). After you swap the plugin symlink under
  `php -S`, restart the server, or its workers keep serving the old real path.
- **iCal text and the .ics on event emails** (`includes/npmp-ics.php`, pure, and `includes/npmp-event-ics.php`, both loaded
  on every request). We build each VEVENT for the feed and the email file with `npmp_ics_vevent()`: TEXT escaping, a URI value
  for http and https links alone, and folding at 75 octets without splitting a UTF-8 character (a first for
  the feed). We put the join link in LOCATION after the place, in URL, and in DESCRIPTION with the meeting ID and passcode. For
  the feed we pass only public details, so we keep an email-only event's details and Pro's group defaults out of the feed. We attach `<event-slug>.ics`
  (`METHOD:PUBLISH`, the feed's UID, every detail) to event emails (`_npmp_newsletter_scheduled_event`) and to free's and Pro's
  "Send a test to me" (`npmp_scheduled_emails_render_test()` sets `npmp_event_ics_test_event()`), through the
  `npmp_newsletter_mail_attachments` filter in `NPMP_Newsletter_Manager::send_email()`. We attach it only where
  `npmp_mail_attachments_supported()` answers yes: WordPress's mailer, SMTP, and SES. Pro's SendGrid, Brevo, Mailgun, and
  Postmark senders hand any message with an attachment to WordPress's mailer (`npmp_pro_handle_email()`), and that would move
  the email off the service the site picked, so on those four we send no file. Teach the four senders attachments before you
  add them to the supported list. We write the file to a random folder under `get_temp_dir()` and delete it at shutdown. We give an
  event with no end, or an end not after its start, one hour. A 00:00 start with no end or a 23:59 end is all day
  (`npmp_ics_all_day_span()`, the same rule as the emails' "All day"), and we write it as DATE values with DTEND the day after the
  last day (RFC 5545 3.6.1). Unit
  `tests/test-ics.php`, rig `tests/rig/event-ics.php` (SMTP sink, the feed over HTTP, SendGrid faked, and Pro on and off).
- **Embeds in a newsletter's email** (`includes/email-newsletter/email-embeds.php`). Mail apps show no iframe, so in the email
  we swap each `core/embed` block (a `render_block` filter while `npmp_email_is_rendering()`) and each leftover iframe
  (`npmp_email_embed_swap_iframes()`) for a link: "Watch the video", "View the slides", or "View the embedded content". For a
  YouTube video we add `i.ytimg.com/vi/<id>/hqdefault.jpg` as a linked image. We link the web version when the owner ticked
  the newsletter public (`npmp_newsletter_web_version_url()`), else the source. We render the web version and the email with
  the same `render_base_content()`, so we wrap `npmp_newsletter_archive_body()` in `npmp_newsletter_web_render()` and skip the
  swap inside that wrapper. Unit `tests/test-email-embeds.php`, rig `tests/rig/email-embeds.php` (oEmbed faked, SMTP sink, the page over HTTP).
- **Other plugins' blocks in a newsletter's email** (`includes/email-newsletter/email-plugin-blocks.php`, since 2026.11.23, Pete's "more-plugins" topic). In an email render only, we swap an embedded ONLYOFFICE block, and every
  bare `[onlyoffice]` shortcode, for ONLYOFFICE's own link view through its registered shortcode handler, or print nothing
  when ONLYOFFICE is gone. ONLYOFFICE 2.3.0 reads `documentView` in camelCase and WordPress lowercases shortcode names, so
  a bare shortcode always embeds. We cut a TablePress table (block and `[table]`) to its first page of rows
  (`datatables_paginate_entries` from the block's `parameters` or the shortcode, else the table's saved options, else
  TablePress's default of 10, no cut when `use_datatables` or `datatables_paginate` is off) and add "Showing the first X of
  Y rows." with a web-version link. We turn off TablePress's Edit link in the email with `tablepress_edit_link_below_table`.
  We checked against TablePress 3.4.1. Unit `tests/test-email-plugin-blocks.php`, rig `tests/rig/email-plugin-blocks.php`.
- **Footer `[preferences_url]`** (alias `[subscribe_url]`, Pete's name for it, same release). We fill both with
  `npmp_can_spam_get_preferences_url()`: the preferences page with the reader's signed link, where Pro lists the groups to
  tick. With no preferences page we drop any `<a>` whose href is the tag, and we never fall back to the unsubscribe page.
- **Every footer keeps a way out** (since the release after 2026.11.32). Newsletter Settings saves any footer, an empty
  one included, and Pro's switch turns off "Leave [group] emails" (option `npmp_pro_groups_leave_link`), so a footer with
  no `[unsubscribe_url]`, and no `[preferences_url]` on a site with a preferences page, sent mail with no unsubscribe link.
  `npmp_can_spam_footer_has_opt_out()` checks the saved footer, `npmp_can_spam_shortcode()` then adds an Unsubscribe link
  with the reader's signed link before Pro's links, and the settings screen says so under the footer box. We fill
  `[unsubscribe_url]` only in the footer, so the body never counts, and Pro's leave links never count. Unit
  `tests/test-footer-opt-out.php`, rig `tests/rig/footer-opt-out.php`.
- **We found no way in for us in Event Bridge for ActivityPub** (we read 2.0.0 on 2026-11-16). Its authors list the plugins
  they support in the `private const EVENT_PLUGIN_INTEGRATIONS` in `Event_Bridge_For_ActivityPub\Setup`, with no filter, so
  we can't add an `Integrations\Event_Plugin_Integration` subclass from outside. We could hand ActivityPub's own
  `activitypub_transformer` filter an `npmp_event` transformer built on their internal `Transformer\Event\Event`, but their
  scheduler, reminders, settings, and health check read only that list. Ask upstream for a filter on the list before you
  build anything.
- **Form pages are picked by name and form, never by text** (`includes/npmp-form-pages.php`, since the release after
  2026.11.20). Setup, the preferences lookup, and the email Donate button used to take the first page whose text held
  `[npmp_email_unsubscribe` and friends, so Pete's notes page "Thoughts on u3acommunities hosting" became his unsubscribe
  page. A page counts when `npmp_form_page_is_clear()` says yes: published, its slug or title holds one of the kind's words,
  and it holds the real shortcode (not `[[escaped]]`) or the block. The Donate button still falls back to the oldest page
  holding the real form when no page is named for giving. A one-time repair (`npmp_maybe_repair_form_pages()`, option
  `npmp_form_pages_repaired`) moves a saved unsubscribe or preferences page only when it isn't clear, it mentions the form
  (the old search's only way in), and a clear page exists. Otherwise we create and change nothing, and setup status warns.
  The preferences lookup remembers a miss for an hour (`npmp_prefs_page_lookup`). We clear it with
  `npmp_forget_preferences_page_miss()` on every page save, trash, restore, and delete and on Membership Settings save
  (`tests/test-preferences-page-miss.php`), so a page made after a miss shows up at once. Any new cached miss needs the same clearing.
  We send newsletters as HTML only, with no plain-text part, and the footer URL's `&#038;` decodes to `&` (checked with
  macOS textutil and PHP's `html_entity_decode()`). Pete's `&#038;` likely came from elsewhere, unconfirmed. Unit `tests/test-form-pages.php`, rig `tests/rig/form-pages.php`.
- **Event tags become hashtags** (taxonomy `npmp_event_tag`, flat, no public archive, since the release after 2026.11.20).
  `NPMP_Social_Share_Manager::get_hashtags()` reads the tags (map on `npmp_social_hashtag_taxonomies`, filter
  `npmp_social_hashtags`), and `format_for_network()` hands every network, free and Pro, the text from
  `npmp_social_share_text()` (`includes/social-sharing/hashtags.php`, pure). Hashtags go where the template says
  `{hashtags}`, else on their own line at the end. Within a network's limit the title and link stay, then as many hashtags
  as fit, then the excerpt is cut. Only networks named on `npmp_social_char_limits` get fitted, so a network whose own file
  cuts text needs its limit there (Pro adds Threads). Reddit posts the title only, so it gets none. The visitor share bar's X
  button adds `&hashtags=` on an event's own page. Bluesky needs a tag facet per hashtag (Pro's `npmp_pro_bsky_tag_facets()`).
  Unit `tests/test-social-hashtags.php`, rig `tests/rig/social-hashtags.php` (every network faked, run with Pro on and off).
- **Help links** (`includes/npmp-help-links.php`, since 2026.11.22). One map, `npmp_help_links()`, sends each admin
  screen (a `page` value, `post_type:<type>`, or `taxonomy:<taxonomy>`) to an article at nonprofitmanager.app/help/<slug>/.
  Screens whose title goes through `npmp_admin_page_title()` get a "Help" link beside the title, and every mapped screen gets
  a Nonprofit Manager tab in WordPress's Help panel. Pro's screens sit in the same map. The articles live in the site repo
  (`wordpress/help/articles/`), so rename an article there and change its slug here in the same pass.
  `tests/test-help-links.php` fails on a slug with no article when the site repo is beside this one.
- **PayPal gifts are one-time** (since 2026.11.22). The free PayPal buttons and Pro's PayPal API gateway take no
  frequency: `npmp_get_enabled_frequencies()` maps only Stripe's options, `npmp_ajax_log_donation()` records
  `one_time`, and Payment Settings has no PayPal frequency boxes. Recurring gifts are Stripe only
  (`tests/test-paypal-one-time.php`).
- **We never rate-limit the PayPal logger** (`npmp_ajax_log_donation()`). We post each captured PayPal order from the
  browser once and ignore the answer, so if we refused a post we'd lose a paid gift, and with a per-site cap one abuser could
  block every gift. We refuse only a claim we can't check: no order ID, a malformed one, or no API secret saved. We cap the contact form (`contact_form`, 10 an hour per visitor,
  `contact_form_site`, 100) and Pro's join checkout (`join_checkout`, 10 in 10 minutes per visitor, no site cap) with
  `npmp_rate_limit_allows()`, and you can change or turn off each cap with the `npmp_rate_limit_max` filter. Unit `tests/test-donation-replay.php` (sections 5 and 6),
  `tests/test-contact-form-limits.php`, Pro's `tests/test-join-checkout.php`, rigs `tests/rig/contact-form.php` and Pro's
  `tests/rig/join-limits.php`.
- **We cache the Dashboard's two donation queries for 10 minutes** (`npmp_dashboard_donations_cache_get()` in
  `includes/npmp-dashboard-widgets.php`). We store the rows with the token from option `npmp_dashboard_donations_token`, and
  we change the token at shutdown after any save, status change, or delete of a donation, or any write to its amount,
  currency, frequency, or email meta. If you write donations with raw SQL, you skip those hooks, so call
  `npmp_dashboard_donations_changed()` after the write. Unit `tests/test-dashboard-donation-cache.php`, rig `tests/rig/dashboard-donation-cache.php`.
- **One donation row per gateway transaction** (since the release after 2026.11.25). `log_donation()` reads "is this
  transaction on file?" and writes under `npmp_mail_queue_lock( 'donation_txn_<md5>' )`, and `find_by_transaction_id()`
  asks with `cache_results` off. WordPress keeps a query's result for the rest of a request, so before that a second
  look never saw a row another request wrote in between: six Stripe returns in the same millisecond wrote up to six
  rows, and one PayPal order posted twice 300 ms apart wrote two, each with its own thank-you. A request that waited
  for another one's row gets `false`, so each caller checks `find_by_transaction_id()` before it reports a failure
  and never thanks the donor again. When the lock never frees and no row shows up, we write without the lock, since
  the gateway already has the money. Unit `tests/test-donation-txn-lock.php`, rig `tests/rig/donation-race.php`
  (real processes, run on MySQL and SQLite with Pro on and off).
- **A one-time Stripe gift comes in three ways** (since the release after 2026.11.26): the donor's return
  (`npmp_maybe_finalize_stripe_donation()`), free's webhook (`admin-ajax.php?action=npmp_stripe_webhook`,
  `includes/payments/npmp-stripe-webhook.php`), and Pro's older address. All three go through
  `npmp_stripe_record_checkout_session()`, and we record only a paid payment-mode session with `metadata.gateway=stripe`.
  We read `log_donation()`'s `$created` to learn whether that call wrote the row, and we thank the donor only then, so a
  caller that got the lock after another request wrote the row sends nothing (the PayPal logger checks it too). We load
  the webhook on every request, outside the Donations module, and with Pro we hand every verified event to
  `npmp_stripe_process_event()`. Pro claims each event id once, so we process an event once even when a site has both
  addresses in Stripe. Each Stripe endpoint has its own signing secret, so the Signing Secret box takes several
  (`npmp_stripe_webhook_secrets()`: spaces, commas, or new lines, each starting `whsec_`, and two pasted run together split
  at `whsec_`), and both addresses pass a signature made with any of them. With no secret saved, we answer 503 at the
  webhook, record nothing there, and still record the gift on the donor's return. The dedupe looks at every post status,
  so a gift the owner trashed stays trashed when Stripe sends it again. Unit `tests/test-stripe-webhook.php`, rig
  `tests/rig/stripe-webhook.php` (MySQL and SQLite, Pro on and off, `NPMP_RIG_URL` for the HTTP checks).
- **Two sites on one Stripe account each get the other's events** (fixed the release after 2026.11.26). Stripe sends
  every event on an account to every endpoint, so a second Nonprofit Manager site recorded the first site's gifts,
  added its donors, and thanked them in its own name, and with Pro made members and dues rows from its joins. Every
  session and subscription free and Pro create carries `metadata[npmp_site]`, `npmp_stripe_site_tag()`: 16 hex of
  sha256 of the saved Site Address (option `home`) with the scheme, a leading `www.`, and a trailing slash dropped.
  Never change the formula, or open sessions and live subscriptions stop matching. `npmp_stripe_session_is_this_site()`
  requires a matching tag, and a session from before the tag counts when its `success_url` comes back here. The
  recorder answers `'foreign'` (200, so Stripe stops), the donor's return skips it, Pro's dues handler skips it, and
  Pro's invoice backfill (`npmp_stripe_subscription_is_ours()`) refuses another site's tag. A subscription from before
  the tag carries none, so two sites can still both adopt it there. Rig `tests/rig/stripe-webhook.php` with
  `NPMP_RIG_OTHER_WP` and `NPMP_RIG_OTHER_URL` sends each event to two served sites.
- **WordPress's personal data tools** (`includes/npmp-privacy.php`, loaded on every request, since the release after
  2026.11.29). We add exporters `nonprofit-manager-contact` and `nonprofit-manager-gifts` and eraser `nonprofit-manager`
  to Tools, Export and Erase Personal Data, plus suggested privacy policy text and a card on General Settings. We match
  email with `HEX( LOWER( TRIM( column ) ) ) = HEX( LOWER( %s ) )` on the trimmed address across every post status
  (`NPMP_Privacy_Store::match_email()` in `includes/class-npmp-privacy-store.php`, and Pro's three queries through
  `npmp_pro_privacy_email_sql()`). `TRIM()` finds a row someone wrote straight to the database with a space, and on a
  column `$wpdb->get_col_charset()` calls latin1 (any charset but utf8), both sides go through `CONVERT( ... USING utf8mb4 )`
  first, so é reads the same bytes (review 4, F1). A binary column gets `false` from core and stays on the plain SQL. Every writer of `npmp_email`, `_npmp_donation_email`, the queue and digest
  `email` columns, and Pro's `recipient_email` runs `sanitize_email()`, so no stored row needed rewriting. MySQL lowercases accented capitals on
  both sides (JOSÉ finds josé), and HEX() compares the bytes, since a plain `=` goes through the column's collation and
  `utf8mb4_unicode_520_ci` reads josé@ as jose@, a different mailbox (review 3, L3). PHP compares use `npmp_mb_lower()`. Core's own request
  flow runs `sanitize_email()`, which drops accented letters, so an accented address reaches us only through a direct
  call. An erase deletes the contact, its queue and digest rows, and its opens
  and clicks, keeps each gift with date, amount, currency, and frequency but no name or email (`_npmp_privacy_erased`),
  and NULLs `npmp_payment_log.raw_response`. A published unsubscribed contact stays as email, status, and
  `_npmp_free_import` only (filter `npmp_privacy_keep_unsubscribed`, default true). A kept post (the stub and each gift)
  gets slug `erased-<id>` (WordPress made the slug, and a published post's GUID, from the name, and for a gift the
  email), a GUID of `?p=<id>`, empty excerpt, filtered content, and ping lists, no `_wp_old_slug`, and no revisions,
  autosaves, or comments. Gifts go 100 a page (`NPMP_PRIVACY_PAGE_SIZE`) through an ID-only query, so core calls the
  eraser until `done`: one page took 110 to 292 ms on the MySQL 8 rig with Pro off, on, and unlicensed. Queue and
  tracking deletes run on page 1 only: a non-locking SELECT of the matching IDs (a plain InnoDB read takes no row
  locks), then DELETE by primary key in chunks of 500, so the delete locks only those rows. That SELECT is a full scan
  with no email index, 23.8 ms at 100,004 queue rows on MySQL 8.0.35. We never call Stripe or PayPal, cancel anything,
  or touch WordPress users. Free owns every hold and reads Pro's tables itself, so holds work with Pro on, off,
  unlicensed, old, or never installed. `npmp_privacy_erase_holds_for( $email, $context )` is the one answer: plan
  holds, then filter `npmp_privacy_erase_holds`, which can add reasons but never drop a plan hold (with a filter that
  returned nothing, Pro's eraser blanked an active plan's card while free kept the contact, review 3, L2), then (free's eraser only, and only when nothing else holds) Pro data
  left behind (`pro_leftovers()`: custom fields, groups, automation log or cron, Mailer rows other than a pending
  delete, plans with a payment method), checked every time, Pro's eraser or not. Pro's eraser asks with `'pro'` and
  erases only its automation log on any reason. We escape every reason a filter adds, since core prints messages as
  HTML. A plan row in `npmp_privacy_billing_statuses()` (active, failed, lapsed, paused, not one-time) holds, with one
  message per status: lapsed can mean Stripe still retries, and Resume bills a paused plan again. The message words
  the way out from `npmp_privacy_cancel_reach()` (Pro's `npmp_pro_privacy_cancel_state()`: ready, unlicensed, no_keys,
  or old, else off) and, when Pro's Cancel can't reach Stripe, links the card, where `admin_post_npmp_privacy_mark_plan_cancelled`
  marks one held plan row of a person with an open erase request cancelled (POST, `manage_options`, nonce
  `npmp_privacy_mark_plan_<id>`, a required tick, a JS confirm, and only while the row has the status the admin saw: the form posts `plan_status`,
  `npmp_privacy_mark_refusal()` answers `changed` on a mismatch, and the UPDATE matches that status). The form also posts
  `plan_version` (`npmp_privacy_plan_version()`: status, `failed_attempts`, `next_payment_date`), and the UPDATE matches
  those columns too, so a plan that recovered and lapsed again after the card loaded refuses (review 4, F3). A round trip that
  changes only the status (Stripe's `customer.subscription.updated` writes status alone, say failed, active, failed with no
  paid invoice) still reads the same version. Pro's table has no `updated_at` or row version, so closing that needs a Pro
  schema change. The card and the
  action read every open erase request, 500 rows a page with no cache priming (`open_erase_emails()`), never only the newest
  100. The card finds every request's contacts in one batched query per 500 addresses (`contact_ids_by_email()`) and their
  plans in one read: 0.04 s and 6 queries for 1,000 requests and 20,000 contacts, down from 8.4 s and 1,909 (rig
  `tests/rig/privacy-review-4.php`, review 4, F2).
  Pro's eraser blanks the payment method only on plans `npmp_privacy_plan_can_charge()` calls closed.
  We cancel nothing at Stripe there and log plan, user, time, and old status in `npmp_privacy_plan_overrides`, never
  the address. A gift title is stored empty after an erase: read names through `npmp_donation_donor_name( $title,
  $email, $id )`, which prints "Erased on request". The stub keeps `post_modified` and `_npmp_privacy_erased`. We store
  no consent, confirmation, or unsubscribe date anywhere (`_npmp_signup_confirm` holds no time and goes on confirm).
  Notes export through filter `npmp_privacy_export_notes` (default true), old rows' notes included. The old
  `npmp_members`, `npmp_contacts`, and `npmp_donations` rows export as "Older records", only the columns in
  `NPMP_Privacy_Store::LEGACY_COLUMNS` (never the ID or the signup token). The gift CSV import key (`_npmp_import_key`,
  `csv:r…`) is an unsalted hash of email, date, amount, and currency, and an erase keeps the key. Any new table or meta
  that names a person needs a line in the exporter and the eraser. Unit `tests/test-privacy.php` (fake store), rig
  `tests/rig/privacy.php` (`wp eval-file`, core's AJAX handlers, Pro off, on, and unlicensed through an mu-plugin on
  `npmp_pro_should_load_features`, plus older Pro, newer Pro beside an older free, and no Pro tables). The rig runs many
  requests in one process, so it forgets each eraser's once-a-request memo before each run.
- **The Get started list owns a new owner's first screens** (`includes/npmp-getting-started.php`, pure steps in
  `npmp-getting-started-pure.php`, since the release after 2026.11.32). On a fresh WordPress 7.1.5 install on 2026-12-03
  the wizard and an 11-step tour left the owner with settings links, a Pro notice on every screen, and no public page.
  The wizard's Complete Setup and Skip both set option `npmp_getting_started` to `on`, so a site set up before never sees
  the list. With "Make the pages for me" ticked (the default), the wizard makes a Donate page (a draft until
  `npmp_getting_started_payment_ready()`, and never saved as `npmp_donation_page_id` while a draft, so an email's Donate
  button never links a page visitors can't open), an Events Calendar page (slug `events-calendar`, since `/events/` is the
  event archive), and a Join page, only for ticked parts and only where `npmp_getting_started_existing_pages()` finds
  none. Each holds the shortcode in a Shortcode block, the content the calendar's own "make a page" button writes, so
  the inject filters never add a second form. While the list has a step to do, the post-setup Pro notice and the tour's
  modal and banner wait (`npmp_getting_started_should_show()`), and "Hide this list" (option
  `npmp_getting_started_dismissed`) hands the screen back to them. Unit `tests/test-getting-started.php`, rig
  `tests/rig/getting-started.php` (`wp eval-file`, sets aside the site's own form pages and puts them back).
- **Setup goals and the setup guide sign-up** (since the release after 2026.12.2). The wizard's Step 1 asks what the owner
  wants to do first (`npmp_setup_goal_choices()`: donations, events, members, email, switch), a role, and a list size, all
  optional, and ticks the parts each goal needs. We save them in option `npmp_setup_goals` (not autoloaded, with
  `saved_at`) through `npmp_setup_goals_clean()`. A wizard rerun saves the new answers and keeps the first `saved_at`
  (`npmp_setup_goals_saved_at()`), so the nudge still counts from the first setup. The Get started list puts the picked goals' steps first and shows at most
  4 (`npmp_getting_started_focus()`), folds the rest under "More steps", and counts every step. The switch goal swaps the
  contact step for Switch Plugins. Three days after setup, `npmp_goal_nudge_item()` shows one dismissible notice for the
  first open step of a picked goal, only while the list itself would show (so never beside the Pro notice or the tour),
  never on the Overview or the wizard, and never over the credit ask or the review nudge. The opt-in stays unticked. With
  it ticked, `npmp_subscribe_to_newsletter()` posts only email, goals, role, plugin version, and `source` to
  `NPMP_SETUP_SIGNUP_URL` (nonprofitmanager.app/wp-json/npm/v1/signup, the site repo's `wordpress/mu-plugins/npm-signup.php`),
  and falls back to Listmonk's public endpoint with the address alone only when the route answers an error. Size never
  leaves the site. The site route saves each sign-up in `wp_npm_signups` first and answers success once the row exists,
  even with Listmonk down, then retries hourly from cron for a day, so the plugin never subscribes behind a row the site
  can't see. The route deletes rows 12 months after sign-up. Listmonk's public endpoint takes no attributes, so the
  goals reach Listmonk only once an API user exists. Unit `tests/test-getting-started.php`, `tests/test-marketing-optin.php`,
  `tests/test-setup-wizard-redirect.php`, rig `tests/rig/getting-started.php`.
- **Uninstall keeps everything unless the owner ticks the box** (`uninstall.php`, `includes/npmp-uninstall.php`, since
  the release after 2026.12.6, handoff 162(a)). Option `npmp_delete_data_on_uninstall` (General Settings, default off).
  Ticked, we delete by the `npmp_` prefix: posts with meta, comments, revisions, and term links, taxonomy terms, options,
  transients, queue locks, user meta (on a network only when the main site ticked it), and WP-Cron hooks, plus the
  Membership Manager role and `npmp_manage_members` on every role, and we drop the tables in `npmp_uninstall_tables()`,
  Pro's five included. A new table goes on that list, and on Pro's `npmp_pro_uninstall_tables()` when it's Pro's. Pro has
  no box of its own: its `uninstall.php` reads ours and deletes only Pro's part, since free still holds the contacts.
  Unit `tests/test-uninstall.php` (Pro has its own), rig `tests/rig/uninstall.php` (phases seed, seed2, pro, free, with
  `NPMP_RIG_BOX` 0 and 1, MySQL).
- **Deactivation reasons** (`includes/npmp-deactivation-form.php`, `assets/js/npmp-deactivation.js`, since 2026.12.9). On
  plugins.php, for users with `activate_plugins` only (`npmp_deactivation_form_applies()`), a click on our Deactivate link
  opens a native `<dialog>` with six reasons. Skip sends nothing. Send posts the reason, a note cut to 500 characters, the
  plugin, WordPress, and PHP versions, and the saved setup goals (never role or size) from the owner's browser to
  `NPMP_DEACTIVATION_URL` (the site repo's `wordpress/mu-plugins/npm-deactivation.php`) as a form body with
  `navigator.sendBeacon`, or `fetch` with `keepalive` and a 2-second cap, then goes to the link either way. A form body
  needs no CORS preflight, so keep it that way. No email, site address, user name, or IP-derived data, and the dialog's one
  disclosure sentence and the readme's External Services entry name every field, so change all three together
  (wordpress.org guideline 7). The reason keys match the site route's list, and `tests/test-deactivation-form.php` compares
  them when the site repo sits beside this one. Without JavaScript or `<dialog>` the link deactivates as before. For a rig,
  define `NPMP_DEACTIVATION_URL` in an mu-plugin and point it at the rig's own copy of the site mu-plugin, so a test never
  writes to production (2026-12-13: Send gave a 204 and one row, Skip sent nothing, Esc closed the dialog). Unit
  `tests/test-deactivation-form.php`.
- **Read-only abilities for AI assistants** (`includes/npmp-abilities.php`, since the release after 2026.12.7). On
  WordPress 6.9 and up (the Abilities API) and with option `npmp_ai_abilities` on (General Settings, "AI assistants",
  default off), we register six abilities in category `nonprofit-manager`: `get-overview`, `search-contacts`,
  `get-contact`, `list-donations`, `list-events`, and `get-event`. WordPress's MCP Adapter plugin (0.7.2 checked) hands
  them to MCP clients through its default server's discover and execute tools. We never require the adapter, and on
  WordPress before 6.9 we hook nothing. Every ability is annotated readonly, gated on `npmp_staff_cap()`, caps a page at
  50 rows (`NPMP_ABILITIES_MAX_PER_PAGE`), and rejects unknown input keys. We set both `meta.public` (core 7.x and the
  adapter 0.6 and up) and `meta.mcp.public` (the adapter before 0.6). Event meeting details come from
  `npmp_get_event_details()` without the private flag, so an email-only link stays out. `list-donations` returns
  totals per currency for the whole range from one aggregate query, so an assistant never adds up pages. WordPress
  builds the abilities registry once a request, so the box takes effect on the next request. Never add a write
  ability here: `tests/test-abilities.php` scans the file for write calls. Unit `tests/test-abilities.php`, rig
  `tests/rig/abilities.php` (phases seed, off, enable, on, http with the adapter and an application password, clean).
- The X share uses OAuth 1.0a with HMAC-SHA1 (`includes/social-sharing/networks/x-twitter.php`).
  Never exercised against the live X API.
- **Repeating events** (`includes/npmp-event-repeat.php`, since the release 2026.12.12). Every
  date is its own `npmp_event` post, made when someone first publishes or schedules an event with
  `_npmp_repeat` on it. `_npmp_series_id` links them and locks the pattern, and `_npmp_series_copy`
  marks every date but the first. Rules that are easy to break:
  - **Anything that runs on publish must check `npmp_event_repeat_is_copy()`**: the "new event" email,
    the social share, the weekly digest, and the review milestone already do. Event emails
    (`npmp_scheduled_emails`) run for every date as usual, but a copy's late email always skips
    (`npmp_scheduled_emails_late_mode`), or 12 dates can mail everyone at once.
  - **Write other dates only inside `npmp_event_repeat_quietly()`.** The editor boxes save from
    `$_POST` on every `save_post`, so with the form in place each copy takes the first event's start.
  - A new event setting named `_npmp_*` goes to the copies on its own. A record of what happened to
    one post (sent, shared, imported) doesn't belong on a copy: add its key to
    `npmp_event_repeat_copies_key()`.
  - The block editor's REST request has the boxes' old values, so we make the dates in its second
    request. A REST-only publish gets them from cron (`npmp_event_repeat_resume`) 2 minutes later.
  - ActivityPub (checked in 9.6.0) sends every published post to followers. We set its own "Do not
    federate" meta, `activitypub_content_visibility` = `local`, on each copy before publish.
  - Rig: `tests/rig/event-repeat.php`, with Pro on and off, and with ActivityPub on.
- **A contact's change of address** (`includes/npmp-email-change.php`, since 2026.12.16, Pete at U3A). The form sits on the
  `[npmp_manage_preferences]` page. We email the new address a single-use link (7 days, meta `_npmp_email_change`), only the
  button's POST changes anything, and then we tell the old address. That first email never names the old address, since a
  typo can land with a stranger, and an address already on the list gets the same on-screen answer.
  - `NPMP_Member_Manager::update_member()` calls `npmp_contact_email_moved()` for every change, an administrator's included. We
    store gifts (`_npmp_donation_email`) and queued emails by address, so they move there. Until 2026.12.16 an administrator's edit lost
    the contact's gift history and broke the unsubscribe links in sent emails. Anything new stored by address moves there or
    on `npmp_contact_email_changed`.
  - Old addresses stay in `_npmp_former_email`, one row each. Ask `npmp_contact_by_former_email()` only after a direct
    lookup finds nobody. The privacy tools clear rows by `npmp_contact_former_emails()`.
  - Unit `tests/test-email-change.php`, rig `tests/rig/email-change.php`, with Pro on and off.

## Pending changelog

Changes merged to main since the last release, one line each in the house style. Changelog
entries are written at the bump, never as a version block ahead of it. At the next bump, move the
free lines into that version's `readme.txt` entry and the Pro lines into the licence server's
`version.ts` entry, then empty both lists.

Free (`readme.txt`):

* Fixed Stripe gift dates so a late delivery from Stripe keeps the day your donor paid.

Pro (licence server changelog):

* Fixed recurring gift and one-time dues dates so a late delivery from Stripe keeps the day your donor or member paid.

## Releasing: three systems, always in this order

Free and Pro always ship the same `YYYY.MM.N` version (memory `feedback_npm_version_policy`), and
since 2026-11-12 they go live at the same moment. There is no wait for wordpress.org's six-hour
update hold. What keeps a site from getting Pro before free is the licence server, not a delay: Pro's
updater reports the free version installed and the one wordpress.org offers, and the server hands
back the newest Pro no newer than those that runs beside the installed free (site repo
`src/lib/pro-releases.ts`). Pro N then arrives in the same update run as free N. Every Pro version
stays in R2 as `nonprofit-manager-pro-<version>.zip` and the download link names it, so an upload
never changes bytes the server already advertises. Commit and tag all three repos first, because the
pre-push gate compares all three.

1. **Bump.** The version is `YYYY.MM.N`: the month we ship in, and N restarts at 1 each month. Read
   today's date before you pick it. We shipped 2026.11.32 on 2026-12-02, and Eric corrected it: that
   release should have been 2026.12.1, so the next one is 2026.12.1 (or its month's .1).
   `scripts/check-lockstep.sh` fails a version whose month differs from the month of the commit that
   set it, and an N above 1 with no earlier tag that month (`tests/test-push-gate.php`).
   Free: `Version:` in `nonprofit-manager.php`, `Stable tag:` and a changelog entry in
   `readme.txt` (one short bullet per change, no why, memory `feedback_wporg_changelog_brief`),
   starting from the Pending changelog lines above, then empty that list.
   Pro: `Version:` and `NPMP_PRO_VERSION` in `nonprofit-manager-pro.php`. Site: in
   `src/lib/pro-releases.ts` move the outgoing `CURRENT_` values to the top of
   `PREVIOUS_PRO_RELEASES`, set `CURRENT_VERSION` and `CURRENT_MIN_FREE_VERSION` (Pro's
   `NPMP_PRO_MIN_FREE_VERSION`), and add a changelog entry with a literal version heading in
   `src/pages/api/license/version.ts`.
2. **Commit and tag** `v<version>` in free and Pro.
3. **Sign.** In Pro, `./release.sh v<version> --dry-run` builds from the tag, signs with
   `~/.npm-secrets/release-signing.key` and prints `CURRENT_ZIP_SHA256` and
   `CURRENT_ZIP_SIGNATURE`. Put both in the site's `src/lib/pro-releases.ts`, commit, tag, push all
   three. Don't deploy the site by hand: `pro-leg.sh` deploys it after the upload, so the server never
   lists a version R2 doesn't hold.
4. **Free to wp.org.** `./build.sh`, unzip `dist/nonprofit-manager.zip` into a temp dir,
   `cd ~/wp-svn/nonprofit-manager-svn && svn up`, rsync the unzipped folder into `trunk/` with
   `--delete`, `svn add`/`svn rm` what `svn status` shows, `svn ci trunk` (screenshots and banners
   go in `assets/`). Tag with full URLs:
   `svn cp https://plugins.svn.wordpress.org/nonprofit-manager/trunk https://plugins.svn.wordpress.org/nonprofit-manager/tags/<version>`
   (`^/trunk` fails). Read tags from the server (`svn ls .../tags/`), never the working copy.
5. **Pro and the licence server, right away.** In Pro,
   `nohup scripts/pro-leg.sh <version> <sha256> </dev/null >/dev/null 2>&1 &`. From a Pro worktree, set
   `NPMP_SITE_DIR=~/Code/nonprofit-manager/nonprofit-manager-site` first, since the default path resolves next to
   the Pro folder and fails. It runs
   `./release.sh v<version>` (refuses until free `<version>` is in SVN, uploads the versioned zip,
   reads it back), deploys the licence server from the site's `v<version>` tag, waits for the version
   API to answer `<version>`, refreshes the legacy `-latest.zip`, and runs `./release.sh --verify`.
   Log and status in `~/Library/Logs/npm-release/pro-leg-<version>.{log,status}`. It takes minutes.
   Never under launchd with KeepAlive: on 11-01 that restarted it every 10 seconds after a
   rate-limited download (496 runs, 496 R2 uploads) and used up the comp key's hourly quota, which
   then 429'd CACC's Pro update.
6. **Verify.** `./release.sh --verify` in Pro (uses download slots: 40 an hour per licence key and 120
   per IP, and CACC shares the comp key, so a loop here also blocks CACC's Pro update),
   `scripts/check-lockstep.sh`, `/pricing` 200, a version request with
   `{"free_version":"<previous>"}` answering the previous Pro and one with `"free_offered":"<version>"`
   answering the new one, then on CACC `wp plugin list --skip-update-check`. A briefly stale version
   right after deploy is edge propagation, retry once. Sites see free and Pro together once
   wordpress.org's hold ends (about six hours after the SVN tag), and anyone who updates free by hand
   before then gets the matching Pro at once.
7. **Demo.** Once step 6 passes, from the site repo run `demo/deploy.sh --plugins <version> --reset`,
   then `demo/tests/live-check.sh` (site repo `demo/README.md`). The server pulls free from
   downloads.wordpress.org and Pro from our download route, checks the Pro zip against
   `src/lib/pro-releases.ts`, and reseeds `demo.nonprofitmanager.app`. That download uses one slot of the comp
   key CACC shares. When a release adds a screen or a feature, seed it in the site's `demo/seed.php` and
   add the screen to `live-check.sh` in the same release.

Don't run wp-cli on a site while its auto-updater is installing. The updater rewrites the plugin
folder and any WordPress load in that window drops it from `active_plugins`. If you force an update
by hand, run the updater alone, wait, then `wp plugin list --skip-update-check` and reactivate
anything inactive.

## Writing voice

Every word of prose in this repo follows Eric's voice card at `~/Code/content-toolkit/voice/voice-card.md`. That covers UI copy, emails, docs, release notes, store listings, commit messages, and PR bodies. Point at the card and never paste its rules here, since a copy drifts. Gate short copy with `python3 ~/Code/content-toolkit/scorer/ai_tells.py FILE --profile article|email|social|title|description --brief` (zero blocks, 80 or higher) and long-form with `content-voice FILE` (90 or higher, 85 is the floor).
