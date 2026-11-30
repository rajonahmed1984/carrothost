<?php

namespace App\Provisioning;

/** A server module that can list every account on the server, for the Servers Config sync. */
interface ListsAccounts
{
    /**
     * Throws when the list cannot be read.
     *
     * @return list<array{username: string, domain: string|null, suspended: bool}>
     */
    public function accounts(): array;
}
