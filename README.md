# Emmie Connector

A WordPress plugin that connects an organisation's website to [Emmie](https://emmie.nl), the care-management
platform. It puts Emmie's introduction form (kennismakingsformulier) on the site: `[emmie_kennismaking]`, which Emmie's
own script draws into the page. A visitor's answers become a new client in the organisation's own Emmie. Since 2.0.0
the plugin has no form of its own; `[wp2emmie_form]`, the shortcode of its former intake form, shows the same form.
The label Veilig vastgelegd shows with `[emmie_label]`, a block, or a tick for the footer (EMMIE-4869).
Once the connection code checks out, the plugin creates a page `/kennismaken` with the form.

The organisation enters its Emmie API address and a connection code (koppelcode) under *Settings › Emmie Connector*. Emmie shows both
under *Instellingen › Instroom*.

The plugin is maintained by Emmie B.V. This repository is its source; `readme.txt` is the description the plugin
directory of WordPress.org shows.

## Requirements

- PHP 8.0 or higher
- An organisation on Emmie, and someone there with access to Instroom to make the connection code

## Development

```sh
composer install      # the coding standards (PHPCS with WPCS and PHPCompatibilityWP)
composer lint         # php -l on every PHP file
composer phpcs        # the WordPress Coding Standards, as CI runs them
```

CI runs on every pull request: `php -l` on the lowest and the highest supported PHP version, and PHPCS with the
ruleset in `phpcs.xml.dist`.

### A local WordPress against a local Emmie

`docker-compose.test.yml` starts WordPress on <http://localhost:8080> with this directory mounted as the plugin.
The steps to point it at a local Emmie are in the comment at the top of that file.

```sh
docker compose -f docker-compose.test.yml up -d
docker compose -f docker-compose.test.yml down -v
```

## Files

| File | What it does |
|---|---|
| `emmie-connector.php` | Plugin header, activation, the clean-up after an update, the setup redirect and the clean-up on deactivation |
| `admin-settings.php` | The settings page and the check of the connection code against Emmie |
| `booking-form.php` | The two shortcodes, which load Emmie's form |
| `class-wp2emmie-data-encryption.php` | Encrypts the connection code at rest with the site's own keys |
| `label.php` | The label Veilig vastgelegd: the shortcode, the block and the footer, and the question to Emmie whether it is on |
| `assets/js/label-block.js` | The label in the block editor |
| `functions.php` | The Emmie address, logging of failed HTTP calls and the privacy statement link |
| `languages/` | Source of the Dutch translation, to import on translate.wordpress.org. Not shipped with the plugin |

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).

## Releasing

A tag publishes a version to the plugin directory of WordPress.org; nobody uses SVN by hand.

1. Raise `Version` in the header of `emmie-connector.php` and `Stable tag` in `readme.txt` to the same number, and add
   the changes to the changelog in `readme.txt`.
2. Merge that to `main`. To see what the tag will publish, run *Deploy to WordPress.org* by hand on `main`
   (`gh workflow run deploy.yml --ref main`): run by hand it is always a dry run, which lists the files for SVN and
   commits nothing.
3. Tag it: `git tag v1.4.1 && git push origin v1.4.1`. The workflow checks that the tag, `Stable tag` and the header
   agree, and publishes.

The workflow publishes as `emmieapp` and needs the repository secret `SVN_PASSWORD` (the password of that account on
WordPress.org). Without it the run skips the deploy and shows a warning. Icon, banner and screenshots for the plugin
page go in `.wordpress-org/` and are published along with a release.
