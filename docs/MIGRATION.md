# Virtual Domains Migration Guide

This guide describes how to migrate an existing Virtual Domains installation to the current Joomla 5/6 architecture.

## Overview

The current Virtual Domains architecture removes much of the custom routing and configuration previously required and instead relies on Joomla's native functionality wherever possible.

Key changes:

* Site boundaries are enforced via VD Root menu items.
- Global resources can be shared across sites using VD Global menu item containers.
- Domains configure one or more language-specific VD Roots and their homes.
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

Every Virtual Domain must configure at least one VD Root and its home menu
item. A multilingual domain configures a root and home for each language.

Example:

```text
VD Root
├─ Home
├─ About
└─ Contact
```

The configured VD Roots together define the boundary of the site.

All pages belonging to the site must exist beneath one of these roots.

Pages outside the configured roots are inaccessible to the Virtual Domain unless placed under a VD Global node.

---

# Multilingual Sites

## Create language-specific roots

A multilingual site places each language-specific content tree beneath its
own VD Root. Roots can live in separate Joomla menus.

Example:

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

## Configure the Joomla Language

Set the Joomla Language field on each VD Root menu item, then add a
root/home pair for each language in the domain's configuration.

Example:

```text
VD Root (English)
Language = en-GB

VD Root (French)
Language = fr-FR
```

For a single-language site, the root may use the Joomla "All" language.
Joomla's Language Filter is responsible for language prefixes.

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
example-site/about/history
```

Public URLs automatically hide infrastructure nodes:

```text
about/history
```

or:

```text
fr/about/history
```

The following node types are hidden:

- VD Root
- VD Container
- VD Global
