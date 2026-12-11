<?php

namespace Depage\Search;

/**
 * brief Search
 * Class Search
 */
class Search
{
    protected $pdo;

    // {{{ __construct()
    /**
     * @brief __construct
     *
     * @param mixed
     * @return void
     **/
    public function __construct($pdo)
    {
        $this->pdo = new Providers\Pdo($pdo);
    }
    // }}}

    // {{{ setUrlFilter()
    /**
     * @brief setUrlFilter
     *
     * @param mixed $
     * @return void
     **/
    public function setUrlFilter($filter)
    {
        $this->pdo->setUrlFilter($filter);
    }
    // }}}
    // {{{ query()
    /**
     * @brief query
     *
     * @param mixed $
     * @return void
     **/
    public function query($search, $start = 0, $count = 20, $mode = null)
    {
        if (!empty($search)) {
            $results = $this->pdo->query($search, $start, $count, $mode);
            $maxCount = $this->pdo->queryCount($search);

            return new Results($search, $results, $maxCount);
        } else {
            return [];
        }
    }
    // }}}
}

/* vim:set ft=php sw=4 sts=4 fdm=marker et : */
