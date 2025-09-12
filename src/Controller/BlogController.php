<?php

namespace App\Controller;

use App\Entity\Blog;
use App\Repository\BlogRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Serializer\Exception\ExceptionInterface;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\String\Slugger\SluggerInterface;

#[Route('/api/blog')]
final class BlogController extends AbstractController
{
    /**
     * @param BlogRepository $blogRepository
     * @param SerializerInterface $serializer
     * @return JsonResponse
     * @throws ExceptionInterface
     */
    #[Route('/', name: 'app_blog', methods: ['GET'])]
    public function index(BlogRepository $blogRepository, SerializerInterface $serializer): JsonResponse
    {
        $blogs = $blogRepository->findAll();

        return new JsonResponse(
            $serializer->serialize($blogs, 'json', ['groups' => 'blog']),
            Response::HTTP_OK,
            [],
            true
        );
    }

    #[Route('/random', name: 'app_blog_random', methods: ['GET'])]
    public function randomBlog(BlogRepository $blogRepository, SerializerInterface $serializer): JsonResponse
    {
        $blogs = $blogRepository->getRandomRecords();

        return new JsonResponse(
            $serializer->serialize($blogs, 'json', ['groups' => 'blog']),
            Response::HTTP_OK,
            [],
            true
        );
    }

    #[Route('/search', name: 'app_blog_search', methods: ['GET'])]
    public function searchBlog(Request $request, BlogRepository $blogRepository, SerializerInterface $serializer): JsonResponse
    {
        try {
            $keyword = $request->query->get('keyword', '');
            $page = (int) $request->query->get('page', 1);
            $limit = (int) $request->query->get('limit', 10);

            if (empty($keyword)) {
                return $this->json([
                    'Error' => ['keyword' => 'keyword is required.'],
                ], Response::HTTP_BAD_REQUEST);
            }

            if ($page < 1) {
                $page = 1;
            }

            if ($limit < 1 || $limit > 100){
                $limit = 10;
            }

            $searchResult = $blogRepository->search($keyword, $page, $limit);

            return new JsonResponse(
                $serializer->serialize([
                    'message' => 'Search successful',
                    'keyword' => $keyword,
                    'results' => $searchResult['blogs'],
                    'pagination' => [
                        'currentPage' => $searchResult['currentPage'],
                        'totalPages' => (int) $searchResult['totalPages'],
                        'totalItems' => $searchResult['totalItems'],
                        'itemsPerPage' => $searchResult['itemsPerPage'],
                        'hasNextPage' => $searchResult['currentPage'] < $searchResult['totalPages'],
                        'hasPreviousPage' => $searchResult['currentPage'] > 1,
                    ]
                ], 'json', ['groups' => 'blog']),
                Response::HTTP_OK,
                [],
                true
            );
        } catch (\Exception $e) {
            return $this->json([
                'Error' => 'Search failed',
                'message' => $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    #[Route('/by-author/{id}', name: 'app_blog_by_author', methods: ['GET'])]
    public function byAuthor(Request $request, BlogRepository $blogRepository, UserRepository $userRepository, SerializerInterface $serializer, int $id): JsonResponse
    {
        $page = (int) $request->query->get('page', 1);
        $limit = (int) $request->query->get('limit', 10);
        if (empty($page)) {
            $page = 1;
        }
        if ($limit < 1 || $limit > 100){
            $limit = 10;
        }

        $author = $userRepository->find($id);
        if (empty($author)) {
            return $this->json([
                'Error' => ['author' => 'author not found.'],
            ], Response::HTTP_NOT_FOUND);
        }

        $result = $blogRepository->getByAuthor($id, $page, $limit);
        return new JsonResponse(
            $serializer->serialize([
                'message' => 'Search successful',
                'author' => [
                    'id' => $id,
                    'email' => $author->getEmail(),
                ],
                'blogs' => $result['blogs'],
                'pagination' => [
                    'currentPage' => $result['currentPage'],
                    'totalPages' => (int) $result['totalPages'],
                    'totalItems' => $result['totalItems'],
                    'itemsPerPage' => $result['itemsPerPage'],
                    'hasNextPage' => $result['currentPage'] < $result['totalPages'],
                    'hasPreviousPage' => $result['currentPage'] > 1,
                ]
            ], 'json', ['groups' => 'blog']),
            Response::HTTP_OK,
            [],
            true
        );
    }

    /**
     * @param Blog $blog
     * @param SerializerInterface $serializer
     * @return JsonResponse
     * @throws ExceptionInterface
     */
    #[Route('/id/{id}', name: 'app_blog_show_by_id', methods: ['GET'])]
    public function showById(Blog $blog, SerializerInterface $serializer): JsonResponse
    {
        return new JsonResponse(
            $serializer->serialize($blog, 'json', ['groups' => 'blog']),
            Response::HTTP_OK,
            [],
            true
        );
    }

    /**
     * @param BlogRepository $blogRepository
     * @param string $slug
     * @param SerializerInterface $serializer
     * @return JsonResponse
     * @throws ExceptionInterface
     */
    #[Route('/slug/{slug}', name: 'app_blog_show_by_slug', methods: ['GET'])]
    public function showBySlug(BlogRepository $blogRepository, string $slug, SerializerInterface $serializer): JsonResponse
    {
        $blog = $blogRepository->findOneBy(['slug' => $slug]);
        return new JsonResponse(
            $serializer->serialize($blog, 'json', ['groups' => 'blog']),
            Response::HTTP_OK,
            [],
            true
        );
    }

    /**
     * @param Request $request
     * @param EntityManagerInterface $entityManager
     * @param SluggerInterface $slugger
     * @param SerializerInterface $serializer
     * @return JsonResponse
     * @throws ExceptionInterface
     */
    #[Route('/store', name: 'app_blog_store', methods: ['POST'])]
    public function store(Request $request, EntityManagerInterface $entityManager, SluggerInterface $slugger, SerializerInterface $serializer): JsonResponse
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');

        $data = $request->request->all();
        $imageFile = $request->files->get('image');

        $validationErrors = $this->blogValidation($data);
        if (!$imageFile){
            $validationErrors['image'] = 'Image is required';
        }
        if (!empty($validationErrors)) {
            return $this->json(['error' => $validationErrors], Response::HTTP_BAD_REQUEST);
        }

        $blog = new Blog();
        $blog->setTitle($data['title']);
        $blog->setContent($data['content']);
        $blog->setAuthor($this->getUser());

        $blog->computeSlug($slugger);

        $newFilename = $this->uploadImage($imageFile);
        $blog->setImage($newFilename);

        $entityManager->persist($blog);
        $entityManager->flush();

        return new JsonResponse(
            $serializer->serialize([
                'message' => 'Blog post created successfully',
                'post' => $blog
            ], 'json', ['groups' => 'blog']),
            Response::HTTP_CREATED,
            [],
            true
        );
    }

    #[Route('/update/{id}', name: 'app_blog_update', methods: ['POST'])]
    public function update(Request $request, Blog $blog, EntityManagerInterface $entityManager, SerializerInterface $serializer): JsonResponse
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');

        if ($blog->getAuthor()->getId() !== $this->getUser()->getId()) {
            return $this->json(['error' => 'You can only edit your own posts'], Response::HTTP_FORBIDDEN);
        }

        $data = $request->request->all();
        $imageFile = $request->files->get('image');

        $validationErrors = $this->blogValidation($data);
        if (!empty($validationErrors)) {
            return $this->json(['error' => $validationErrors], Response::HTTP_BAD_REQUEST);
        }

        if ($imageFile) {
            $newFilename = $this->uploadImage($imageFile);
            $blog->setImage($newFilename);
        }

        $blog->setTitle($data['title']);
        $blog->setContent($data['content']);

        $entityManager->flush();

        return new JsonResponse(
            $serializer->serialize($blog, 'json', ['groups' => 'blog']),
            Response::HTTP_OK,
            [],
            true
        );

    }

    #[Route('/destroy/{id}', name: 'app_blog_delete', methods: ['DELETE'])]
    public function destroy(Blog $blog, EntityManagerInterface $entityManager, SerializerInterface $serializer): JsonResponse
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');
        if ($blog->getAuthor()->getId() !== $this->getUser()->getId()) {
            return $this->json(['error' => 'You can only delete your own posts'], Response::HTTP_FORBIDDEN);
        }

        if($blog->getImage()) {
            $this->deleteImage($blog->getImage());
        }

        $entityManager->remove($blog);
        $entityManager->flush();

        return $this->json(['message' => 'Blog post deleted successfully'], Response::HTTP_OK);
    }

    /**
     * @param UploadedFile $file
     * @return string
     */
    private function uploadImage(UploadedFile $file) : string
    {
        $uploadsDirectory = $this->getParameter('kernel.project_dir') . '/public/uploads';

        $originalFilename = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $safeFilename = transliterator_transliterate(
            'Any-Latin; Latin-ASCII; [^A-Za-z0-9_] remove; Lower()',
            $originalFilename
        );
        $newFilename = $safeFilename.'-'.uniqid().'.'.$file->guessExtension();

        $file->move($uploadsDirectory, $newFilename);

        return $newFilename;
    }

    /**
     * @param $data
     * @return array
     */
    private function blogValidation($data): array
    {
        $errors = [];
        if (!isset($data['title']) || empty(trim($data['title']))) {
            $errors['title'] = 'Title is required';
        }
        if (!isset($data['content']) || empty(trim($data['content']))) {
            $errors['content'] = 'Content is required';
        }

        return $errors;
    }

    private function deleteImage(string $filename): void
    {
        $filePath = $this->getParameter('kernel.project_dir') . '/public/uploads/' . $filename;

        if (file_exists($filePath)) {
            unlink($filePath);
        }
    }
}
