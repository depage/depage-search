<?php

namespace Depage\Search;

use Depage\Http\Request;
use Depage\Http\Url;

/**
 * brief Indexer
 * Class Indexer
 */
class Indexer
{
    // {{{ variables
    /**
     * @brief xpathBase
     **/
    protected $xpathBase = "/html/head/base/@href";

    /**
     * @brief xpathExcluded
     **/
    protected $xpathExcluded = "//script | //nav | //*[@data-search-index='noindex']";

    /**
     * @brief xpathTitle
     **/
    protected $xpathTitle = "/html/head/title//text()";

    /**
     * @brief xpathOGTitle
     **/
    protected $xpathOGTitle = "/html/head/meta[@property = 'og:title']/@content";

    /**
     * @brief xpathDescription
     **/
    protected $xpathDescription = "/html/head/meta[@name = 'description']/@content";

    /**
     * @brief xpathHeadlines
     **/
    protected $xpathHeadlines = ".//h1//text() | .//h2//text() | .//h3//text() | .//h4//text() | .//h5//text() | .//h6//text()";

    /**
     * @brief xpathContent
     **/
    protected $xpathContent = ".//article | .//section | .//main";

    /**
     * @brief xpathImgAlt
     **/
    protected $xpathImgAlt = ".//img/@alt | .//img/@title";

    /**
     * @brief xpathImages
     **/
    protected $xpathImages = ".//img/@src | .//img/@srcset | .//picture/source/@src | .//picture/source/@srcset";

    /**
     * @brief xpathHeaderImages
     **/
    protected $xpathHeaderImages = "/html/head/meta[@property = 'og:image']/@content";

    /**
     * @brief xpathLinks
     **/
    protected $xpathLinks = ".//a/@href";

    /**
     * @brief xpathLastModified
     **/
    protected $xpathLastModified = "/html/head/meta[@property = 'article:modified_time']/@content";

    /**
     * @brief xpathPublished
     **/
    protected $xpathPublished = "/html/head/meta[@property = 'article:published_time']/@content";

    /**
     * @brief contentNodes
     **/
    protected $contentNodes = null;

    /**
     * @brief title
     **/
    protected $title = null;

    /**
     * @brief description
     **/
    protected $description = null;

    /**
     * @brief headlines
     **/
    protected $headlines = null;

    /**
     * @brief content
     **/
    protected $content = null;

    /**
     * @brief images
     **/
    protected $images = null;

    /**
     * @brief links
     **/
    protected $links = null;

    /**
     * @brief xpath
     **/
    protected $xpath = null;

    /**
     * @brief doc
     **/
    protected $doc = null;

    /**
     * @brief baseUrl
     **/
    protected $baseUrl = null;

    /**
     * @brief lastModified
     **/
    protected $lastModified = null;

    /**
     * @brief published
     **/
    protected $published = null;

    /**
     * @brief db
     *
     * optional, only needed by index() and remove(). the indexer can be used
     * standalone to extract data from a page without writing it to the index.
     **/
    protected $db = null;
    // }}}

    // {{{ __construct()
    /**
     * @brief __construct
     *
     * @param mixed $db optional database connection
     * @return void
     **/
    public function __construct($db = null)
    {
        if (!empty($db)) {
            $this->db = new Providers\Pdo($db);
        }
    }
    // }}}
    // {{{ index()
    /**
     * @brief index
     *
     * @param mixed $
     * @return void
     **/
    public function index($url)
    {
        $this->assertDatabase();

        $this->load($url);

        $title = $this->getTitle();
        $description = $this->getDescription();
        $headlines = $this->getHeadlines();
        $content = $this->getContent();
        $lastModified = $this->getLastModified();
        $published = $this->getPublished();

        $this->db->add($url, $title, $description, $headlines, $content, $lastModified, $published);

        return $this;
    }
    // }}}
    // {{{ remove()
    /**
     * @brief remove
     *
     * @param mixed $url
     * @return void
     **/
    public function remove($url)
    {
        $this->assertDatabase();

        $this->db->remove($url);
    }
    // }}}
    // {{{ assertDatabase()
    /**
     * @brief assertDatabase
     *
     * throws when a database is needed but none was passed to the constructor
     *
     * @return void
     **/
    protected function assertDatabase()
    {
        if (is_null($this->db)) {
            throw new \RuntimeException(
                "no database set for the search indexer, "
                . "pass a PDO connection to " . __CLASS__ . "::__construct()"
            );
        }
    }
    // }}}
    // {{{ load()
    /**
     * @brief load
     *
     * @param mixed $
     * @return void
     **/
    public function load($url)
    {
        $request = new Request($url);
        //$request->allowUnsafeSSL = true;

        $response = $request->execute();
        $this->doc = $response->getXml();

        $this->lastModified = $response->getLastModified();
        $this->published = $response->getLastModified();

        $this->loadXml($this->doc, $url);

        return $this;
    }
    // }}}

    // {{{ loadXml()
    /**
     * @brief loadXml
     *
     * parses an already available document or html string. this is used when
     * the content was generated locally instead of being fetched over http,
     * for example when indexing a page that is about to be published.
     *
     * @param mixed $content html string or DOMDocument
     * @param mixed $url url the content belongs to, used to resolve relative links
     * @return void
     **/
    public function loadXml($content, $url = "")
    {
        if (is_string($content)) {
            // strip php tags from content
            $content = preg_replace("/<\?php(.*?)\?>/s", "", $content);

            $doc = new \DOMDocument();
            $parsed = $this->loadHtmlSilently($doc, $content);

            if (!$parsed) {
                throw new \RuntimeException('Unable to parse content into XML');
            }

            $this->doc = $doc;
        } else if (!is_a($content, "DOMDocument")) {
            throw new \InvalidArgumentException('loaded content is not a DOMDocument');
        } else {
            $this->doc = $content;
        }

        $this->baseUrl = null;
        $this->lastModified = null;
        $this->published = null;

        $this->title = [];
        $this->description = [];
        $this->headlines = [];
        $this->content = [];
        $this->images = [];
        $this->links = [];

        $this->contentNodes = new \SplObjectStorage();

        $this->xpath = new \DOMXPath($this->doc);

        $this->extractBaseUrl($url);
        $this->extractContentNodes();

        return $this;
    }
    // }}}
    // {{{ loadHtmlSilently()
    /**
     * @brief loadHtmlSilently
     *
     * loads html without reporting the usual libxml warnings as php errors,
     * the previous error handler and libxml settings are always restored
     *
     * @param mixed $doc
     * @param mixed $content
     * @return bool
     **/
    protected function loadHtmlSilently(\DOMDocument $doc, string $content): bool
    {
        set_error_handler(function () {});
        $useInternalErrors = libxml_use_internal_errors(true);

        try {
            return $doc->loadHTML($content);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($useInternalErrors);

            // pops the handler set above and reinstalls the previous one,
            // calling set_error_handler() with the old value again would
            // push a duplicate entry onto the stack
            restore_error_handler();
        }
    }
    // }}}

    // {{{ extractBaseUrl()
    /**
     * @brief extractBaseUrl
     *
     * resolves the base url from the <base> element or falls back to the url
     * of the loaded document, so that relative links and image sources can be
     * turned into absolute ones
     *
     * @param mixed $url
     * @return void
     **/
    protected function extractBaseUrl($url = "")
    {
        $nodes = $this->xpath->query($this->xpathBase);
        foreach ($nodes as $node) {
            $this->baseUrl = $node->nodeValue;
        }

        if (empty($this->baseUrl)) {
            $this->baseUrl = $url;
        }

        if (!empty($this->baseUrl)) {
            $this->baseUrl = substr($this->baseUrl, 0, strrpos($this->baseUrl, "/") + 1);
        }
    }
    // }}}

    // {{{ extractContentNodes()
    /**
     * @brief extractContentNodes
     *
     * @return void
     **/
    protected function extractContentNodes()
    {
        // remove excluded nodes from document
        $nodes = $this->xpath->query($this->xpathExcluded);
        foreach ($nodes as $node) {
            $node->parentNode->removeChild($node);
        }

        // extract content nodex
        $nodes = $this->xpath->query($this->xpathContent);
        foreach ($nodes as $node) {
            $this->contentNodes->offsetSet($node);
        }

        // remove node if parent node is already included
        foreach ($this->contentNodes as $node) {
            $parentNode = $node->parentNode;
            while ($parentNode != null) {
                if ($this->contentNodes->offsetExists($parentNode)) {
                    $this->contentNodes->offsetUnset($node);
                }
                $parentNode = $parentNode->parentNode;
            }
        }
    }
    // }}}

    // {{{ cleanContent()
    /**
     * @brief cleanContent
     *
     * @param mixed $param
     * @return void
     **/
    protected function cleanContent($content)
    {
        $content = implode(" ", $content);
        $content = preg_replace('/[\s\r\n]+/mu', ' ', $content);
        $content = trim($content);

        return $content;
    }
    // }}}
    // {{{ getTitle()
    /**
     * @brief getTitle
     *
     * @param mixed
     * @return void
     **/
    public function getTitle()
    {
        // extract title from og:title first
        $nodes = $this->xpath->query($this->xpathOGTitle);
        foreach ($nodes as $node) {
            $this->title[] = $node->nodeValue;
        }

        if (empty($this->cleanContent($this->title))) {
            // extract title normal html title
            $nodes = $this->xpath->query($this->xpathTitle);
            foreach ($nodes as $node) {
                $this->title[] = $node->nodeValue;
            }
        }

        return $this->cleanContent($this->title);
    }
    // }}}
    // {{{ getDescription()
    /**
     * @brief getDescription
     *
     * @param mixed
     * @return void
     **/
    public function getDescription()
    {
        // extract description
        $nodes = $this->xpath->query($this->xpathDescription);
        foreach ($nodes as $node) {
            $this->description[] = $node->nodeValue;
        }

        return $this->cleanContent($this->description);
    }
    // }}}
    // {{{ getHeadlines()
    /**
     * @brief getHeadlines
     *
     * @return void
     **/
    public function getHeadlines()
    {
        foreach ($this->contentNodes as $contentNode) {
            // search for headline
            $nodes = $this->xpath->query($this->xpathHeadlines, $contentNode);
            foreach ($nodes as $node) {
                $this->headlines[] = $node->nodeValue;
            }
        }

        return $this->cleanContent($this->headlines);
    }
    // }}}
    // {{{ getContent()
    /**
     * @brief getContent
     *
     * @return void
     **/
    public function getContent()
    {
        foreach ($this->contentNodes as $contentNode) {
            // search for text nodes
            $nodes = $this->xpath->query(".//text()", $contentNode);
            foreach ($nodes as $node) {
                if (!empty($node->nodeValue)) {
                    $this->content[] = $node->nodeValue;
                }
            }

            // search for image alt/title tags
            $nodes = $this->xpath->query($this->xpathImgAlt, $contentNode);
            foreach ($nodes as $node) {
                if (!empty($node->nodeValue)) {
                    $this->content[] = $node->nodeValue;
                }
            }
        }

        return $this->cleanContent($this->content);
    }
    // }}}
    // {{{ getImages()
    /**
     * @brief getImages
     *
     * @return void
     **/
    public function getImages()
    {
        $images = [];

        foreach ($this->contentNodes as $contentNode) {
            // extract header images
            $nodes = $this->xpath->query($this->xpathHeaderImages);
            foreach ($nodes as $node) {
                $images[] = $node->nodeValue;
            }

            // extract images
            $nodes = $this->xpath->query($this->xpathImages, $contentNode);
            foreach ($nodes as $node) {
                $src = $node->nodeValue;
                if (preg_match_all("/([^ ,]+) [^ ]+,?/", $src, $matches)) {
                    foreach ($matches[1] as $img) {
                        $images[] = $img;
                    }
                } else if (!empty($src)) {
                    $images[] = $src;
                }
            }
        }

        $images = array_unique($images);

        // update relative image paths to be dependent on base or on current url
        foreach ($images as &$image) {
            $image = $this->getAbsolutePathTo($image);
        }
        unset($image);

        $this->images = $images;

        return $this->images;
    }
    // }}}
    // {{{ getLinks()
    /**
     * @brief getLinks
     *
     * @return void
     **/
    public function getLinks()
    {
        $links = [];

        foreach ($this->contentNodes as $contentNode) {
            // extract links
            $nodes = $this->xpath->query($this->xpathLinks, $contentNode);
            foreach ($nodes as $node) {
                $href = $node->nodeValue;
                if (!empty($href)) {
                    $links[] = $href;
                }
            }
        }

        // update relative links to be dependent on base or on current url
        foreach ($links as &$link) {
            $link = $this->getAbsolutePathTo($link);
        }
        unset($link);

        $this->links = array_unique($links);

        return $this->links;
    }
    // }}}
    // {{{ getAbsolutePathTo()
    /**
     * @brief getAbsolutePathTo
     *
     * resolves a possibly relative path against the base url, absolute urls
     * and other schemes are passed through unchanged
     *
     * @param mixed $path
     * @return string
     **/
    protected function getAbsolutePathTo($path)
    {
        if (empty($this->baseUrl) || empty($path)) {
            return $path;
        }

        // leave absolute urls, protocol relative urls and other schemes alone
        if (preg_match("#^([a-z][a-z0-9+.-]*:)?//#i", $path)) {
            return $path;
        }

        $url = new Url($this->baseUrl);

        return $url->getAbsolutePathTo($path);
    }
    // }}}
    // {{{ getLastModified()
    /**
     * @brief getLastModified
     *
     * @return void
     **/
    public function getLastModified()
    {
        if (is_null($this->lastModified) && !is_null($this->xpath)) {
            $nodes = $this->xpath->query($this->xpathLastModified);
            foreach ($nodes as $node) {
                $this->lastModified = new \DateTimeImmutable($node->nodeValue);
            }
        }

        if (is_null($this->lastModified)) {
            $this->lastModified = new \DateTimeImmutable("now");
        }

        return $this->lastModified->format('Y-m-d H:i:s');
    }
    // }}}
    // {{{ getPublished()
    /**
     * @brief getPublished
     *
     * @return void
     **/
    public function getPublished()
    {
        if (is_null($this->published) && !is_null($this->xpath)) {
            $nodes = $this->xpath->query($this->xpathPublished);
            foreach ($nodes as $node) {
                $this->published = new \DateTimeImmutable($node->nodeValue);
            }
        }

        if (is_null($this->published)) {
            $this->published = $this->lastModified;
        }

        return $this->published->format('Y-m-d H:i:s');
    }
    // }}}

    // {{{ updateSchema()
    /**
     * @brief updateSchema
     *
     * @param mixed $pdo
     * @return void
     **/
    public static function updateSchema($pdo)
    {
        $schema = new \Depage\Db\Schema($pdo);

        $schema->setReplace(
            function ($tableName) use ($pdo) {
                return $pdo->prefix . $tableName;
            }
        );
        $schema->loadGlob(__DIR__ . "/Sql/*.sql");
        $schema->update();
    }
    // }}}
}

/* vim:set ft=php sw=4 sts=4 fdm=marker et : */
