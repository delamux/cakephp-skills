<?php
/**
 * @var \App\View\AppView $this
 * @var iterable<\App\Model\Entity\Article> $articles
 */
?>
<h1>Articles</h1>
<table>
    <thead>
        <tr><th>Id</th><th>Title</th><th>Published</th></tr>
    </thead>
    <tbody>
        <?php foreach ($articles as $article) : ?>
        <tr>
            <td><?= $this->Number->format($article->id) ?></td>
            <td><?= $this->Html->link($article->title, ['action' => 'view', $article->id]) ?></td>
            <td><?= h((string)$article->published_at) ?></td>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table>
<?= $this->Paginator->numbers() ?>
