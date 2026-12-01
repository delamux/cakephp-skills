---
name: template-patterns
description: This skill should be used when writing or reviewing a CakePHP 5 template, layout, Element, Cell or Helper, a form ("Form->control"), an escaped value ("h()"), a delete link ("postLink"), a translated string ("__()"), a view block, pagination controls, or when files match templates/**, src/View/**.
---

# Template Patterns

Templates present data; they never fetch it or decide business rules. The layer rule (no queries in templates or Helpers, Cells may call finders) lives in `.claude/skills/guidelines/cakephp-mvc/references/views.md`; this guideline covers how to write the templates themselves. All examples are CakePHP 5.x and PHP 8.2+. For screen design (anatomy, states, tables) see `.claude/skills/ui-ux-patterns/SKILL.md`.

## Non-Negotiable Rules

1. Templates render; no queries, no business rules.
2. Forms are built with the FormHelper, never hand-written inputs.
3. Every echoed value is escaped with `h()` unless a Helper already produced safe markup.
4. Destructive actions are POST links with a confirmation, never a GET link.
5. A fragment is an Element (no data of its own), a Cell (loads its own data) or a Helper (formatting).
6. Every visible string goes through `__()`.
7. Fields added dynamically are unlocked for FormProtection.
8. Pagination controls appear only when there is more than one page.

## 1. Thin templates

A template shows what the controller set. Rules about the domain are computed elsewhere: an Entity virtual field, a Helper, or a view variable set by the controller.

Correct:

```php
<?php /** @var \App\Model\Entity\Order $order */ ?>
<p><?= h($order->status_label) ?></p>
<p><?= $this->Price->cents($order->total) ?></p>
```

Forbidden:

```php
<?php if ($order->total > 10000 && $order->customer->orders_count > 5 && !$order->paid): ?>
    <p>VIP discount pending</p>
<?php endif; ?>
```

Fix: the rule becomes a method or virtual field (`$order->is_vip_discount_pending`) or a Domain class; the template only tests the resulting flag. Presentation branching (show a message when a list is empty) is fine.

## 2. Forms with the FormHelper

`create()` opens the form (and adds the CSRF and FormProtection fields), `control()` renders label, input and error for one field, `button()` renders the submit, `end()` closes the form.

Correct:

```php
<?= $this->Form->create($article) ?>
<fieldset>
    <legend><?= __('Edit article') ?></legend>
    <?= $this->Form->control('title') ?>
    <?= $this->Form->control('status', ['options' => $statuses]) ?>
</fieldset>
<?= $this->Form->button(__('Save')) ?>
<?= $this->Form->end() ?>
```

Forbidden:

```php
<form method="post" action="/articles/edit/<?= $article->id ?>">
    <input type="text" name="title" value="<?= $article->title ?>">
    <input type="submit" value="Save">
</form>
```

Hand-written forms lose CSRF protection, validation errors, escaping and type-based input selection. Option lists (`$statuses`) are set by the controller.

## 3. Escape every value

`h()` on every value that is echoed and not produced by a Helper. Helpers that build markup (`Html`, `Form`, `Number`) escape their own inputs.

Correct:

```php
<h2><?= h($article->title) ?></h2>
<?= $this->Html->link($article->author->name, ['action' => 'view', $article->id]) ?>
```

Arguments passed to Helpers are not wrapped in `h()`: `Html->link()` escapes its title by default, so `h()` there would escape twice.

Forbidden:

```php
<h2><?= $article->title ?></h2>
```

User-entered text printed raw is a stored XSS hole.

## 4. Destructive actions are POST links with confirmation

`postLink()` builds a small form that submits by POST, so the request carries the CSRF token and a crawler or prefetch cannot trigger it. The `confirm` option asks first. Use the controller's `allowMethod(['post', 'delete'])` on the receiving action.

Correct:

```php
<?= $this->Form->postLink(
    __('Delete'),
    ['action' => 'delete', $article->id],
    ['confirm' => __('Delete "{0}"?', $article->title)],
) ?>
```

Forbidden:

```php
<a href="/articles/delete/<?= $article->id ?>">Delete</a>
```

## 5. Element, Cell or Helper

| Need | Use | Why |
|---|---|---|
| Fragment repeated across templates, data passed in | Element (`templates/element/`) | No data of its own |
| Fragment that must load its own data | Cell (`src/View/Cell`) | Calls a finder; see `views.md` |
| Formatting a value or building markup | Helper (`src/View/Helper`) | Reusable presentation logic |

Correct:

```php
<?= $this->element('articles/summary', ['article' => $article]) ?>
<?= $this->cell('RecentArticles', [3]) ?>
<?= $this->Price->cents($product->price) ?>
```

Forbidden: an Element that queries (`fetchTable`, `->find(`) to get its own data. If a fragment needs data the page does not have, it is a Cell. Copy-pasted markup in two templates is the sign that an Element is missing.

## 6. Layouts and view blocks

A layout holds the page frame; a template fills named blocks. `start()`/`end()` capture content into a block, `fetch()` prints it, and `append()` adds to it.

Correct:

```php
<?php // templates/Articles/view.php ?>
<?php $this->assign('title', h($article->title)); ?>
<?php $this->start('sidebar'); ?>
    <?= $this->element('articles/related', ['article' => $article]) ?>
<?php $this->end(); ?>

<?php // templates/layout/default.php ?>
<title><?= $this->fetch('title') ?></title>
<main><?= $this->fetch('content') ?></main>
<aside><?= $this->fetch('sidebar') ?></aside>
```

Forbidden: repeating the page frame (head, navigation, footer) in every template instead of a layout, or building a block with string concatenation in the template.

## 7. Translate visible text

Every string a person reads goes through `__()` (or `__n()` for plurals), including button labels, titles, confirmations and flash text set in templates.

Correct:

```php
<h1><?= __('Orders') ?></h1>
<p><?= __n('{0} item', '{0} items', $count, $count) ?></p>
```

Forbidden:

```php
<h1>Orders</h1>
```

Never concatenate translated fragments; use placeholders (`__('Hello {0}', h($name))`).

## 8. FormProtection and dynamic fields

When FormProtection is enabled, the submitted fields must match the ones the form declared. A field that JavaScript adds, removes or changes at runtime will be rejected unless it is unlocked.

Correct:

```php
<?php
$this->Form->unlockField('attachments');
?>
<?= $this->Form->control('title') ?>
```

Forbidden: adding inputs from script to a protected form and leaving them locked; the request fails with a blackhole error. Unlock only the fields that need it, never the whole form.

## 9. Pagination only when needed

`Paginator->total()` returns the number of pages (`null` when unavailable); `hasPage(2)` tells whether there is a second page.

Correct:

```php
<?php if ($this->Paginator->hasPage(2)): ?>
    <nav>
        <?= $this->Paginator->prev('« ' . __('Previous')) ?>
        <?= $this->Paginator->numbers() ?>
        <?= $this->Paginator->next(__('Next') . ' »') ?>
    </nav>
<?php endif; ?>
```

Forbidden: printing controls and a "Page 1 of 1" counter when all rows fit on one page. An equivalent test is `$this->Paginator->total() > 1`.

## Checklist

- [ ] No queries, no domain rules in the template (see `views.md`).
- [ ] Forms use `create/control/button/end`.
- [ ] Every echoed value is `h()`-escaped or comes from a Helper.
- [ ] Delete and other destructive actions use `postLink` with `confirm`.
- [ ] Repeated fragments are Elements, self-loading fragments are Cells, formatting is a Helper.
- [ ] Layouts and blocks instead of repeated page frames.
- [ ] Every visible string uses `__()`.
- [ ] Dynamic fields are unlocked.
- [ ] Paginator controls are conditional on more than one page.
