<?php

namespace App\Repository;

use App\Entity\WikipediaArticleEntity;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<WikipediaArticleEntity>
 *
 * @method WikipediaArticleEntity|null find($id, $lockMode = null, $lockVersion = null)
 * @method WikipediaArticleEntity|null findOneBy(array $criteria, array $orderBy = null)
 * @method WikipediaArticleEntity[]    findAll()
 * @method WikipediaArticleEntity[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class WikipediaArticleRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, WikipediaArticleEntity::class);
    }

    /**
     * @return WikipediaArticleEntity[]
     */
    public function findByLanguageCodePaginated(string $languageCode, int $limit = 100, int $offset = 0): array
    {
        return $this->createQueryBuilder('w')
            ->where('w.languageCode = :languageCode')
            ->setParameter('languageCode', $languageCode)
            ->setMaxResults($limit)
            ->setFirstResult($offset)
            ->getQuery()
            ->getResult();
    }

    /**
     * Whether this language already holds an article with this link. Backed by i_lang_link
     * (language_code, wikipedia_link(191)) — a prefix index, so MySQL narrows on the prefix and
     * then verifies the full value, which keeps the result exact for links longer than 191 chars.
     */
    public function existsByLanguageCodeAndLink(string $languageCode, string $wikipediaLink): bool
    {
        $id = $this->getEntityManager()->getConnection()->fetchOne(
            'SELECT id FROM wikipedia_article
             WHERE language_code = :languageCode AND wikipedia_link = :wikipediaLink
             LIMIT 1',
            ['languageCode' => $languageCode, 'wikipediaLink' => $wikipediaLink],
            ['languageCode' => \PDO::PARAM_STR, 'wikipediaLink' => \PDO::PARAM_STR],
        );

        return $id !== false;
    }

    public function countByLanguageCode(string $languageCode): int
    {
        return (int) $this->createQueryBuilder('w')
            ->select('COUNT(w.id)')
            ->where('w.languageCode = :languageCode')
            ->setParameter('languageCode', $languageCode)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Language codes that have at least one article, ordered by article count descending so the
     * busiest corpora are dispatched first.
     *
     * @return string[]
     */
    public function getLanguageCodesByArticleCountDesc(): array
    {
        $rows = $this->createQueryBuilder('w')
            ->select('w.languageCode')
            ->groupBy('w.languageCode')
            ->orderBy('COUNT(w.id)', 'DESC')
            ->getQuery()
            ->getScalarResult();

        return array_column($rows, 'languageCode');
    }
}
