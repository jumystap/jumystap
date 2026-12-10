<?php

namespace App\Http\Controllers;

use App\Services\ApplicationCourseService;
use Illuminate\Http\JsonResponse;

class ApplicationCourseController extends Controller
{
    public function __construct(private ApplicationCourseService $applicationCourseService) {}

    /**
     * Список курсов для модалки заявки: она запрашивает его при открытии, а не каждая страница.
     */
    public function index(): JsonResponse
    {
        return response()->json($this->applicationCourseService->getActiveForApplication());
    }
}
