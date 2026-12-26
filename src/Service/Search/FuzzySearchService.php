<?php

namespace App\Service\Search;

use App\Entity\WordSearchTokenEntity;

/**
 * Exact and fuzzy word lookups on the word_search tables.
 */
class FuzzySearchService
{
    public function __construct(
        private readonly MysqlWordLookup $mysqlLookup,
    ) {
    }

    /**
     * Entries containing $input as a token: the best entry of every matching language, capped
     * only by an explicit $limit.
     */
    public function findExactMatches(string $input, ?int $limit = null): array
    {
        return $this->mysqlLookup->exactMatches(WordSearchTokenEntity::FIELD_WORD, $input, $limit);
    }

    /**
     * Entries containing a token within one edit of $input (first character fixed), optionally in
     * one language. $distinct returns the same word, IPA and language once (for listings; language
     * detection votes once per entry and leaves it off).
     */
    public function findClosestMatches(string $input, int $limit = 5, string $languageCode = '', bool $distinct = false): array
    {
        return $this->mysqlLookup->closestMatches(WordSearchTokenEntity::FIELD_WORD, $input, $limit, $languageCode !== '' ? $languageCode : null, $distinct);
    }
}
