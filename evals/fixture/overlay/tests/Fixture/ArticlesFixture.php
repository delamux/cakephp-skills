<?php
declare(strict_types=1);

namespace App\Test\Fixture;

use Cake\TestSuite\Fixture\TestFixture;

class ArticlesFixture extends TestFixture
{
    public string $table = 'articles';

    public array $records = [
        [
            'id' => 1,
            'title' => 'Published article',
            'body' => 'Visible to everyone.',
            'published_at' => '2020-01-01 10:00:00',
            'created' => '2020-01-01 09:00:00',
            'modified' => '2020-01-01 09:00:00',
        ],
        [
            'id' => 2,
            'title' => 'Unpublished article',
            'body' => 'Still a draft.',
            'published_at' => null,
            'created' => '2020-02-01 09:00:00',
            'modified' => '2020-02-01 09:00:00',
        ],
        [
            'id' => 3,
            'title' => 'Future article',
            'body' => 'Scheduled for later.',
            'published_at' => '2099-01-01 10:00:00',
            'created' => '2020-03-01 09:00:00',
            'modified' => '2020-03-01 09:00:00',
        ],
    ];
}
