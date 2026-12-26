<?php

namespace App\Controller;

use App\Constant\LanguageMappings;
use App\Service\Search\CanonicalPattern;
use App\Service\Search\PatternSearchService;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class CanonicalPatternSearchController extends AbstractController
{
    private const int MAX_LIMIT = 10000;
    // word_search.word is VARCHAR(256).
    private const int MAX_PATTERN_LENGTH = 256;

    public function __construct(
        protected PatternSearchService $patternSearchService,
    ) {
    }

    #[Route('/api/canonical-pattern-search', name: 'canonical_pattern_search', methods: ['GET'])]
    #[OA\Get(
        path: '/api/canonical-pattern-search',
        description: 'Finds the words of one language with a given canonical pattern: every letter replaced by the order of its first appearance, so "hello" is 0,1,2,2,3 and matches every word that is a letter-for-letter substitution of it ("jelly", "silly"). The pattern is of the lowercased word. Give either pattern or word. The same word with the same IPA is listed once, most popular first.',
        summary: 'Search for words by canonical letter pattern',
        tags: ['Pattern Search'],
        parameters: [
            new OA\Parameter(
                name: 'pattern',
                description: 'Canonical pattern, comma-separated ("0,1,2,2,3"), or compact with one digit per letter ("01223") when it has at most ten distinct letters',
                in: 'query',
                required: false,
                schema: new OA\Schema(type: 'string', example: '0,1,2,2,3')
            ),
            new OA\Parameter(
                name: 'word',
                description: 'Instead of pattern: a word whose canonical pattern to search for',
                in: 'query',
                required: false,
                schema: new OA\Schema(type: 'string', example: 'hello')
            ),
            new OA\Parameter(
                name: 'languageCode',
                description: 'Language code (e.g. en, de, la)',
                in: 'query',
                required: true,
                schema: new OA\Schema(type: 'string', example: 'en')
            ),
            new OA\Parameter(
                name: 'lettersOnly',
                description: 'Only entries that are a single word of letters (no spaces, hyphens, digits or punctuation)',
                in: 'query',
                required: false,
                schema: new OA\Schema(type: 'boolean', default: true)
            ),
            new OA\Parameter(
                name: 'limit',
                description: 'Maximum number of results to return',
                in: 'query',
                required: false,
                schema: new OA\Schema(type: 'integer', default: 1000, maximum: 10000, minimum: 1)
            ),
            new OA\Parameter(
                name: 'offset',
                description: 'Pagination offset',
                in: 'query',
                required: false,
                schema: new OA\Schema(type: 'integer', default: 0, minimum: 0)
            ),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Words with this canonical pattern',
                content: new OA\JsonContent(
                    type: 'array',
                    items: new OA\Items(
                        properties: [
                            new OA\Property(property: 'word', type: 'string', example: 'hello'),
                            new OA\Property(property: 'ipa', type: 'string', example: '/həˈləʊ/'),
                            new OA\Property(property: 'languageCode', type: 'string', example: 'en'),
                            new OA\Property(property: 'score', description: 'Popularity score of the word', type: 'integer', example: 120),
                            new OA\Property(property: 'pattern', description: 'Canonical letter pattern', type: 'string', example: '0,1,2,2,3'),
                            new OA\Property(property: 'wordLength', description: 'Length of the word in characters', type: 'integer', example: 5),
                        ],
                        type: 'object'
                    )
                )
            ),
            new OA\Response(response: 400, description: 'Missing or invalid parameters (unknown language, not a canonical pattern, both or neither of pattern and word)'),
            new OA\Response(response: 500, description: 'Internal server error'),
        ]
    )]
    public function search(Request $request): JsonResponse
    {
        $rawPattern = $request->query->getString('pattern');
        $word = $request->query->getString('word');
        $languageCode = $request->query->getString('languageCode');
        $lettersOnly = $request->query->getBoolean('lettersOnly', true);
        $limit = $request->query->getInt('limit', 1000);
        $offset = $request->query->getInt('offset', 0);

        if (($rawPattern === '') === ($word === '')) {
            return self::badRequest('Give exactly one of the parameters pattern and word');
        }
        if (LanguageMappings::getEntityClassByLanguageCode($languageCode) === null) {
            return self::badRequest($languageCode === '' ? 'Missing required parameter: languageCode' : "Unknown language code: \"$languageCode\"");
        }
        if ($limit < 1 || $limit > self::MAX_LIMIT) {
            return self::badRequest(sprintf('Limit must be between 1 and %d', self::MAX_LIMIT));
        }
        if ($offset < 0) {
            return self::badRequest('Offset must not be negative');
        }

        if ($word !== '') {
            $pattern = array_map(intval(...), explode(',', CanonicalPattern::fromString(mb_strtolower($word))));
        } else {
            $pattern = CanonicalPattern::parse($rawPattern);
            if ($pattern === null) {
                return self::badRequest('pattern is not a canonical pattern: it must start at 0 and each number may be at most one more than the largest before it ("0,1,2,2,3" or "01223")');
            }
        }
        if (count($pattern) > self::MAX_PATTERN_LENGTH) {
            return self::badRequest(sprintf('Pattern is longer than %d letters', self::MAX_PATTERN_LENGTH));
        }

        try {
            return new JsonResponse(
                $this->patternSearchService->findByCanonicalPattern($pattern, $languageCode, $lettersOnly, $limit, $offset),
                Response::HTTP_OK
            );
        } catch (\Throwable $e) {
            return new JsonResponse(
                ['error' => 'Search failed', 'details' => $e->getMessage()],
                Response::HTTP_INTERNAL_SERVER_ERROR
            );
        }
    }

    private static function badRequest(string $message): JsonResponse
    {
        return new JsonResponse(['error' => $message], Response::HTTP_BAD_REQUEST);
    }
}
