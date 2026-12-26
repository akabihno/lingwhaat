<?php

namespace App\Service\Search;

use App\Entity\WordSearchTokenEntity;
use App\Repository\WordSearchRepository;
use App\Service\Logging\PipelineLogger;
use Exception;

class PatternSearchService
{
    public function __construct(
        protected PipelineLogger $logger,
        private readonly WordSearchRepository $wordSearchRepository,
    ) {
    }

    /**
     * Search for words matching a pattern where '?' represents a single unknown character.
     *
     * @param string $pattern Pattern to search (e.g., "h?s?" matches "hose", "hash", etc.)
     * @param string|null $languageCode Optional language filter
     * @param int $limit Maximum number of results to return
     * @return array Array of matching words with their IPA and language code
     */
    public function findByPattern(string $pattern, ?string $languageCode = null, int $limit = 100): array
    {
        if (empty($pattern)) {
            return [];
        }

        try {
            $this->logger->info('Pattern search initiated', [
                'service' => '[PatternSearchService]',
                'pattern' => $pattern,
                'languageCode' => $languageCode,
                'limit' => $limit,
            ]);

            $result = $this->mysqlWildcard(WordSearchTokenEntity::FIELD_WORD, strtolower($pattern), $languageCode, $limit);

            $this->logger->info('Pattern search completed', [
                'service' => '[PatternSearchService]',
                'pattern' => $pattern,
                'result_count' => count($result),
            ]);

            return $result;
        } catch (Exception $e) {
            $this->logger->error('Pattern search failed', [
                'service' => '[PatternSearchService]',
                'pattern' => $pattern,
                'error' => $e->getMessage(),
            ]);

            return [];
        }
    }

    /**
     * Search for words matching a pattern in the IPA field.
     *
     * @param string $pattern IPA pattern to search (e.g., "h?s?" for IPA representations)
     * @param string|null $languageCode Optional language filter
     * @param int $limit Maximum number of results to return
     * @return array Array of matching words with their IPA and language code
     */
    public function findByIpaPattern(string $pattern, ?string $languageCode = null, int $limit = 100): array
    {
        if (empty($pattern)) {
            return [];
        }

        try {
            $this->logger->info('IPA pattern search initiated', [
                'service' => '[PatternSearchService]',
                'ipa_pattern' => $pattern,
                'languageCode' => $languageCode,
                'limit' => $limit,
            ]);

            $result = $this->mysqlWildcard(WordSearchTokenEntity::FIELD_IPA, strtolower($pattern), $languageCode, $limit);

            $this->logger->info('IPA pattern search completed', [
                'service' => '[PatternSearchService]',
                'ipa_pattern' => $pattern,
                'result_count' => count($result),
            ]);

            return $result;
        } catch (Exception $e) {
            $this->logger->error('IPA pattern search failed', [
                'service' => '[PatternSearchService]',
                'ipa_pattern' => $pattern,
                'error' => $e->getMessage(),
            ]);

            return [];
        }
    }

    /**
     * Entries of $languageCode with the canonical pattern $pattern (see CanonicalPattern).
     *
     * @param list<int> $pattern
     * @return list<array{word: string, ipa: string, languageCode: string, score: int, pattern: string, wordLength: int}>
     */
    public function findByCanonicalPattern(array $pattern, string $languageCode, bool $lettersOnly, int $limit, int $offset): array
    {
        return $this->wordSearchRepository->findByCanonicalPattern($languageCode, CanonicalPattern::format($pattern), $lettersOnly, $limit, $offset);
    }

    /**
     * Wildcard search on word_search_token. Elasticsearch wildcard syntax: '?' is one character,
     * '*' any run, a backslash escapes the next character.
     *
     * @return list<array<string, mixed>>
     */
    private function mysqlWildcard(int $field, string $pattern, ?string $languageCode, int $limit): array
    {
        $like = '';
        $length = 0;
        $hasRun = false;
        $chars = mb_str_split($pattern);
        for ($i = 0, $n = count($chars); $i < $n; $i++) {
            $char = $chars[$i];
            if ($char === '\\' && $i + 1 < $n) {
                $char = $chars[++$i];
                $like .= in_array($char, ['%', '_', '\\'], true) ? '\\' . $char : $char;
                $length++;
            } elseif ($char === '?') {
                $like .= '_';
                $length++;
            } elseif ($char === '*') {
                $like .= '%';
                $hasRun = true;
            } else {
                $like .= in_array($char, ['%', '_', '\\'], true) ? '\\' . $char : $char;
                $length++;
            }
        }

        return $this->wordSearchRepository->findByTokenLike($field, $like, $hasRun ? null : $length, $languageCode, $limit);
    }
}
