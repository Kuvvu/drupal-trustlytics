# Trustlytics Analytics

Adds the cookieless **Trustlytics** web analytics tracking script to the
`<head>` of your Drupal pages without touching Twig templates or theme files.

Most analytics tools just show you numbers. Trustlytics tells you what they mean
and what to do next, in plain sentences. It runs without cookies, local storage,
or fingerprinting (no cookie consent banner needed), complies with **GDPR
(DSGVO)** and the Swiss **FADP (DSG)**, stores all data in the **EU**, and is
built in **Switzerland** by **Kuvvu GmbH**.

For a full description of the module, visit the
[project page](https://www.drupal.org/project/trustlytics) or
[trustlytics.ch](https://www.trustlytics.ch).

Submit bug reports and feature suggestions, or track changes in the
[issue queue](https://www.drupal.org/project/issues/trustlytics).


## Table of contents

- Requirements
- Installation
- Configuration
- Staging and multi-environment setups
- Privacy
- Maintainers


## Requirements

- **Drupal Core:** `^10.3 || ^11`
- **PHP:** `>= 8.1`
- A [Trustlytics](https://www.trustlytics.ch) account to obtain your tracking
  code.

Optional integrations:
- **PHP `intl` extension (`ext-intl`):** Converts internationalized (IDN /
  Umlaut) domains such as `müller.ch` to Punycode automatically.
- **[Content-Security-Policy (`drupal/csp`)](https://www.drupal.org/project/csp):**
  When installed, Trustlytics automatically adds `https://app.trustlytics.ch` to
  `script-src`, `script-src-elem`, and `connect-src` on tracked pages.


## Installation

Install as you would normally install a contributed Drupal module. For further
information, see
[Installing Drupal Modules](https://www.drupal.org/docs/extending-drupal/installing-drupal-modules).

```bash
composer require drupal/trustlytics
drush en trustlytics
```


## Configuration

1. Sign in to your Trustlytics account and copy your tracking snippet under
   **Settings → Tracking code**.
2. In your Drupal administration menu, navigate to
   **Configuration → Web services → Trustlytics**
   (`/admin/config/services/trustlytics`).
3. Paste the complete `<script>` snippet (or your bare domain) into the
   **Trustlytics tracking code** field and click **Save changes**.

Features enabled out of the box:
- **Automatic `<head>` placement:** Outputs
  `<script defer data-domain="your-domain.ch" src="https://app.trustlytics.ch/tl.js"></script>`
  without Drupal JS aggregation or `?v=` query strings.
- **Excludes administration & previews:** Never tracks `/admin/*` pages, node
  add/edit forms, or content previews.
- **Role exclusions:** Excludes `administrator` and `content_editor` roles by
  default so internal team visits do not skew your reports, while still counting
  logged-in customers (`authenticated`). Customize excluded roles anytime on the
  settings page.
- **Cache-friendly:** Attaches `config:trustlytics.settings`, `route.name`,
  and `user.roles` cacheability metadata so changes take effect immediately
  without manual cache rebuilds.
- **Multilingual UI:** All user-facing strings are translatable via
  [localize.drupal.org](https://localize.drupal.org/translate/projects/trustlytics).


## Staging and multi-environment setups

To pause tracking on local development or staging environments without changing
exported YAML configuration, add the following override to `settings.local.php`:

```php
$config['trustlytics.settings']['enabled'] = FALSE;
```


## Privacy

This module never sends any data from your Drupal server to Trustlytics (no
phone-home). It only outputs the tracking script tag on public frontend pages.
The script counts visits in the browser without cookies, consent banners, or
personal visitor data. All analytics data is hosted in the EU and belongs 100%
to you.

- **Service:** Trustlytics (a product of Kuvvu GmbH, Switzerland)
- **Tracker URL:** `https://app.trustlytics.ch/tl.js`
- **Website:** https://www.trustlytics.ch
- **Privacy Policy (EN):** https://www.trustlytics.ch/en/privacy-policy.html
- **Privacy Policy (DE):** https://www.trustlytics.ch/datenschutz.html
- **Privacy Policy (FR):** https://www.trustlytics.ch/fr/protection-des-donnes.html
- **Privacy Policy (IT):** https://www.trustlytics.ch/it/informativa-sulla-privacy.html


## Maintainers

- Sandro Bertschinger - [trustlytics](https://www.drupal.org/u/trustlytics)
  (Kuvvu GmbH — [trustlytics.ch](https://www.trustlytics.ch))
