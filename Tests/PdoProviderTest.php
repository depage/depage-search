<?php

use PHPUnit\Framework\TestCase;

/**
 * Tests for the database search provider.
 *
 * The provider talks to a mysql FULLTEXT index, so every test here needs a
 * real database and skips itself when none is reachable, which keeps the
 * suite runnable on a machine without mysql. In CI the skip is turned into
 * a failure by depage_test_require_database().
 *
 * Each test works on its own url prefix and clears it afterwards, so the
 * tests do not depend on each other and leave nothing behind.
 **/
class PdoProviderTest extends TestCase
{
    protected ?\Depage\Db\Pdo $pdo = null;

    protected ?\Depage\Search\Providers\Pdo $provider = null;

    /**
     * url prefix used by the running test
     **/
    protected string $prefix = '';

    // {{{ setUp()
    protected function setUp(): void
    {
        $this->pdo = depage_test_pdo('search_test_');

        if ($this->pdo === null) {
            depage_test_require_database();
            $this->markTestSkipped('no test database available');
        }

        \Depage\Search\Indexer::updateSchema($this->pdo);

        // a unique prefix keeps the tests independent of each other, even
        // though the FULLTEXT index is shared
        $this->prefix = '/t' . uniqid() . '/';

        $this->provider = new \Depage\Search\Providers\Pdo($this->pdo);
    }
    // }}}
    // {{{ tearDown()
    protected function tearDown(): void
    {
        // remove() deletes a single url, so the test documents are deleted
        // with one query each. The provider has no bulk delete, which is
        // why this goes through the pdo wrapper directly.
        if ($this->pdo !== null) {
            $query = $this->pdo->prepare(
                "DELETE FROM {$this->pdo->prefix}_search WHERE url LIKE :url"
            );
            $query->execute(['url' => $this->prefix . '%']);
        }

        $this->provider = null;
        $this->prefix = '';
    }
    // }}}
    // {{{ add()
    /**
     * indexes one document below the test url prefix
     *
     * The timestamps are formatted strings, which is what Indexer passes;
     * the provider writes them straight into datetime columns.
     **/
    protected function add(string $url, string $title, string $content = '', string $published = 'now'): void
    {
        $published = $published === 'now'
            ? (new \DateTimeImmutable())->format('Y-m-d H:i:s')
            : (new \DateTimeImmutable($published))->format('Y-m-d H:i:s');

        $now = (new \DateTimeImmutable())->format('Y-m-d H:i:s');

        $this->provider->add(
            $this->prefix . $url,
            $title,
            'a description of ' . $title,
            $title,
            $content === '' ? $title : $content,
            $now,
            $published,
        );
    }
    // }}}

    // {{{ testAddAndQuery()
    public function testAddAndQuery()
    {
        $this->add('one.html', 'the quick brown fox');

        $results = $this->provider->query('fox', 0, 20);

        $this->assertCount(1, $results);
        $this->assertStringEndsWith('/one.html', $results[0]->url);
        $this->assertEquals('the quick brown fox', $results[0]->title);
    }
    // }}}
    // {{{ testQueryNothing()
    public function testQueryNothing()
    {
        $this->add('one.html', 'the quick brown fox');

        $this->assertSame([], $this->provider->query('zebra crossing'));
    }
    // }}}
    // {{{ testAddTwiceUpdates()
    public function testAddTwiceUpdates()
    {
        $this->add('one.html', 'the first title');
        $this->add('one.html', 'the second title');

        $results = $this->provider->query('second');

        // add() is an upsert, so the url must appear exactly once
        $this->assertCount(1, $results);
        $this->assertEquals('the second title', $results[0]->title);
    }
    // }}}
    // {{{ testRemove()
    public function testRemove()
    {
        $this->add('one.html', 'the quick brown fox');

        $this->provider->remove($this->prefix . 'one.html');

        $this->assertSame([], $this->provider->query('fox', 0, 20));
    }
    // }}}
    // {{{ testSetUrlFilter()
    public function testSetUrlFilter()
    {
        $this->add('one.html', 'needle in the filtered branch');
        $this->add('two.html', 'needle in the other branch');

        $this->provider->setUrlFilter($this->prefix . 'one');

        $results = $this->provider->query('needle');

        $this->assertCount(1, $results);
        $this->assertStringEndsWith('/one.html', $results[0]->url);
    }
    // }}}
    // {{{ testQueryCount()
    public function testQueryCount()
    {
        $this->add('one.html', 'the countable word');
        $this->add('two.html', 'the countable word again');
        $this->add('three.html', 'an unrelated document');

        $this->assertEquals(2, $this->provider->queryCount('countable'));
    }
    // }}}
    // {{{ testQueryCountRespectsTheUrlFilter()
    public function testQueryCountRespectsTheUrlFilter()
    {
        $this->add('one.html', 'the countable word');
        $this->add('two.html', 'the countable word again');

        $this->provider->setUrlFilter($this->prefix . 'one');

        $this->assertEquals(1, $this->provider->queryCount('countable'));
    }
    // }}}
    // {{{ testPaging()
    public function testPaging()
    {
        for ($i = 0; $i < 5; ++$i) {
            $this->add("page-$i.html", 'the paginated word');
        }

        $this->assertEquals(5, $this->provider->queryCount('paginated'));

        $first = $this->provider->query('paginated', 0, 2);
        $second = $this->provider->query('paginated', 2, 2);

        $this->assertCount(2, $first);
        $this->assertCount(2, $second);

        // the two pages must not overlap
        $urls = array_merge(array_map(fn ($r) => $r->url, $first), array_map(fn ($r) => $r->url, $second));

        $this->assertCount(4, array_unique($urls));
    }
    // }}}
    // {{{ testModes()
    /**
     * Every mode the provider advertises must be accepted by query().
     *
     * $modes is public and the cms passes it straight through, so a mode
     * that the query does not know about breaks the caller.
     **/
    public function testModes()
    {
        $this->add('one.html', 'the mode test word');

        foreach ($this->provider->modes as $mode) {
            $results = $this->provider->query('mode', 0, 20, $mode);

            $this->assertIsArray($results, "the mode $mode did not return a result set");
        }
    }
    // }}}
    // {{{ testUnknownModeFallsBackToTheDefault()
    public function testUnknownModeFallsBackToTheDefault()
    {
        $this->add('one.html', 'the fallback word');

        $results = $this->provider->query('fallback', 0, 20, 'there-is-no-such-mode');

        // an unknown mode is not in the by-relevance and by-date branches,
        // so the default ordering applies
        $this->assertCount(1, $results);
    }
    // }}}
    // {{{ testBooleanMode()
    public function testBooleanMode()
    {
        $this->add('one.html', 'searchable term');

        // the provider is configured for IN BOOLEAN MODE, where * is the
        // wildcard and a bare word without operators still matches
        $this->assertCount(1, $this->provider->query('searchable'));
        $this->assertCount(1, $this->provider->query('searchable*'));
    }
    // }}}
    // {{{ testResultsAreOrdered()
    public function testResultsAreOrdered()
    {
        // a document that repeats the search term scores higher than one that
        // contains it once
        $this->add('strong.html', 'rare', 'the common word, the common word, the common word');
        $this->add('weak.html', 'other', 'the common word once');

        $results = $this->provider->query('common', 0, 20, 'by-relevance');

        $this->assertNotEmpty($results);
        $this->assertStringEndsWith('/strong.html', $results[0]->url);
    }
    // }}}
    // {{{ testModeByDate()
    public function testModeByDate()
    {
        $this->add('older.html', 'the dated word', '', '2020-01-01');
        $this->add('newer.html', 'the dated word', '', '2024-01-01');

        $results = $this->provider->query('dated', 0, 20, 'by-date');

        $this->assertCount(2, $results);
        $this->assertStringEndsWith('/newer.html', $results[0]->url);
    }
    // }}}
    // {{{ testUpdateSchemaIsIdempotent()
    public function testUpdateSchemaIsIdempotent()
    {
        // updateSchema() runs on every deploy, so running it twice must not
        // fail
        \Depage\Search\Indexer::updateSchema($this->pdo);
        \Depage\Search\Indexer::updateSchema($this->pdo);

        $this->addToAssertionCount(1);
    }
    // }}}
    // {{{ testSchemaHasTheFulltextIndexes()
    public function testSchemaHasTheFulltextIndexes()
    {
        // the 1.2.0 migration splits the fulltext index into contentP1
        // (title, headlines) and contentP2 (description, content), which is
        // what the two relevance scores match against. A fulltext index has
        // one information_schema row per column, so the names are deduped
        // before comparing.
        $query = $this->pdo->prepare(
            "SELECT DISTINCT INDEX_NAME
            FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE()
                AND TABLE_NAME = :table
                AND INDEX_NAME IN ('contentP1', 'contentP2')"
        );
        $query->execute(['table' => $this->pdo->prefix . '_search']);

        $indexes = [];

        while ($row = $query->fetchObject()) {
            $indexes[] = $row->INDEX_NAME;
        }

        sort($indexes);

        $this->assertSame(['contentP1', 'contentP2'], $indexes);
    }
    // }}}
    // {{{ testIndexerFeedsTheProvider()
    public function testIndexerFeedsTheProvider()
    {
        // Indexer extracts the title and content from a page and hands them
        // to the provider, which is the contract the cms relies on.
        // index($url) cannot be used here because it refetches the page over
        // http, so the extraction result is passed through add() the same way
        // Indexer::index() does.
        $indexer = new \Depage\Search\Indexer($this->pdo);

        $html = '<html><head>'
            . '<base href="http://example.com/">'
            . '<title>the indexer word</title>'
            . '<meta name="description" content="indexed through the indexer">'
            . '</head><body><main><h1>a headline</h1></main></body></html>';

        $indexer->loadXml($html, $this->prefix . 'indexed.html');

        $now = (new \DateTimeImmutable())->format('Y-m-d H:i:s');

        $this->provider->add(
            $this->prefix . 'indexed.html',
            $indexer->getTitle(),
            $indexer->getDescription(),
            $indexer->getHeadlines(),
            $indexer->getContent(),
            $now,
            $now,
        );

        $results = $this->provider->query('indexer');

        $this->assertNotEmpty($results, 'the text the indexer extracted is not searchable');
        $this->assertEquals('the indexer word', $results[0]->title);
    }
    // }}}
}

/* vim:set ft=php sw=4 sts=4 fdm=marker et : */