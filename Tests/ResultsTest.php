<?php

use PHPUnit\Framework\TestCase;

/**
 * General tests for the results class.
 **/
class ResultsTest extends TestCase
{
    // {{{ resultRow()
    /**
     * @brief result
     *
     * builds a fake result row as returned by the database
     *
     * @param string $content
     * @param string $description
     *
     * @return object
     **/
    protected function resultRow($content = "", $description = "")
    {
        $row = new stdClass();
        $row->url = "http://example.com/";
        $row->title = "a title";
        $row->content = $content;
        $row->description = $description;

        return $row;
    }
    // }}}

    // {{{ testMaxCount()
    public function testMaxCount()
    {
        $results = new \Depage\Search\Results("query", [$this->resultRow()], 42);

        $this->assertSame(42, $results->getMaxCount());
    }
    // }}}
    // {{{ testMaxCountDefaultsToNull()
    public function testMaxCountDefaultsToNull()
    {
        $results = new \Depage\Search\Results("query", [$this->resultRow()]);

        $this->assertNull($results->getMaxCount());
    }
    // }}}

    // {{{ testIteration()
    public function testIteration()
    {
        $rows = [$this->resultRow("first"), $this->resultRow("second")];
        $results = new \Depage\Search\Results("query", $rows);

        $visited = [];
        foreach ($results as $key => $row) {
            $visited[$key] = $row->content;
        }

        $this->assertSame(["first", "second"], $visited);
    }
    // }}}
    // {{{ testCount()
    public function testCount()
    {
        $rows = [$this->resultRow("a"), $this->resultRow("b"), $this->resultRow("c")];

        $this->assertCount(3, new \Depage\Search\Results("query", $rows));
    }
    // }}}
    // {{{ testEmptyResults()
    public function testEmptyResults()
    {
        $results = new \Depage\Search\Results("query", []);

        $this->assertCount(0, $results);
    }
    // }}}

    // {{{ testExcerptFromDescription()
    public function testExcerptFromDescription()
    {
        $results = new \Depage\Search\Results(
            "query",
            [$this->resultRow("the content", "the description")]
        );

        foreach ($results as $row) {
            $this->assertStringContainsString("the description", $row->excerpt);
        }
    }
    // }}}
    // {{{ testExcerptFallsBackToContent()
    public function testExcerptFallsBackToContent()
    {
        $results = new \Depage\Search\Results(
            "query",
            [$this->resultRow("the content", "")]
        );

        foreach ($results as $row) {
            $this->assertStringContainsString("the content", $row->excerpt);
        }
    }
    // }}}
    // {{{ testExcerptMarksSearchWords()
    public function testExcerptMarksSearchWords()
    {
        $results = new \Depage\Search\Results(
            "needle",
            [$this->resultRow("a needle in a haystack")]
        );

        foreach ($results as $row) {
            $this->assertStringContainsString("<b>needle</b>", $row->excerpt);
        }
    }
    // }}}
    // {{{ testExcerptShortensLongContent()
    public function testExcerptShortensLongContent()
    {
        // the excerpt is capped at 200 characters plus the ellipses
        $results = new \Depage\Search\Results(
            "query",
            [$this->resultRow(str_repeat("x", 500))]
        );

        foreach ($results as $row) {
            $this->assertLessThanOrEqual(206, strlen($row->excerpt));
        }
    }
    // }}}
    // {{{ testExcerptIgnoresExtraWhitespaceInQuery()
    public function testExcerptIgnoresExtraWhitespaceInQuery()
    {
        // multiple spaces, newlines and boolean operators must not end up
        // in the marked up excerpt
        $results = new \Depage\Search\Results(
            "  needle\n\n+other  ",
            [$this->resultRow("a needle and other words")]
        );

        foreach ($results as $row) {
            $this->assertStringContainsString("<b>needle</b>", $row->excerpt);
            $this->assertStringNotContainsString("+", $row->excerpt);
        }
    }
    // }}}
}

/* vim:set ft=php sw=4 sts=4 fdm=marker et : */
