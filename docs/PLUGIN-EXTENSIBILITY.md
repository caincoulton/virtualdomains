# Virtual Domains plugins

Virtual Domains discovers enabled Joomla plugins in the `virtualdomains`
group. A plugin can provide domain-editing fields, runtime behavior, or both.
Install and enable plugins through Joomla's extension manager. The bundled
**Virtual Domains - Custom Configuration** plugin must be enabled to edit
custom key/value rows. The bundled **Mail** and **Metadata** plugins are
enabled when first installed to preserve existing overrides. Their enabled
state is retained on subsequent updates; disabling either stops its overrides.
The bundled **Favicons**, **Open Graph** and **Analytics** plugins are
installed disabled. Enable each one explicitly before configuring its
per-domain fields.

Favicons accepts an optional multi-size ICO, SVG, 48 x 48 PNG and 180 x 180
Apple touch PNG. Supply correctly sized files; the plugin does not generate
or resize images. When any icon is configured, it replaces template icons.
With no configured icons, Joomla's normal template behavior is retained.

Open Graph emits Open Graph, Twitter and canonical tags. It uses article
metadata for articles under category menus, then menu metadata. When no
article image is available, it uses the per-domain social image (recommended
1200 x 630), which is configured separately from browser icons. Avoid enabling
other extensions that generate the same tags to prevent conflicts.

Analytics accepts a GTM container ID and/or a standalone GA4 measurement
ID per domain. Configured tags load on HTML pages; an existing consent
solution must manage consent and any required blocking. Do not configure
the same GA4 property both directly and inside GTM, or it may track twice.
GTM's noscript iframe is inserted after the opening body tag. An appropriate
Content Security Policy must permit Google's scripts and iframe.

## Domain fields

Create a standard Joomla plugin with a unique, lowercase element name
containing letters, digits and underscores, beginning with a letter. Include
`forms/domain.xml` in its manifest. Each top-level element must be a named
`fieldset`, with an optional translatable `label`. Its direct children must
be named Joomla `field` elements. Use Joomla subforms for nested data:

```xml
<form>
    <fieldset name="settings" label="PLG_VIRTUALDOMAINS_EXAMPLE_SETTINGS">
        <field name="title" type="text" label="JGLOBAL_TITLE"
               filter="string" required="true" />
    </fieldset>
</form>
```

Fieldset names must be lowercase letters, digits or underscores and start
with a letter. Field names must be unique within the plugin, contain only
letters, digits or underscores, and start with a letter. Standard fieldset
attributes such as `addfieldprefix` and `addruleprefix` are supported.
Translation strings belong in the plugin's Joomla language files.

Core wraps each field in `params.plugins.<plugin-element>` and normally renders
each fieldset as a tab. Fieldsets can share a tab by giving each the same
`tab` identifier and `tablabel` translation key. The identifier follows the
fieldset naming rules and must not match an ungrouped fieldset name in the
same plugin. Grouped fieldsets have legends and default to half-width columns
from the medium breakpoint; ungrouped fieldsets default to full width without
a legend. The first fieldset supplies the tab label.
The Details tab appears first, followed by plugin tabs sorted by their
translated labels. The bundled Custom Configuration plugin's tabs appear last.

Set the optional `columns` attribute on any fieldset to choose its Bootstrap 5
grid classes. Use space-separated `col`, `col-auto` or `col-1` through `col-12`
classes, optionally with a breakpoint (`sm`, `md`, `lg`, `xl` or `xxl`), such as
`col-md`, `col-lg-auto` or `col-xl-3`. Invalid classes are rejected. Classes
apply from their breakpoint upwards, and fieldsets wrap when a row is full.
An ungrouped fieldset with `columns` is placed in a row without adding a legend.
For example:

```xml
<fieldset name="identity" label="Identity" tab="mail" tablabel="Mail"
          columns="col-12 col-md-4 col-xl-3">
    <field name="sender" type="text" label="Sender" />
</fieldset>
<fieldset name="sending" label="Sending" tab="mail" tablabel="Mail"
          columns="col-12 col-md-8 col-xl-9">
    <field name="server" type="text" label="Server" />
</fieldset>
```

Do not define the wrapper in the plugin XML. Joomla
filters and validates the submitted fields using their definitions; define
appropriate filters, rules and defaults. Disabled plugins contribute no
fields, but their saved namespaces are retained. The namespace `plugins`
is reserved for this mechanism. An enabled plugin without a form may be used
for runtime behavior only.

The independently installable [example fixture](../tests/fixtures/example-plugin)
shows a manifest, service provider, subscriber and nested form. It is for
testing, not included in the release package.

## Reading settings

Use the shared service with a domain object already loaded by Virtual
Domains. No additional database query is made:

```php
use VirtualDomains\Service\VirtualDomainsService;

$service = VirtualDomainsService::getInstance();
$domain = $service->getCurrentDomain();
if ($domain !== null) {
    $title = $service->getExtensionConfig($domain, 'example', 'title', '');
    $enabled = $service->getExtensionConfig($domain, 'example', 'options.enabled', false);
    $all = $service->getExtensionConfig($domain, 'example', null, []);
}
```

The API also accepts a different already-loaded domain object. Missing
namespaces or keys return the supplied default, including when a plugin is
disabled. An explicitly stored `null` is returned as `null`. Malformed JSON
or an invalid namespace raises an exception. Values are domain-specific;
there is no inheritance or global-default layer.

The system plugin imports enabled `virtualdomains` plugins after resolving
and configuring the active domain, then dispatches `onVirtualDomainReady`.
Use that event for configuration needed before routing, or later Joomla
events such as `onAfterRoute` or `onBeforeCompileHead`. Do not rely on
receiving `onAfterInitialise` for the current request: the group is imported
during that event. Plugins are not imported by this mechanism if no domain
was resolved.

For domain forms the group is imported before Joomla's
`onContentPrepareForm`, `onContentNormaliseRequestData` and save events.
`onContentPrepareData` is dispatched for loaded domain data. Subscribers
must check the `com_virtualdomains.virtualdomain` context where available.
Use standard Joomla events only when behavior cannot be expressed in XML.

## Compatibility and security

Custom values are stored as a key/value map in `params.plugins.custom`.
`VirtualDomainsHelper::getTemplateCustomConfig()` and
`getTemplateCustomConfigValue()` read this map, including while the plugin
is disabled. Imports and exports retain plugin configuration in `params`.
Enabling the plugin is a manual Joomla administration step after upgrading.
The schema update drops the former `custom_config` and `vdroot_menuid`
columns without migrating their contents; language roots remain in
`language_roots`.
The former `menuid` is also removed. Its nonzero value is retained as a
`home_menuid` in `language_roots`, without overwriting existing homes. If no
root exists, the upgrade creates an entry with an unset root: select the
root manually before using that domain. The upgrade stops before removing
the column if language-root data is invalid or the legacy home cannot be
assigned unambiguously; correct the configuration and retry.

Existing `fromname`, `mailfrom`, `metadesc` and `robots` parameters are
moved to `params.plugins.mail` and `params.plugins.metadata`. Older exports
are migrated on import. Invalid JSON, incompatible plugin namespaces or
conflicting values stop the upgrade rather than overwrite data. Empty identity
settings use Joomla's global values, and an explicit mail-online Yes/No choice
overrides the global setting. With Mailer set to Use Default, all transport
settings come from Joomla, even if saved domain transport settings exist.
Selecting SMTP or Sendmail instead uses the complete domain configuration:
provide a Sendmail path or an SMTP host, port, security and authentication
choice, plus credentials when authentication is enabled. No individual
transport settings are inherited from Joomla. Incomplete selected transport
settings are rejected when saving and at runtime.
SMTP passwords are stored in domain parameters and included in exports:
restrict administrator access and protect exported files accordingly.
The Mail plugin configures mailers created after `onVirtualDomainReady`;
mailers already created earlier in a request keep their previous settings.
The Metadata plugin overrides Joomla's global meta description, robots,
content rights, author meta tag and Joomla version settings. Empty text and
Use Default retain the global values; explicit Show and Hide choices override
them. Joomla's menu or content metadata can still take precedence.

Only install trusted plugins: PHP plugins run with the site's privileges.
The namespace isolates ordinary form fields, not hostile plugin code.
Always validate untrusted input, escape output for its HTML/attribute/URL
context, and avoid storing secrets in exportable settings. Programmatic
model callers must use Joomla's form validation before saving. Keep plugin
element names stable across upgrades to retain their settings.
