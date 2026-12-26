<?php

namespace App\Service\Search;

use App\Repository\WikipediaArticleRepository;

class WikipediaArticleSearchService
{
    public function __construct(private readonly WikipediaArticleRepository $wikipediaArticleRepository)
    {
    }

    /**
     * The article's text, or null when there is no article with that id.
     */
    public function get(int $articleId): ?string
    {
        return $this->wikipediaArticleRepository->find($articleId)?->getText();
    }

}