<?php

namespace App\Repository;

use App\Entity\Blog;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * @extends ServiceEntityRepository<Blog>
 */
class BlogRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Blog::class);
    }

    public function getRandomRecords(int $limit = 5) : array
    {
        $totalBlogs = $this->createQueryBuilder('b')
            ->select('COUNT(b)')
            ->getQuery()
            ->getSingleScalarResult();

        if ($totalBlogs <= $limit) {
            return $this->findAll();
        }

        $randomIds = [];
        $maxAttempts = $limit * 3;
        $attempts = 0;

        while (count($randomIds) <= $limit && $attempts < $maxAttempts) {
            $randomId = rand(1, $totalBlogs);
            if (!in_array($randomId, $randomIds)) {
                $randomIds[] = $randomId;
            }
            ++$attempts;
        }

        return $this->createQueryBuilder('b')
            ->where('b.id IN (:ids)')
            ->setParameter('ids', $randomIds)
            ->getQuery()
            ->getResult();

        // here other simple way but bad for large database
//        return $this->createQueryBuilder('b')
//            ->orderBy('RAND()')
//            ->setMaxResults($limit)
//            ->getQuery()
//            ->getResult();
    }

    public function search(string $keyword, int $page = 1, int $limit = 100) : array
    {
        $query = $this->createQueryBuilder('b')
            ->where('b.title LIKE :keyword')
            ->orWhere('b.content LIKE :keyword')
            ->orWhere('b.slug LIKE :keyword')
            ->setParameter('keyword', '%' . $keyword . '%')
            ->orderBy('b.createdAt', 'DESC')
            ->getQuery();

        $paginator = new Paginator($query);
        $paginator->getQuery()
            ->setFirstResult(($page - 1) * $limit)
            ->setMaxResults($limit);

        $totalItems = count($paginator);
        $totalPages = ceil($totalItems / $limit);

        return [
            'blogs' => $paginator->getIterator()->getArrayCopy(),
            'totalItems' => $totalItems,
            'currentPage' => $page,
            'totalPages' => $totalPages,
            'itemsPerPage' => $limit,
        ];
    }

    public function getByAuthor(int $authorId, int $page = 1, int $limit = 10) : array
    {
        $query = $this->createQueryBuilder('b')
            ->join('b.author', 'a')
            ->where('a.id = :authorId')
            ->setParameter('authorId', $authorId)
            ->orderBy('b.createdAt', 'DESC')
            ->getQuery();

        $paginator = new Paginator($query);
        $paginator->getQuery()
            ->setFirstResult(($page - 1) * $limit)
            ->setMaxResults($limit);

        $totalItems = count($paginator);
        $totalPages = ceil($totalItems / $limit);

        return [
            'blogs' => $paginator->getIterator()->getArrayCopy(),
            'totalItems' => $totalItems,
            'currentPage' => $page,
            'totalPages' => $totalPages,
            'itemsPerPage' => $limit,
        ];
    }

    //    /**
    //     * @return Blog[] Returns an array of Blog objects
    //     */
    //    public function findByExampleField($value): array
    //    {
    //        return $this->createQueryBuilder('b')
    //            ->andWhere('b.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->orderBy('b.id', 'ASC')
    //            ->setMaxResults(10)
    //            ->getQuery()
    //            ->getResult()
    //        ;
    //    }

    //    public function findOneBySomeField($value): ?Blog
    //    {
    //        return $this->createQueryBuilder('b')
    //            ->andWhere('b.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->getQuery()
    //            ->getOneOrNullResult()
    //        ;
    //    }
}
