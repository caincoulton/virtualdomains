# Virtual Domains Migration Guide

This guide describes how to migrate an existing Virtual Domains installation to the current Joomla 5/6 architecture.

## Overview

The current Virtual Domains architecture removes much of the custom routing and configuration previously required and instead relies on Joomla's native functionality wherever possible.

Key changes:

* Site boundaries are enforced via VD Root menu items.
- Global resources can be shared across sites using VD Global menu item containers.
- Virtual Language nodes replace domain-level language configuration.
- Route generation and parsing are language-aware.
- Infrastructure menu items are hidden from public URLs.

---

# Before You Begin

Before migrating:

- Backup both the database and menu structure.
- Upgrade Virtual Domains to the latest version.
- Verify that Joomla multilingual support is correctly configured if multilingual sites are used.

---

# Site Boundaries

Every Virtual Domain must have a single VD Root menu item.

Example:

```text
VD Root
├─ Home
├─ About
└─ Contact
```

The VD Root defines the boundary of the site.

All pages belonging to the site must exist beneath this node.

Pages outside the VD Root are inaccessible to the Virtual Domain unless placed under a VD Global node.

---

# Multilingual Sites

## Create VD Language Nodes

A multilingual site should place all language-specific content beneath VD Language menu items.

Example:

```text
VD Root
├─ VD Language (en-GB)
│   ├─ Home
│   ├─ About
│   └─ Contact
│
└─ VD Language (mi-NZ)
    ├─ Kāinga
    ├─ Mō Mātou
    └─ Whakapā Mai
```

## Configure the Joomla Language

Set the Joomla Language field on the VD Language menu item.

Example:

```text
VD Language (English)
Language = en-GB

VD Language (Māori)
Language = mi-NZ
```

The domain language parameter is no longer required.

---

# Remove Legacy Domain Language Configuration

Previous versions stored a language in the domain configuration.

This is no longer used.

Remove:

```text
Domain → Language
```

Language is now determined entirely by:

```text
VD Language Menu Item
    +
Joomla Language Filter
```

---

# Menu Containers

VD Container menu items allow existing menu items to appear within a local navigation structure without affecting their public URLs.

A common use case is grouping pages for navigation purposes while keeping those pages in their canonical location within the site hierarchy.

Example:

```text
VD Root
├─ Home
├─ About
│   ├─ Staff
│   ├─ Board
│   └─ History
├─ Contact
├─ Terms & Conditions
├─ Privacy Policy
│
├─ VD Container (About Menu)
│   ├─ Staff (Alias → About/Staff)
│   ├─ Board (Alias → About/Board)
│   └─ History (Alias → About/History)
│
└─ VD Container (Footer Menu)
    ├─ Contact (Alias → Contact)
    ├─ Terms & Conditions (Alias → Terms & Conditions)
    └─ Privacy Policy (Alias → Privacy Policy)
```

Generated URLs:

```text
/about/staff
/about/board
/about/history

/contact
/terms-conditions
/privacy-policy
```

The VD Container and its alias structure do not appear in generated URLs.

This allows the same content to be presented in multiple navigation structures without creating duplicate routes or duplicate content.

Common uses include:

- Section navigation menus.
- Sidebar menus.
- Footer menus.
- Landing-page navigation.
- Site-wide utility navigation.

VD Container nodes exist solely for navigation and are always hidden from public URLs.

---

# Global Content

Use VD Global menu items to expose content across multiple domains.

Example:

```text
VD Global
├─ Shared File Generator
├─ Shared Image Optimizer
└─ API endpoint
```

Generated URLs do not contain the VD Global alias.

---

# URL Structure

Internal Joomla menu paths may contain infrastructure nodes:

```text
example-site/en-gb/about/history
```

Public URLs automatically hide infrastructure nodes:

```text
about/history
```

or:

```text
mi/mo-matou/history
```

The following node types are hidden:

- VD Root
- VD Language
- VD Container
- VD Global
