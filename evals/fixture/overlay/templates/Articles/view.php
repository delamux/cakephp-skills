<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Article $article
 */
?>
<h1><?= h($article->title) ?></h1>
<p><?= h((string)$article->published_at) ?></p>
<div><?= h((string)$article->body) ?></div>
