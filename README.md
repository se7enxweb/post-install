<!-- 7x fork section -->
# se7enxweb/post-install

**7x fork of [ibexa/post-install](https://github.com/ibexa/post-install) for the Exponential Platform DXP 4.6 line**, maintained by
[7x](https://se7enx.com).

- Composer package `se7enxweb/post-install`. It replaces `ibexa/post-install`, so every package that requires the upstream name installs
  this fork instead.
- It requires 7x packages (`se7enxweb/*`) only, never the upstream `ibexa/*` names.
- Symfony comes from [7x Synergy](https://github.com/se7enxweb/synergy) `~5.4.61`, the 7x continuation of Symfony.
- PHP >=7.4 <8.8.
- Versions continue upstream's numbering with a fourth position: upstream 4.6.33 is followed by 4.6.33.1,
  4.6.33.2 and so on, so a 7x release always sorts above the upstream release it replaces.

```bash
composer require se7enxweb/post-install:^4.6.33.1
```

## Old containers after an update

Without debug, a site starts with the container Symfony built earlier. After an update, that container can call new
classes with old arguments. Then every console command stops, `cache:clear` included.

When `composer update` or `composer install` has changed packages, this plugin renames the cache folder of every
environment without debug, before the scripts of the project run:

    var/cache/prod was built before this update and is now var/cache/prod.before-update-20261231-101500.
    You can remove that folder after the update.

- The folder also holds everything else that lies there, such as compiled templates and cache pools stored in files. This
  is the same content that `cache:clear` renews. Sessions and uploads do not belong below `var/cache`, with one
  exception: see [Stored files in the old folder](#stored-files-in-the-old-folder).
- The next request or command builds a new container. This takes a moment, also after an update that did not concern the
  container.
- A request that is still running can fail once if it needs a part of the old container it has not loaded yet.
- The plugin only renames, it never removes a folder. An update never fails because of it: if the folder cannot be moved
  or `var/cache` is a link, it prints what to do by hand.
- It does not know cache folders outside `var/cache`, and it does not run with `--no-plugins`.

To switch it off, add this to the `composer.json` of the project:

    "extra": {
        "se7enxweb/post-install": {
            "move-old-container": false
        }
    }

### Stored files in the old folder

Our project templates used to set the default file storage of Flysystem (`default_filesystem` in
`config/packages/oneup_flysystem.yaml`) to `%kernel.cache_dir%/flysystem`. The platform does not use it, but the code of
a project can. If the moved folder holds such files, the plugin says so. Then, before you remove the folder:

1. Copy the files, with the name of the folder the plugin printed:

       mkdir -p var/storage/flysystem
       cp -Rpn var/cache/prod.before-update-20261231-101500/flysystem/. var/storage/flysystem/

2. In `config/packages/oneup_flysystem.yaml`, set `location: '%kernel.project_dir%/var/storage/flysystem'`. The user of
   the web server must be able to write there, and Git should ignore the folder.
3. Run `php bin/console cache:clear --env=prod`.

Issues and pull requests: https://github.com/se7enxweb/post-install. The upstream README follows unchanged.

---
<!-- /7x fork section -->

Ibexa Post Install Tool
====================

## COPYRIGHT

Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.

Copyright (C) 1999-2025 Ibexa AS (formerly eZ Systems AS). All rights reserved.

## LICENSE

This source code is available separately under the following licenses:

A - Ibexa Business Use License Agreement (Ibexa BUL), version 2.4 or later versions (as license
terms may be updated from time to time)
Ibexa BUL is granted by having a valid Ibexa DXP (formerly eZ Platform Enterprise) subscription, as
described at: https://www.ibexa.co/product
For the full Ibexa BUL license text, please see:
https://www.ibexa.co/software-information/licenses-and-agreements (latest version applies)

AND

B - GNU General Public License, version 2 Grants an copyleft open source license with ABSOLUTELY NO
WARRANTY. For the full GPL license text, please see:
https://www.gnu.org/licenses/old-licenses/gpl-2.0.html
