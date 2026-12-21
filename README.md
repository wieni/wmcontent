wmcontent
======================

[![Latest Stable Version](https://poser.pugx.org/wieni/wmcontent/v/stable)](https://packagist.org/packages/wieni/wmcontent)
[![Total Downloads](https://poser.pugx.org/wieni/wmcontent/downloads)](https://packagist.org/packages/wieni/wmcontent)
[![License](https://poser.pugx.org/wieni/wmcontent/license)](https://packagist.org/packages/wieni/wmcontent)

> Adds configurable entity containers to entity types (for e.g. paragraphs)

## Why?
In Drupal 7 we noticed a couple of shortcomings with the
[Paragraphs](https://www.drupal.org/project/paragraphs) module (that are
still not solved in Drupal 8 AFAWK).

- **Backend performance improvements**: Paragraphs creates a widget
  within the default entity edit forms. This did not only clutter the
  interface when using > 10 paragraphs, the form itself would regularly
  become too large and break any decent PHP memory setting on
  submitting/saving. This module provides a separate tab for its
  content, instead of mixing it in with the node edit form through
  inline entity forms or similar solutions.
- **Frontend performance improvements**: The _paragraphs_ of an entity
  are loaded separately from the standard entity data, which solves
  memory issues when displaying a lot of entities on a page.
- **UI improvements**: Features like cloning/duplication of paragraphs
  as well as drag and drop sorting of paragraphs become easier when not
  integrated in the default entity edit form.
- **More flexibility**: This module allows multiple lists of paragraphs
  (_containers_) to be attached to entities, where one can limit the
  available entity types and bundles on a per-container basis. This
  allows for e.g. a _Content_ tab and a _Program_ tab for activity/event
  content types.

## Installation

This package requires PHP 8.1 and Drupal 10.0 or higher. It can be
installed using Composer:

```bash
 composer require wieni/wmcontent
```

## How does it work?
### Terminology
- A **container** connects hosts of a certain type to children of a
  certain type.
- A **host** is an entity with containers, e.g. a node with a paragraph
  container. A host can have multiple children per container.
- A **child** is an entity attached to a host through a container, e.g.
  a paragraph. Every entity can only be attached to a single container.

Children and hosts can be entities of any type with a canonical route,
implementing `Drupal\Core\Entity\ContentEntityTypeInterface`.

When updating a child entity, the changed time of the host entity is
updated as well.


### Get started
Before you begin, make sure your user role has the `administer
wmcontent` permission. After that, you can get started by creating a new
container. You can do this by going to
`/admin/config/wmcontent/containers` or by following the _Structure_ >
_WmContent_ > _WmContent Containers_ menu link.

After creating the container, go to the (edit) page of a possible host
entity. A new tab should have appeared with the name of the container
you just created.

Clicking that link brings you to the master form, where you can add
children to and edit/delete/reorder children from this host.

### Displaying children
If you use Display Suite to build your pages, you can use the
_WmContent: Content blocks_ field to display the content of the children
entities on a host.

You can change the way wmcontent containers are rendered by overriding
the `wmcontent` theme implementation.

If you build your pages manually using Twig templates, you can load the
children of a host using `WmContentManagerInterface::getContent`.

### Copying content blocks from another page
Containers with snapshots enabled can also allow copying content blocks
from another page or translation. Turn on _Allow copying content blocks
from another page_ in the container settings. The content blocks
overview then gets a _Copy from another page_ button, and the snapshot
import form gets the same option next to pasting snapshot code.

Editors pick a page (this page by default) and one of its translations
with content blocks, check the preview, and choose whether to keep the
existing content blocks. The blocks are copied into the translation the
editor is on. A snapshot of the copied blocks is saved, so it shows up
in the snapshot overview and log.

Only content blocks with a snapshot builder (a `@SnapshotBuilder`
plugin) can be copied. The others are flagged in the preview and listed
after copying.

## Changelog
All notable changes to this project will be documented in the
[CHANGELOG](CHANGELOG.md) file.

## Security
If you discover any security-related issues, please email
[security@wieni.be](mailto:security@wieni.be) instead of using the issue
tracker.

## License
Distributed under the MIT License. See the [LICENSE](LICENSE.md) file
for more information.
