# Regression testing

Run commands from the repository root. The tests use disposable local Joomla
sites; do not point the DDEV fixture at a production database.

## Prerequisites and setup

Install Docker, DDEV, npm, PHP, `curl`, `unzip`, `zip`, `rsync`, `shasum`
and OpenSSL. Docker must be running, and the machine needs network access to
download Joomla, its French language pack and, if missing, Composer
dependencies. DDEV HTTPS certificates must be trusted: the HTTP tests verify
TLS certificates.

Create the default fixture once:

```sh
bash tests/setup-ddev.sh
```

This installs checksum-pinned Joomla 5.4.3 into the `vd-regression` DDEV
project. It creates two single-language domains and an English/French domain,
with menus, articles, aliases, a language switcher and shared pages. The
administrator password is randomly generated and not retained. The site,
downloaded archives and generated packages are stored in `tests/.runtime/`.

## Commands

| Command | What it runs |
| --- | --- |
| `npm test` | Clean-runner safety checks and the PHPUnit suite on the default fixture. |
| `npm run test:matrix` | The PHPUnit suite on each configured Joomla version, in separate temporary DDEV projects. |
| `npm run test:clean` | Package install, plugin integration, Joomla updater, uninstall and reinstall checks on a fresh default-version Joomla site. |
| `npm run test:clean:matrix` | The same clean-install checks for each configured Joomla version. |

For a complete local regression pass across all configured versions, run:

```sh
bash tests/setup-ddev.sh  # Once, or after resetting the default fixture
npm test
npm run test:matrix
npm run test:clean:matrix
```

The matrix commands accept major versions to restrict the run:

```sh
npm run test:matrix -- 4 6
npm run test:clean:matrix -- 4 6
```

`npm test` rebuilds and reinstalls the package on the default fixture, then
passes any additional arguments to PHPUnit. For example:

```sh
npm test -- --filter testLanguageRootsAreIsolated
```

The full matrix runs PHPUnit directly; it does not run the clean-runner safety
checks or the clean-install lifecycle checks. Run those separately as shown
above. The clean-install matrix uses the default DDEV project's PHP version;
the full matrix uses the PHP version configured for each release.

## Test coverage

The PHPUnit suite in [`tests/isolated/`](../tests/isolated/) includes:

- **Site routing and boundaries:** domain and language isolation; expected
  homes, pages and aliases; rejected cross-domain pages and menu IDs; clean
  menu and article links; hidden infrastructure paths; and shared pages.
  Sitemap-style `Route::link('site', ...)` calls also cover VD Root,
  VD Container and VD Global menu items through the component router.
- **Multilingual behavior:** English and French homes, language-specific
  menus, switcher links and cross-domain links to the correct language.
- **Site configuration:** valid and invalid menu roots, current-domain menu
  items, published cross-domain link targets, and template-style settings.
- **Plugin configuration:** discovery, form validation, namespace isolation,
  custom configuration storage, disable/re-enable preservation and runtime access.
- **Administration and help:** domain and home field options, saving template
  overrides, component help buttons, localized help and English fallback.
- **Database installation and migration:** a fresh schema can save a domain;
  installer SQL creates and removes tables; two legacy schema variants migrate
  their domain data; and subsequent schema updates are not applied twice. The
  migration test constructs representative legacy tables and invokes Joomla's
  schema updater; it is not an end-to-end upgrade of a complete legacy site.
  It also checks migration of legacy home IDs into language roots and rejects
  malformed or ambiguous roots before removing the old column.

### Individual PHPUnit cases

The suite currently has 45 cases: 32 test methods, with data-provider entries
counted separately. The cases below run on each version in the full matrix.

#### Administration, schema and help (10 cases)

In [`AdminFieldTest.php`](../tests/isolated/AdminFieldTest.php):

1. `testDomainTransferAdministratorForms` - checks Tools access, toolbar order and the separate export and import forms using a temporary administrator account.
2. `testDomainTransferRemapsReferencesAndRejectsConflicts` - checks portable menu and template references, configuration preservation and atomic rejection of conflicts.
3. `testHomeOptionsComeFromTheSelectedRoot` - limits home options to the selected menu root.
4. `testDomainSelectorWorksWithNoDomains` - renders the domain selector when no domains exist.
5. `testSavingTheDefaultStyleRemovesThePreviousOverride` - clears the previous template override.
6. `testFreshSchemaCanSaveADomain` - saves a domain and its roots using the fresh schema.
7. `testInstallerCreatesFreshSchemaAndUpgradesLegacyData` (original legacy schema) - checks fresh installation, removal and migration without a legacy root column.
8. `testInstallerCreatesFreshSchemaAndUpgradesLegacyData` (legacy schema with root) - checks the same operations with a legacy root column and retained root data.
9. `testPackagedHelpUsesTheAdministratorLanguageAndFallsBackToEnglish` - checks packaged translations, fallback and guide sections.
10. `testDomainViewsProvideJoomlaComponentHelp` - checks the component help button on both administrator views.

#### Routing and site architecture (23 cases)

In [`ArchitectureTest.php`](../tests/isolated/ArchitectureTest.php),
`testVisibleUrlsResolveToTheExpectedContent` has ten cases. Each checks that
the URL returns HTTP 200 and the expected content:

1. Single-language Alpha home.
2. Second-domain Beta home.
3. Multilingual English home.
4. Multilingual French home.
5. Alpha page below a container.
6. Deeply nested Alpha page.
7. Beta page.
8. Multilingual English page.
9. Multilingual French page.
10. Alpha menu alias.

The following are nine further cases:

11. `testAnotherDomainsPageAndItemidAreRejected` - rejects another domain's page and menu IDs.
12. `testLanguageRootsAreIsolated` - rejects an English page under the French root.
13. `testInternalMenuLinkResolvesAndCleanUrlWorks` - checks the internal menu link and clean page URL.
14. `testInfrastructurePathsAreNotPublicRoutes` - rejects a URL exposing internal menu structure.
15. `testContentAliasMatchingAnotherDomainsRootIsPreserved` - keeps a valid content alias that matches another domain's root.
16. `testGeneratedMenuLinksAreCleanAndResolve` - checks generated links and hides infrastructure segments.
17. `testLanguageSwitcherProducesValidHomeLinks` - checks English and French home links and the default-language redirect.
18. `testMenusRenderForEachLanguage` - checks the English and French menus and page links.
19. `testCategoryBlogLinksToAnArticle` - checks that a category blog links to its article.

`testGlobalChildrenAreAvailableOnEveryDomain` checks both shared HTML pages in
four separate cases:

20. Alpha domain.
21. Beta domain.
22. Multilingual domain, default language.
23. Multilingual domain, secondary language.

#### Site helpers and configuration (9 cases)

In [`SiteHelperTest.php`](../tests/isolated/SiteHelperTest.php):

1. `testCurrentMenuItemsUseTheCurrentDomainsConfiguredHome` - selects menu items for the current domain.
2. `testInvalidRootConfigurationsAreRejected` - rejects malformed or inconsistent root configurations.
3. `testCrossDomainLinkRejectsAnUnpublishedOwner` - refuses links to an unpublished domain.
4. `testCrossDomainOwnerIsDeterminedByRootNotMenuType` - identifies the target domain by its root.
5. `testCrossDomainLinksUseTheTargetRootAndLanguage` - checks target URLs, content, language and restored domain context.
6. `testDomainTemplateUsesTheSelectedStylesParameters` - applies the selected template style and rejects an unavailable style.
7. `testMissingSiteStructureFailsDuringInitialisation` - reports an incomplete domain configuration.
8. `testExtensionConfigReadsNamespacesAndNestedValues` - reads isolated nested settings and defaults.
9. `testExtensionConfigRejectsInvalidStoredData` - rejects malformed plugin configuration.

#### Domain plugins (1 case)

In [`PluginExtensionTest.php`](../tests/isolated/PluginExtensionTest.php):

1. `testEnabledPluginsProvideValidatedIsolatedConfiguration` - installs an independent plugin and checks discovery, form validation, custom-value storage, isolated saves, disabled settings, re-enabling and runtime access.

#### Release metadata (2 cases)

In [`ReleaseTest.php`](../tests/isolated/ReleaseTest.php):

1. `testGeneratedUpdateFeedMatchesThePackage` - checks package identity, version, download URL and Joomla version targeting.
2. `testMismatchedAndPrereleaseTagsAreRejected` - rejects release tags that do not match the manifest or are not stable.

The clean-install checks build the current package, install it on a fresh
Joomla site with a random table prefix, remove it and reinstall it. They check
extension registrations, current and legacy table presence, schema version,
an initially empty domain list and saving a domain. They also export the
domain before uninstalling and import it after reinstalling. Before removal,
Joomla discovers and installs the current package as an update using a local
test feed, retaining the domain and registering the published update-site URL.
This tests Joomla's updater but does not publish to or download from GitHub.
The clean-install checks also run the plugin integration case on each selected
Joomla version. Its HTTP runtime assertion runs on the default fixture only.

The version-independent safety checks use mocked commands to exercise
clean-runner cleanup, existing-prefix protection, extraction failure and
cleanup or file-sync failure. They also check that the existing fixture is
preserved.

## Release matrix

[`tests/joomla-releases.tsv`](../tests/joomla-releases.tsv) currently lists
Joomla 4.4.14, 5.4.12 and 6.2.2. To add or update a version, add or edit one
tab-separated row with these columns, in order:

1. Joomla major version, unique in the file.
2. Full Joomla version.
3. Joomla full-package SHA-256 and official download URL.
4. Matching French language pack SHA-256 and official download URL.
5. PHP version for the full-matrix DDEV project.

Archives are verified against their configured checksums. Ensure the default
DDEV project's PHP version also supports any release used by the clean matrix.

## Cleanup and troubleshooting

The full matrix creates randomly named DDEV projects and removes each project
and its temporary files after the run. If ownership or cleanup cannot be
verified, it reports the project or directory to inspect instead of deleting
it. The clean-install tests use temporary sites and prefixed database tables
inside the default project; cleanup failures report what needs attention.
Interrupted or forcibly terminated runs can leave temporary resources behind.
This includes the temporary `vd-transfer-` administrator used by the
authenticated form test; check the disposable fixture's users if a run is
forcibly interrupted. An interrupted updater test can also leave its
`vd-update-*.xml` and `vd-update-*.zip` files in the fixture's `media` folder.

Do not run the clean-install tests concurrently with another package build or
default-fixture regression run: they share the generated package ZIP. The
default fixture is not reset by either matrix. For reset commands and their
destructive scope, see the [README](../README.md#isolated-ddev-regression-tests).

## Optional external-site checks

[`ArchitectureInvariantsTest.php`](../tests/ArchitectureInvariantsTest.php)
tests a separately configured running site over HTTPS. It is not part of the
isolated DDEV suite or either matrix. Set `VD_SINGLE_HOST`,
`VD_SINGLE_ROOT_ALIAS`, `VD_OTHER_HOST`, `VD_OTHER_ROOT_ALIAS`,
`VD_MULTI_HOST`, `VD_MULTI_ROOT_ALIASES` (comma-separated),
`VD_SECONDARY_PREFIX`, `VD_GLOBAL_PATH`, `VD_GLOBAL_MARKER` and
`VD_INFRASTRUCTURE_ALIASES` (comma-separated), then run:

```sh
vendor/bin/phpunit tests/ArchitectureInvariantsTest.php
```

Tests that need an unset environment value are skipped. These checks sample
public links and verify boundaries, routing, multilingual behavior and shared
pages on the configured sites.
