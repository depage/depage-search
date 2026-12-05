<?php

use PHPUnit\Framework\TestCase;

/**
 * Tests for the indexer class.
 **/
class IndexerTest extends TestCase
{
    // {{{ html()
    /**
     * @brief html
     *
     * builds a minimal page with a base element, so that relative links and
     * image sources can be resolved
     *
     * @param string $body
     *
     * @return string
     **/
    protected function html(string $body): string
    {
        return '<html><head>'
            . '<base href="http://example.com/sub/dir/">'
            . '<title>a title</title>'
            . '<meta name="description" content="a description">'
            . '</head><body><main>' . $body . '</main></body></html>';
    }
    // }}}

    // {{{ testConstructWithoutDatabase()
    public function testConstructWithoutDatabase()
    {
        $indexer = new \Depage\Search\Indexer();

        $this->assertInstanceOf(\Depage\Search\Indexer::class, $indexer);
    }
    // }}}

    // {{{ testLoadXmlReturnsSelf()
    public function testLoadXmlReturnsSelf()
    {
        $indexer = new \Depage\Search\Indexer();

        $result = $indexer->loadXml($this->html("<h1>a headline</h1>"), "http://example.com/sub/dir/page.html");

        $this->assertSame($indexer, $result);
    }
    // }}}

    // {{{ testLoadXmlAcceptsDomDocument()
    public function testLoadXmlAcceptsDomDocument()
    {
        $doc = new \DOMDocument();

        // the warning about the html5 <main> element is expected here
        $oldErrorHandler = set_error_handler(function () {});
        $useInternalErrors = libxml_use_internal_errors(true);
        $doc->loadHTML($this->html("<h1>a headline</h1>"));
        libxml_clear_errors();
        libxml_use_internal_errors($useInternalErrors);
        restore_error_handler();

        $indexer = new \Depage\Search\Indexer();
        $indexer->loadXml($doc);

        $this->assertSame("a headline", $indexer->getHeadlines());
    }
    // }}}

    // {{{ testLoadXmlRejectsOtherTypes()
    public function testLoadXmlRejectsOtherTypes()
    {
        $indexer = new \Depage\Search\Indexer();

        $this->expectException(\InvalidArgumentException::class);
        $indexer->loadXml(42);
    }
    // }}}

    // {{{ testGetTitle()
    public function testGetTitle()
    {
        $indexer = new \Depage\Search\Indexer();
        $indexer->loadXml($this->html(""));

        $this->assertSame("a title", $indexer->getTitle());
    }
    // }}}

    // {{{ testGetTitlePrefersOgTitle()
    public function testGetTitlePrefersOgTitle()
    {
        $html = str_replace(
            "</head>",
            '<meta property="og:title" content="an og title"></head>',
            $this->html("")
        );

        $indexer = new \Depage\Search\Indexer();
        $indexer->loadXml($html);

        $this->assertSame("an og title", $indexer->getTitle());
    }
    // }}}

    // {{{ testGetDescription()
    public function testGetDescription()
    {
        $indexer = new \Depage\Search\Indexer();
        $indexer->loadXml($this->html(""));

        $this->assertSame("a description", $indexer->getDescription());
    }
    // }}}

    // {{{ testGetContent()
    public function testGetContent()
    {
        $indexer = new \Depage\Search\Indexer();
        $indexer->loadXml($this->html("<p>some text</p>"));

        $this->assertSame("some text", $indexer->getContent());
    }
    // }}}

    // {{{ testGetContentStripsPhpTags()
    public function testGetContentStripsPhpTags()
    {
        $indexer = new \Depage\Search\Indexer();
        $indexer->loadXml($this->html("<p>text <?php echo \$a; ?> more</p>"));

        $this->assertStringNotContainsString("<?php", $indexer->getContent());
        $this->assertStringContainsString("text", $indexer->getContent());
        $this->assertStringContainsString("more", $indexer->getContent());
    }
    // }}}

    // {{{ testGetImagesAreAbsolute()
    public function testGetImagesAreAbsolute()
    {
        $indexer = new \Depage\Search\Indexer();
        $indexer->loadXml($this->html('<img src="../img/pic.png">'), "http://example.com/sub/dir/page.html");

        // "../img" is resolved against the base url "http://example.com/sub/dir/"
        $this->assertSame(["http://example.com/sub/img/pic.png"], $indexer->getImages());
    }
    // }}}

    // {{{ testGetImagesFromPictureSource()
    public function testGetImagesFromPictureSource()
    {
        $indexer = new \Depage\Search\Indexer();
        $indexer->loadXml($this->html('<picture><source src="pic.webp"><img src="pic.png"></picture>'));

        $this->assertContains("http://example.com/sub/dir/pic.webp", $indexer->getImages());
        $this->assertContains("http://example.com/sub/dir/pic.png", $indexer->getImages());
    }
    // }}}

    // {{{ testGetHeaderImages()
    public function testGetHeaderImages()
    {
        $html = str_replace(
            "</head>",
            '<meta property="og:image" content="http://example.com/header.png"></head>',
            $this->html("")
        );

        $indexer = new \Depage\Search\Indexer();
        $indexer->loadXml($html);

        $this->assertContains("http://example.com/header.png", $indexer->getImages());
    }
    // }}}

    // {{{ testGetLinksAreAbsolute()
    public function testGetLinksAreAbsolute()
    {
        $indexer = new \Depage\Search\Indexer();
        $indexer->loadXml($this->html('<a href="sub/page.html">a link</a>'));

        $this->assertSame(["http://example.com/sub/dir/sub/page.html"], $indexer->getLinks());
    }
    // }}}

    // {{{ testGetLinksKeepsAbsoluteUrls()
    public function testGetLinksKeepsAbsoluteUrls()
    {
        $indexer = new \Depage\Search\Indexer();
        $indexer->loadXml($this->html('<a href="https://other.example/page">a link</a>'));

        $this->assertSame(["https://other.example/page"], $indexer->getLinks());
    }
    // }}}

    // {{{ testGetLastModifiedWithoutHttp()
    public function testGetLastModifiedWithoutHttp()
    {
        $indexer = new \Depage\Search\Indexer();
        $indexer->loadXml($this->html(""));

        // falls back to "now" instead of failing on an unset xpath
        $this->assertMatchesRegularExpression(
            '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/',
            $indexer->getLastModified()
        );
    }
    // }}}

    // {{{ testGetLastModifiedFromMeta()
    public function testGetLastModifiedFromMeta()
    {
        $html = str_replace(
            "</head>",
            '<meta property="article:modified_time" content="2024-05-06T07:08:09+00:00"></head>',
            $this->html("")
        );

        $indexer = new \Depage\Search\Indexer();
        $indexer->loadXml($html);

        $this->assertSame("2024-05-06 07:08:09", $indexer->getLastModified());
    }
    // }}}

    // {{{ testGetPublishedFallsBackToLastModified()
    public function testGetPublishedFallsBackToLastModified()
    {
        $html = str_replace(
            "</head>",
            '<meta property="article:modified_time" content="2024-05-06T07:08:09+00:00"></head>',
            $this->html("")
        );

        $indexer = new \Depage\Search\Indexer();
        $indexer->loadXml($html);

        $this->assertSame($indexer->getLastModified(), $indexer->getPublished());
    }
    // }}}

    // {{{ testIndexWithoutDatabaseThrows()
    public function testIndexWithoutDatabaseThrows()
    {
        $indexer = new \Depage\Search\Indexer();

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage("no database set");

        $indexer->index("http://example.com/");
    }
    // }}}

    // {{{ testRemoveWithoutDatabaseThrows()
    public function testRemoveWithoutDatabaseThrows()
    {
        $indexer = new \Depage\Search\Indexer();

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage("no database set");

        $indexer->remove("http://example.com/");
    }
    // }}}

    // {{{ testExcludedNodesAreSkipped()
    public function testExcludedNodesAreSkipped()
    {
        $indexer = new \Depage\Search\Indexer();
        $indexer->loadXml($this->html(
            '<nav>a navigation</nav><p>real content</p><p data-search-index="noindex">hidden</p>'
        ));

        $content = $indexer->getContent();

        $this->assertStringContainsString("real content", $content);
        $this->assertStringNotContainsString("a navigation", $content);
        $this->assertStringNotContainsString("hidden", $content);
    }
    // }}}
}