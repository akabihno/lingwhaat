<?php

namespace App\Repository;

use App\Entity\WordSearchEntity;
use App\Entity\WordSearchTokenEntity;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Reads of word_search, the MySQL replacement for the words_index ES index. Results use the
 * words_index document shape (word, ipa, languageCode, score, pattern, wordLength) so callers can
 * switch backends without changes.
 *
 * Where Elasticsearch returned score ties in index order, ties are broken by source_id (newest
 * first, which lets the score indexes serve the ORDER BY with a backward scan).
 */
class WordSearchRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, WordSearchEntity::class);
    }

    /**
     * The $limit most popular words of a language, most popular first.
     *
     * @return list<string>
     */
    public function findTopWords(string $languageCode, int $limit): array
    {
        return $this->getEntityManager()->getConnection()->fetchFirstColumn(
            'SELECT word FROM word_search WHERE language_code = :languageCode ORDER BY score DESC, source_id DESC LIMIT :limit',
            ['languageCode' => $languageCode, 'limit' => $limit],
            ['limit' => \PDO::PARAM_INT],
        );
    }

    /**
     * Distinct tokens of a fuzzy bucket: same first character, length within [$minLength, $maxLength].
     *
     * @return list<string>
     */
    public function findBucketTokens(int $field, string $prefix, int $minLength, int $maxLength, ?string $languageCode): array
    {
        $sql = 'SELECT DISTINCT token FROM word_search_token WHERE field = :field AND token_prefix = :prefix AND token_length BETWEEN :minLength AND :maxLength';
        $params = ['field' => $field, 'prefix' => $prefix, 'minLength' => $minLength, 'maxLength' => $maxLength];
        if ($languageCode !== null) {
            $sql .= ' AND language_code = :languageCode';
            $params['languageCode'] = $languageCode;
        }

        return $this->getEntityManager()->getConnection()->fetchFirstColumn($sql, $params);
    }

    /**
     * For every language with an entry containing $token, that language's best such entry: an
     * entry that is exactly the token first (word field only), then by score.
     *
     * @return list<array{word: string, ipa: string, languageCode: string, score: int, pattern: string, wordLength: int}>
     */
    public function findBestEntryPerLanguage(int $field, string $token): array
    {
        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(
            'SELECT word, ipa, language_code, score, pattern, word_length FROM (
                 SELECT ws.*, ROW_NUMBER() OVER (
                     PARTITION BY ws.language_code
                     ORDER BY ' . self::singleWordFirst($field) . 'ws.score DESC, ws.source_id DESC
                 ) AS rank_in_language
                 FROM word_search_token t
                 JOIN word_search ws ON ws.language_code = t.language_code AND ws.source_id = t.source_id
                 WHERE t.field = :field AND t.token = :token
             ) ranked
             WHERE rank_in_language = 1
             ORDER BY score DESC, language_code',
            ['field' => $field, 'token' => $token],
        );

        return array_map(self::toDocument(...), $rows);
    }

    /**
     * Entries containing any of $tokens, each entry once, ranked: contains $exactToken first, then
     * an entry that is exactly one of the tokens (word field only), then score, language, id.
     *
     * With $distinct, entries that are the same word with the same IPA in the same language (one
     * per source row, e.g. homographs of different etymology) come back once, at their best
     * score. Off by default: language detection casts one vote per entry and keeps doing so.
     *
     * @param list<string> $tokens
     * @return list<array{word: string, ipa: string, languageCode: string, score: int, pattern: string, wordLength: int}>
     */
    public function findRankedEntriesByTokens(int $field, string $exactToken, array $tokens, ?string $languageCode, int $limit, bool $distinct = false): array
    {
        if ($tokens === [] || $limit <= 0) {
            return [];
        }

        $languageFilter = $languageCode !== null ? ' AND t.language_code = :languageCode' : '';
        $single = $field === WordSearchTokenEntity::FIELD_WORD ? 'MAX(ws.word_length = t.token_length) DESC, ' : '';
        $params = ['field' => $field, 'exactToken' => $exactToken, 'tokens' => $tokens, 'limit' => $limit];
        $types = ['tokens' => ArrayParameterType::STRING, 'limit' => \PDO::PARAM_INT];
        if ($languageCode !== null) {
            $params['languageCode'] = $languageCode;
        }
        $groupBy = self::entryGrouping($distinct);
        $columns = self::GROUPED_COLUMNS;

        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(
            "SELECT {$columns}
             FROM word_search_token t
             JOIN word_search ws ON ws.language_code = t.language_code AND ws.source_id = t.source_id
             WHERE t.field = :field AND t.token IN (:tokens){$languageFilter}
             GROUP BY {$groupBy}
             ORDER BY MAX(t.token = :exactToken) DESC, {$single}MAX(ws.score) DESC, ws.language_code, MAX(ws.source_id) DESC
             LIMIT :limit",
            $params,
            $types,
        );

        return array_map(self::toDocument(...), $rows);
    }

    /**
     * Entries with a token matching a SQL LIKE pattern (translated from an Elasticsearch wildcard
     * by the caller), most popular first. Distinct entries (see findRankedEntriesByTokens): a
     * listing for people has no use for the same word, IPA and language twice.
     *
     * @return list<array{word: string, ipa: string, languageCode: string, score: int, pattern: string, wordLength: int}>
     */
    public function findByTokenLike(int $field, string $likePattern, ?int $tokenLength, ?string $languageCode, int $limit): array
    {
        $sql = 'SELECT ' . self::GROUPED_COLUMNS . '
                FROM word_search_token t
                JOIN word_search ws ON ws.language_code = t.language_code AND ws.source_id = t.source_id
                WHERE t.field = :field AND t.token LIKE :likePattern';
        $params = ['field' => $field, 'likePattern' => $likePattern, 'limit' => $limit];
        if ($tokenLength !== null) {
            $sql .= ' AND t.token_length = :tokenLength';
            $params['tokenLength'] = $tokenLength;
        }
        if ($languageCode !== null) {
            $sql .= ' AND t.language_code = :languageCode';
            $params['languageCode'] = $languageCode;
        }
        $sql .= ' GROUP BY ' . self::entryGrouping(true)
            . ' ORDER BY MAX(ws.score) DESC, ws.language_code, MAX(ws.source_id) DESC LIMIT :limit';

        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative($sql, $params, ['limit' => \PDO::PARAM_INT]);

        return array_map(self::toDocument(...), $rows);
    }

    /**
     * Entries of one language whose canonical pattern (of the lowercased entry, as the indexer
     * stores it) is $pattern, distinct, most popular first. Looked up through idx_ws_pattern:
     * pattern_crc narrows to a few rows and the pattern comparison removes CRC collisions.
     * $lettersOnly keeps entries that are one word of letters (no spaces, hyphens or digits).
     *
     * @return list<array{word: string, ipa: string, languageCode: string, score: int, pattern: string, wordLength: int}>
     */
    public function findByCanonicalPattern(string $languageCode, string $pattern, bool $lettersOnly, int $limit, int $offset): array
    {
        $sql = 'SELECT ' . self::GROUPED_COLUMNS . '
                FROM word_search ws
                WHERE ws.language_code = :languageCode AND ws.pattern_crc = :patternCrc AND ws.pattern = :pattern';
        if ($lettersOnly) {
            $sql .= " AND ws.word REGEXP '^[[:alpha:]]+$'";
        }
        $sql .= ' GROUP BY ' . self::entryGrouping(true)
            . ' ORDER BY MAX(ws.score) DESC, MAX(ws.source_id) DESC LIMIT :limit OFFSET :offset';

        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(
            $sql,
            ['languageCode' => $languageCode, 'patternCrc' => crc32($pattern), 'pattern' => $pattern, 'limit' => $limit, 'offset' => $offset],
            ['limit' => \PDO::PARAM_INT, 'offset' => \PDO::PARAM_INT],
        );

        return array_map(self::toDocument(...), $rows);
    }

    public function tokenExists(int $field, string $token, string $languageCode): bool
    {
        return $this->getEntityManager()->getConnection()->fetchOne(
            'SELECT 1 FROM word_search_token WHERE field = :field AND token = :token AND language_code = :languageCode LIMIT 1',
            ['field' => $field, 'token' => $token, 'languageCode' => $languageCode],
        ) !== false;
    }

    /**
     * Ranking term preferring an entry that consists of the token alone. Only meaningful for the
     * word field: a token is derived from the word, so it can only be as long as the word when it
     * is the whole word (lowercasing keeps the length).
     */
    private static function singleWordFirst(int $field): string
    {
        return $field === WordSearchTokenEntity::FIELD_WORD ? '(ws.word_length = t.token_length) DESC, ' : '';
    }

    /**
     * Copy scores from a language's pronunciation table for the rows matching $names, after they
     * were updated there. Matching goes through the source table (its collation, its
     * `name IN (...)`), so exactly the rows the source update touched are synced.
     *
     * @param list<string> $names
     */
    public function syncScoresFromSource(string $languageCode, string $sourceTable, array $names): void
    {
        if ($names === []) {
            return;
        }

        $this->getEntityManager()->getConnection()->executeStatement(
            "UPDATE word_search ws
             JOIN {$sourceTable} src ON src.id = ws.source_id
             SET ws.score = src.score
             WHERE ws.language_code = :languageCode AND src.name IN (:names)",
            ['languageCode' => $languageCode, 'names' => $names],
            ['names' => ArrayParameterType::STRING],
        );
    }

    /**
     * The entry columns of a query grouped by entryGrouping(). Under either grouping word and ipa
     * are fixed per group (grouped on, or functionally dependent on the primary key); pattern and
     * word_length are functions of the word, so ANY_VALUE() is exact. MAX(score) is the entry's
     * own score per source row, and the best one among duplicates.
     */
    private const string GROUPED_COLUMNS = 'ws.word, ws.ipa, ws.language_code, MAX(ws.score) AS score,'
        . ' ANY_VALUE(ws.pattern) AS pattern, ANY_VALUE(ws.word_length) AS word_length';

    /**
     * One group per source row (word_search's primary key), or with $distinct one per word, IPA and
     * language. Both columns are utf8mb4_bin, so only byte-identical entries merge ("Hurst" and
     * "hurst" stay apart).
     */
    private static function entryGrouping(bool $distinct): string
    {
        return $distinct ? 'ws.language_code, ws.word, ws.ipa' : 'ws.language_code, ws.source_id';
    }

    /**
     * @param array<string, mixed> $row
     * @return array{word: string, ipa: string, languageCode: string, score: int, pattern: string, wordLength: int}
     */
    private static function toDocument(array $row): array
    {
        return [
            'word'         => (string) $row['word'],
            'ipa'          => (string) $row['ipa'],
            'languageCode' => (string) $row['language_code'],
            'score'        => (int) $row['score'],
            'pattern'      => (string) $row['pattern'],
            'wordLength'   => (int) $row['word_length'],
        ];
    }
}
