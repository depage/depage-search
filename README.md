# depage-search

**A fulltext search over the pages of a website.**

depage-search fetches a page, reduces it to a title, a description, some
headlines and the text, and stores it. A query is answered by MySQL fulltext,
so a site does not need a search server.

## Features

- **Indexing a page.** `Indexer` fetches a url and keeps the title, the
  description, the headlines, the text, the images and the links.
- **Only what is worth searching.** Scripts, styles, navigation and the like are
  dropped, so the index holds the content and not the chrome.
- **MySQL fulltext.** The text is indexed with a `FULLTEXT` index and queried
  with `MATCH ... AGAINST`, in boolean mode so that `+`, `-` and `*` work.
- **Three orderings.** By relevance, by date, or by relevance and date.
- **Relevance and highlighting.** `Results` knows the query and marks the
  matches in the excerpt it renders.
- **Paging.** `query()` takes a start and a count, and `getMaxCount()` reports
  how many pages there are.
- **A url filter.** `setUrlFilter()` limits the index and the query to a set of
  urls, which is what a site with several trees needs.
- **Removing.** `Indexer::remove()` drops a page from the index when it goes
  away.

## Requirements

- **PHP >= 8.3** with the `mbstring` extension
- [depage/db](https://github.com/depage/depage-db),
  [depage/html](https://github.com/depage/depage-html) and
  [depage/http](https://github.com/depage/depage-http)
- a MySQL/MariaDB server with fulltext indexes

## Installation

```sh
composer require depage/search
```

## Usage

Index a page:

```php
use Depage\Db\Pdo;
use Depage\Search\Indexer;

$pdo = new Pdo('mysql:host=localhost;dbname=depage', 'user', 'password', ['prefix' => 'dp_']);

Indexer::updateSchema($pdo);

$indexer = new Indexer($pdo);
$indexer->index('https://example.com/page');
```

Query it:

```php
use Depage\Search\Search;

$search = new Search($pdo);

$results = $search->query('depage cms');

foreach ($results as $result) {
    echo $result->title;
    echo $result->url;
}

echo $results->getMaxCount();       // how many matches there are in total
echo $results->getHtml();           // the matches, with the query highlighted
```

Boolean mode, so that a term must be present and another must not:

```php
$results = $search->query('+cms -drupal');
```

The orderings:

```php
$results = $search->query('depage', 0, 20, 'by-relevance');
$results = $search->query('depage', 0, 20, 'by-date');
$results = $search->query('depage', 0, 20, 'by-relevance-and-date');
```

Limit the index and the query to a set of urls:

```php
$search->setUrlFilter('https://example.com/site/%');
```

Remove a page again:

```php
$indexer->remove('https://example.com/page');
```

## Development

```sh
make test       # run the PHPUnit test suite (needs a MySQL/MariaDB server)
make cs         # check the code style
make compat     # check the PHP version compatibility
make doc        # generate the API documentation
```

## License (dual)

- GPL-2.0: <https://www.gnu.org/licenses/gpl-2.0.html>
- MIT: <https://opensource.org/licenses/MIT>