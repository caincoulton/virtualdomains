# Virtual Domains 2.x

## Overview

Virtual Domains allows multiple independent websites to be hosted within a single Joomla installation while maintaining clear separation between sites, templates, navigation structures, languages, and shared resources.

Virtual Domains 2.x is a complete architectural overhaul of the original Virtual Domains system.

While existing installations can technically be upgraded, most sites will require menu restructuring to take full advantage of the new architecture. The upgrade process should be viewed as a migration rather than a simple version update.

The primary goal of the redesign is:

> Define site boundaries and allow Joomla to handle everything else.

Where possible, Virtual Domains now relies on Joomla's native routing, language handling, ACL, templates, menu management, and associations rather than duplicating or overriding them.

---

# Why Virtual Domains Exists

Joomla is capable of serving multiple domains from a single installation, but it has no native concept of:

- Site boundaries
- Domain-specific templates
- Domain-specific configuration
- Shared resources across multiple sites
- Independent navigation trees within a shared Joomla instance

Virtual Domains introduces these concepts while remaining as Joomla-native as possible.

Examples:

```text
example-one.com
example-two.com
example-three.com
```

can all run from the same Joomla installation while having:

- Different templates
- Different menu trees
- Different home pages
- Different content
- Different site settings

while still sharing:

- Extensions
- Users
- Articles
- Media
- Infrastructure

---

# Core Philosophy

Virtual Domains 2.x follows a simple rule:

> If Joomla already has a native solution, Virtual Domains should use it.

Examples:

| Feature | Owner |
|----------|----------|
| Routing Boundaries | Virtual Domains |
| Domain Mapping | Virtual Domains |
| Site Configuration | Virtual Domains |
| Templates | Virtual Domains |
| Languages | Joomla |
| ACL | Joomla |
| Menu Associations | Joomla |
| Component Access | Joomla |
| Categories | Joomla |

This principle dramatically simplifies both configuration and maintenance.

---

# Site Boundaries

The fundamental concept in Virtual Domains 2.x is the Site Boundary.

Every page belongs to one of three locations:

```text
Inside Current Site
Inside Global Resources
Outside Site Boundary
```

Requests are processed according to:

```text
Current Site
    ↓
Current Site Tree
    ↓
Global Resources
    ↓
404
```

This replaces several legacy features from previous versions.

---

# Infrastructure Menu Types

Virtual Domains introduces several special menu item types.

These menu items exist for structure and configuration purposes only.

They do not appear in generated URLs.

## Virtual Domain Root

```text
VD Root
```

Defines the root boundary of a Virtual Domain.

Each domain has one or more Virtual Domain Roots, configured with a home
menu item for each root. The Joomla language on each root selects the
corresponding tree; a single-language root may use "All" (`*`).

Example:

```text
VD Root
├─ Home
├─ About
└─ Contact
```

Responsibilities:

- Defines site ownership
- Defines routing boundary
- Defines site scope
- Associates menu trees with a Virtual Domain

---

## Language-specific roots

Multilingual domains use a separate VD Root and home for each language.
The roots may be in different Joomla menus. Joomla's Language Filter and
associations handle language switching and prefixes such as:

```text
/mi/
```

remain Joomla's responsibility.

Virtual Domains does not implement custom language routing.

---

## Virtual Menu Container

```text
VD Container
```

Defines a navigation grouping container.

A Virtual Menu Container does not affect routing, ownership, or language behaviour.

Its purpose is to organise alternate menu structures.

Typical uses:

```text
Footer Menu
Utility Menu
Account Menu
Mobile Navigation
```

Example:

```text
VD Container
├─ About (Alias)
├─ Contact (Alias)
└─ Facebook (External URL)
```

Responsibilities:

- Alternative navigation structures
- Aliases
- External URLs
- Menu-only organisation

Not intended for primary content.

---

## Virtual Domain Global

```text
VD Global
```

Defines globally accessible resources.

Child items are available from every Virtual Domain.

Example:

```text
VD Global
├─ Image Service
├─ File Service
└─ API Endpoint
```

Used for:

- Shared downloads
- Image processing
- APIs
- Shared services

Global items are exempt from site boundary restrictions.

---

# URL Behaviour

Infrastructure nodes are hidden from URLs.

The following:

```text
VD Root
└─ About
   └─ History
```

becomes:

```text
/about/history.html
```

not:

```text
/root/about/history.html
```

Likewise:

```text
VD Global
└─ Image
```

becomes:

```text
/ image /...
```

not:

```text
/virtual-global/image/...
```

---

# Recommended Menu Structures

## Single Language Site

```text
VD Root
├─ Home
├─ About
├─ News
└─ Contact
```

---

## Multilingual Site

```text
English menu
└─ VD Root (en-GB)
   ├─ Home
   └─ About

French menu
└─ VD Root (fr-FR)
   ├─ Home
   └─ About
```

Language switching should be implemented using Joomla associations.

---

## Site With Footer Navigation

```text
VD Root
├─ Home
├─ About
├─ News
│
└─ VD Container
    ├─ About (Alias)
    ├─ Contact (Alias)
    └─ Privacy (Alias)
```

---

## Shared Services

```text
VD Global
├─ Image Processor
├─ Downloads
└─ API Endpoint
```

Accessible across all sites.

---

# Site Configuration

Each Virtual Domain may define custom site configuration values.

These are stored as key/value pairs on the domain record.

Each configured root must be a published site VD Root, with a published
homepage beneath that root. Invalid or missing menu items and malformed
root configuration are reported as configuration errors.

A selected domain template style uses the style's Joomla parameters and
overrides the site's default template. Select "Use Default" to remove the
domain override.

Examples:

```text
gtm_id
google_maps_key
facebook_pixel
contact_email
region_name
```

Useful when multiple domains share a template but require different configuration.

Example:

```text
Site A
└─ GTM-AAAAAAA

Site B
└─ GTM-BBBBBBB
```

Both sites may use the same template while exposing different values.

Enable the **Virtual Domains - Custom Configuration** plugin to edit these
values. Existing values and helper consumers continue to work while the
plugin is disabled. Domain configuration plugins are documented in
[Plugin extensibility](docs/PLUGIN-EXTENSIBILITY.md).

The bundled **Virtual Domains - Mail** and **Virtual Domains - Metadata**
plugins apply per-domain mail and metadata overrides. Existing settings are
migrated on upgrade. The plugins are enabled on first installation and retain
their enabled state on updates. SMTP passwords are stored with domain settings
and included in configuration exports; protect those files.

Template configuration values can be accessed using:

```php
VirtualDomainsHelper::getTemplateCustomConfig();
```

or:

```php
VirtualDomainsHelper::getTemplateCustomConfigValue('gtm_id');
```

Virtual Domains does not inject these values into:

```php
$_REQUEST
$GLOBALS
```

or Joomla configuration objects.

Configuration is explicitly accessed through the provided helper methods.

To link to a menu item owned by another configured domain, use
`VirtualDomainsHelper::getCrossDomainLink($menuItemId)`. It returns a
protocol-relative URL using the target domain and language. Global items
use a local route. Missing, unpublished or ambiguously owned targets raise
an exception.

---

# Removed Legacy Features

Several features from previous versions have been intentionally removed.

## Menu Filtering

Removed.

Replaced by:

```text
Site Boundaries
```

---

## Component Filtering

Removed.

Replaced by:

```text
Site Boundaries
```

and standard Joomla access control.

---

## View-Level Inheritance

Removed.

Use Joomla ACL.

---

## Home Item Translation Mapping

Removed.

Use Joomla Language Associations.

---

## Runtime Parameter Injection

Removed.

Use Site Configuration values through:

```php
VirtualDomainsHelper::getTemplateCustomConfig()
```

or:

```php
VirtualDomainsHelper::getTemplateCustomConfigValue()
```

---

# Importing and exporting domain configuration

Administrators with component administrator permission can choose **Tools**
from the Virtual Domains list to access import and export. Export before
uninstalling, then reinstall the package and import the JSON file. For a
different Joomla site,
create matching published menu roots and homes (same menu type, path and
language) and matching site template styles (same template and title) first.
Existing domains are not overwritten; a conflict or missing/ambiguous reference
rejects the entire import. Hostnames and published states are retained.
The domain table must use InnoDB so a failed import can be rolled back; back up
and convert legacy tables if necessary.
For a development site with different hostnames, edit the exported JSON
`domain` values before import; use hostnames without a scheme or path. Set a
record's `state` to `0` to import it unpublished.

The file includes site settings and custom values that may be sensitive.
Review it before sharing and store it securely. It is not a full Joomla backup:
menus, content, templates, users and server configuration are not included.
The maximum transfer file size is 2 MB.

---

# Isolated DDEV regression tests

For test coverage and detailed procedures, see [Testing](docs/TESTING.md).

The test project uses its own DDEV containers and database. It requires Docker,
DDEV, npm, `curl`, `unzip`, `zip`, `rsync`, `shasum`, OpenSSL and PHP on the host. The
first run downloads checksum-pinned Joomla 5.4.3 and its French language package.

```sh
bash tests/setup-ddev.sh
npm test
```

The setup creates two single-language domains and one English/French domain,
with separate Joomla menus, homes, articles, aliases, a language switcher and
global HTML pages. The runner builds and reinstalls the Virtual Domains package
from the current source each time. It installs Composer dependencies if they
are missing. Requests verify the DDEV HTTPS certificate. PHPUnit options can
be passed after `npm test --`.

For a clean-install regression check, run:

```sh
npm run test:clean
```

This requires the initial setup above. It verifies the cached Joomla archive,
builds the current package, installs a separate Joomla site using a random
database-table prefix, and tests package installation, domain creation,
uninstallation and reinstallation. It does not reset the existing fixture or
delete the DDEV project. The temporary site and its prefixed tables are removed
on success or failure; if database cleanup fails, the command reports the
directory and prefix to remove manually. A failed DDEV file sync preserves the
directory where possible for manual cleanup. An interrupted or forcibly
terminated process may also leave files or tables behind. Do not run this
command concurrently with another package build or regression run, since they
share the package ZIP.

To run the PHPUnit regression suite against the configured Joomla 4, 5 and 6
releases:

```sh
npm run test:matrix
npm run test:matrix -- 4 6  # Selected major versions only
```

Each release runs in a separate temporary DDEV project using its configured PHP
version. The projects and their temporary files are removed after the run;
cleanup errors are reported and preserve the affected directory for inspection.
The existing Joomla 5.4.3 fixture is not reset.

To run the separate clean installation, removal and reinstallation checks
against the configured releases:

```sh
npm run test:clean:matrix
npm run test:clean:matrix -- 4 6  # Selected major versions only
```

The version-independent clean-runner safety checks run with `npm test`. The
clean-install matrix uses the existing DDEV project and its PHP version,
and caches checksum-verified Joomla archives in `tests/.runtime/`. It does not
run the full regression suite.

To add or update a release, edit `tests/joomla-releases.tsv`. Each tab-separated
row contains, in order: Joomla major version, full version, Joomla archive
SHA-256, official Joomla archive URL, French language pack SHA-256, official
French language pack URL, and DDEV PHP version. Each major must appear only
once. Make sure the existing DDEV project's PHP version also supports any
release tested by the clean-install matrix.

The fixture site is disposable and intended for local use only. The test
administrator password is randomly generated and not retained. The Joomla
files and generated packages are ignored under `tests/.runtime/`.

Fresh installations start with an empty domain list. Create and configure a
domain after setting up its menu root and home. Uninstalling the component
deletes its domain records; back up the database first if they may be needed.

To discard the **isolated** project and its database and recreate the fixture:

```sh
ddev delete vd-regression --omit-snapshot --yes --clean-containers=false
rm -rf tests/.runtime
bash tests/setup-ddev.sh
```

These commands delete the `vd-regression` database and generated test files;
they do not delete the repository or another DDEV project. Use the same reset
if setup is interrupted or fixture definitions change. Stop the test containers
with `ddev stop` from this repository.

The optional external-site tests in `tests/ArchitectureInvariantsTest.php` can
be run with `vendor/bin/phpunit tests/ArchitectureInvariantsTest.php` after
setting `VD_SINGLE_HOST`, `VD_SINGLE_ROOT_ALIAS`, `VD_OTHER_HOST`,
`VD_OTHER_ROOT_ALIAS`, `VD_MULTI_HOST`, `VD_MULTI_ROOT_ALIASES` (comma
separated), `VD_SECONDARY_PREFIX`, `VD_GLOBAL_PATH`, `VD_GLOBAL_MARKER` and
`VD_INFRASTRUCTURE_ALIASES` (comma separated). They are not part of the
isolated DDEV suite.

---

# Joomla updates and releases

The package registers a Joomla update site pointing to the latest stable
GitHub release. Joomla 4, 5 and 6 administrators can check for it under
**System > Update > Extensions**. The update replaces the package's
component, library and plugin together. Back up the site before updating and
review the migration notes below.

An installation using the old update URL must first install a current package
manually; that installation registers the new URL. Until the first release
containing both assets below is published, the new update URL is unavailable.
The repository and release assets must be public and reachable by Joomla.
On Joomla 4, also disable the old Virtual Domains entry under **System >
Manage > Update Sites** if it still points to the former `feature/joomla-4`
URL; Joomla 4 retains the old entry when the new one is registered.

To publish a stable release:

1. Increase the package version in `pkg_virtualdomains.xml` beyond the
   installed and previously published versions. Update extension versions as appropriate,
   run the regression tests, and commit the changes.
2. Create and push a matching tag in the form `vMAJOR.MINOR.PATCH`. From a
   clean checkout of that tagged commit, run
   `npm run package:release -- vMAJOR.MINOR.PATCH`. The tag must match the
   package manifest; prerelease tags are not supported.
3. Create a draft GitHub release for that tag and upload both
   `dist/pkg_virtualdomains-MAJOR.MINOR.PATCH.zip` and `dist/vd-update.xml`.
   Publish it as the latest stable release only after both uploads succeed.
   Do not rename the assets. The XML links to the ZIP for that specific tag.

Only the latest stable release is advertised. Before publishing a release
that drops support for a Joomla major version, plan a separate update feed
for older installations; they cannot discover previous releases through the
latest-release URL. Update the target-platform expression in
`scripts/generate-update.php` and its tests when supported versions change.

---

# Migration Notes

Existing Virtual Domains installations can be upgraded.

However, menu restructuring will often be required.

The largest changes are:

### Previous versions

```text
Flat Site Structure
Menu Filtering
Component Filtering
Translation Mapping
```

### Virtual Domains 2.x

```text
VD Root
VD Container
VD Global
```

Administrators should review menu structures after upgrading and reorganize content into the recommended hierarchy.

---

# Maintaining administrator help

The domain list and edit screen use Joomla's component Help button. The
installed guides are `com_virtualdomains/admin/help/<language-tag>/index.html`;
Joomla selects the administrator language and falls back to `en-GB` when a
translation is missing. English, German and Bulgarian are included.

Edit the HTML files directly and keep the same section IDs across languages.
When functionality changes, update the English guide and each translation
together; if a translation cannot be maintained, remove its `index.html` so
Joomla falls back to the current English guide rather than showing stale
instructions. To add a language, translate the English page into a directory
named for the Joomla language tag. The shared `guide.css` is relative to each
language directory. The component manifest packages the entire help folder.

---

# Design Principles

Virtual Domains 2.x is built around the following principles:

1. A site is a boundary.
2. Joomla owns languages.
3. Joomla owns ACL.
4. Joomla owns menu associations.
5. Infrastructure nodes are invisible in URLs.
6. Shared resources belong in VD Global.
7. Navigation structures belong in VD Containers.
8. Each language tree belongs beneath its configured VD Root.
9. Site-specific configuration belongs on the Virtual Domain record.
10. If Joomla already solves a problem natively, Virtual Domains should not replace it.

Following these rules produces simpler configurations, cleaner routing, and a significantly smaller maintenance burden than previous versions.