<?php

namespace App\Repositories;

/** The storage as a whole: transactions and a reachability check. */
interface Database
{
    /**
     * Runs $work in one transaction: everything commits together or nothing does.
     *
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    public function transaction(callable $work): mixed;

    /** Throws when the storage cannot be reached. */
    public function ping(): void;
}
