# Virtual Domains plugins

Virtual Domains discovers enabled Joomla plugins in the `virtualdomains`
group. A plugin can provide domain-editing fields, runtime behavior, or both.
Install and enable plugins through Joomla's extension manager. The bundled
**Virtual Domains - Custom Configuration** plugin must be enabled to edit
custom key/value rows.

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

Core wraps each field in `params.plugins.<plugin-element>` and renders
each fieldset as a tab. Do not define the wrapper in the plugin XML. Joomla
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
and configuring the active domain. Runtime subscribers can use later Joomla
events such as `onAfterRoute` or `onBeforeCompileHead` and access the same
service. Do not rely on receiving `onAfterInitialise` for the current
request: the group is imported during that event. Plugins are not imported
by this mechanism if no domain was resolved.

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
`language_roots`. Imports containing old custom configuration are rejected.
The former `menuid` is also removed. Its nonzero value is retained as a
`home_menuid` in `language_roots`, without overwriting existing homes. If no
root exists, the upgrade creates an entry with an unset root: select the
root manually before using that domain. The upgrade stops before removing
the column if language-root data is invalid or the legacy home cannot be
assigned unambiguously; correct the configuration and retry. Older exports
with a legacy home not represented in their language roots are rejected.

Only install trusted plugins: PHP plugins run with the site's privileges.
The namespace isolates ordinary form fields, not hostile plugin code.
Always validate untrusted input, escape output for its HTML/attribute/URL
context, and avoid storing secrets in exportable settings. Programmatic
model callers must use Joomla's form validation before saving. Keep plugin
element names stable across upgrades to retain their settings.
